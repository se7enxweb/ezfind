<?php
/**
 * Integration checks of exp_find against a running Solr, on an installation where the
 * extension is active and the content was indexed (tests/integration/run.sh).
 *
 * Run with: php bin/php/ezexec.php extension/ezfind/tests/integration/search_checks.php
 *
 * It publishes a folder with a word nobody else uses, finds it through the kernel's search
 * (eZSearch, what content/search uses) and through fetch( ezfind, search ) with a facet and a
 * filter, asks for content like it, removes it again and checks that it is gone from the
 * index. Every check prints PASS or FAIL; the exit code is the number of failures.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

$failures = 0;
$check = function ( $ok, $what ) use ( &$failures )
{
    echo ( $ok ? 'PASS' : 'FAIL' ), ': ', $what, "\n";
    if ( !$ok )
        $failures++;
};

// Run as the administrator: publishing and searching everything
$admin = eZUser::fetchByName( 'admin' );
$check( $admin instanceof eZUser, 'the administrator exists' );
eZUser::setCurrentlyLoggedInUser( $admin, $admin->attribute( 'contentobject_id' ) );

$check( in_array( 'ezfind', eZExtension::activeExtensions(), true ), 'ezfind is active' );

$engine = eZSearch::getEngine();
$check( $engine instanceof eZSolr, 'the search engine is eZSolr (' . ( is_object( $engine ) ? get_class( $engine ) : gettype( $engine ) ) . ')' );

$solrBase = new eZSolrBase();
$ping = $solrBase->ping();
$check( is_array( $ping ) && isset( $ping['status'] ) && $ping['status'] === 'OK', 'Solr answers the ping at ' . $solrBase->SearchServerURI );

// What the full index run put into Solr
$all = $solrBase->rawSearch( array( 'q' => '*:*', 'rows' => 0 ) );
$indexed = isset( $all['response']['numFound'] ) ? (int)$all['response']['numFound'] : -1;
$check( $indexed > 0, "the index holds the installation's content ($indexed documents)" );

// Publish a folder with a word of its own
// Letters only: Solr's word delimiter splits a word where letters and digits meet, and the
// minimum-match rules of the search handler then let a shared part match other probes
$word = 'probe' . strtr( substr( md5( uniqid( '', true ) ), 0, 12 ), '0123456789', 'ghijklmnop' );
$object = eZContentFunctions::createAndPublishObject( array(
    'class_identifier' => 'folder',
    'parent_node_id'   => 2,
    'attributes'       => array( 'name' => "Probe $word" ),
) );
$check( $object instanceof eZContentObject, "a folder named \"Probe $word\" is published" );
if ( !$object instanceof eZContentObject )
{
    eZScript::instance()->shutdown( $failures );
}
$nodeID = (int)$object->attribute( 'main_node_id' );
eZSearch::getEngine()->commit();

// The kernel's search, as content/search runs it
$result = eZSearch::search( $word, array( 'SearchLimit' => 10, 'SearchOffset' => 0 ) );
$nodeIDs = array();
foreach ( $result['SearchResult'] as $node )
    $nodeIDs[] = (int)$node->attribute( 'node_id' );
$check( $result['SearchCount'] == 1 && $nodeIDs === array( $nodeID ), "eZSearch::search( '$word' ) finds the new folder (count {$result['SearchCount']})" );

// fetch( ezfind, search ) with a facet on the class and a filter
$folderClassID = (int)eZContentClass::classIDByIdentifier( 'folder' );
$search = eZFunctionHandler::execute( 'ezfind', 'search', array(
    'query'    => $word,
    'limit'    => 10,
    'facet'    => array( array( 'field' => 'class', 'name' => 'Content type', 'limit' => 5 ) ),
    'class_id' => array( $folderClassID ),
) );
$check( is_array( $search ) && $search['SearchCount'] == 1, "fetch( ezfind, search ) finds the new folder (count " . ( is_array( $search ) ? $search['SearchCount'] : 'none' ) . ')' );
$facetFields = is_array( $search ) && $search['SearchExtras'] instanceof ezfSearchResultInfo
    ? $search['SearchExtras']->attribute( 'facet_fields' ) : array();
$facetCounts = isset( $facetFields[0]['countList'] ) ? $facetFields[0]['countList'] : array();
$check( isset( $facetCounts[$folderClassID] ) && $facetCounts[$folderClassID] == 1, 'the class facet counts the folder (' . json_encode( $facetCounts ) . ')' );

// A filter as a facet link sets it (queryLimit): on the folder class, and on another one
$inFolders = eZFunctionHandler::execute( 'ezfind', 'search', array(
    'query'  => $word,
    'filter' => array( 'contentclass_id:' . $folderClassID ),
) );
$check( is_array( $inFolders ) && $inFolders['SearchCount'] == 1, 'a filter on the folder class keeps it (count ' . ( is_array( $inFolders ) ? $inFolders['SearchCount'] : 'none' ) . ')' );
$filtered = eZFunctionHandler::execute( 'ezfind', 'search', array(
    'query'  => $word,
    'filter' => array( 'contentclass_id:' . (int)eZContentClass::classIDByIdentifier( 'user' ) ),
) );
$check( is_array( $filtered ) && $filtered['SearchCount'] == 0, 'a filter on another class leaves it out (count ' . ( is_array( $filtered ) ? $filtered['SearchCount'] : 'none' ) . ')' );

// The whole site: an empty search returns everything visible, with facets
$everything = eZFunctionHandler::execute( 'ezfind', 'search', array(
    'query' => '',
    'limit' => 1,
    'facet' => array( array( 'field' => 'class', 'limit' => 20 ) ),
) );
$check( is_array( $everything ) && $everything['SearchCount'] > 1, 'an empty search returns the site (count ' . ( is_array( $everything ) ? $everything['SearchCount'] : 'none' ) . ')' );

// More like this
$similar = eZFunctionHandler::execute( 'ezfind', 'moreLikeThis', array( 'query_type' => 'nid', 'query' => $nodeID, 'limit' => 5 ) );
$check( is_array( $similar ) && array_key_exists( 'SearchCount', $similar ), 'fetch( ezfind, moreLikeThis ) answers for the folder' );

// Remove it again: gone from the index
eZContentObjectTreeNode::removeSubtrees( array( $nodeID ), false );
eZSearch::getEngine()->commit();
$after = eZSearch::search( $word, array( 'SearchLimit' => 10, 'SearchOffset' => 0 ) );
$check( $after['SearchCount'] == 0, "after the removal '$word' finds nothing (count {$after['SearchCount']})" );

// A folder that stays, for the web checks of run.sh (content/search of the site and the admin)
$webWord = getenv( 'EXPFIND_WEB_WORD' );
if ( $webWord )
{
    // Under the content root of the public siteaccess, which searches only its own tree
    $siteAccess = getenv( 'EXPFIND_SITE_ACCESS' ) ?: 'site';
    $siteRoot = (int)eZSiteAccess::getIni( $siteAccess, 'content.ini' )->variable( 'NodeSettings', 'RootNode' );
    $webObject = eZContentFunctions::createAndPublishObject( array(
        'class_identifier' => 'folder',
        'parent_node_id'   => $siteRoot > 0 ? $siteRoot : 2,
        'attributes'       => array( 'name' => "Web $webWord" ),
    ) );
    eZSearch::getEngine()->commit();
    $check( $webObject instanceof eZContentObject, "a folder named \"Web $webWord\" is published below node $siteRoot ($siteAccess) for the web checks" );
}

echo $failures === 0 ? "PASS: all search checks\n" : "FAIL: $failures search check(s)\n";
// The script's shutdown, so the kernel finishes the request; its exit code is the number of failures
eZScript::instance()->shutdown( $failures );
