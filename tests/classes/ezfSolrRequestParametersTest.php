<?php
/**
 * What a search, a spell check and a search result read from Solr, pinned against the bundled Solr 4.10.1
 * configuration (java/solr/ezp-default/conf/solrconfig.xml). Without a database and without Solr. Runs with the
 * PHPUnit bootstrap of an Exponential 6 kernel, from its root:
 *
 *   php vendor/bin/phpunit extension/ezfind/tests/classes/ezfSolrRequestParametersTest.php
 *
 *  RP-01 - spellCheckParams(): no qt (the bundled configuration has no "spellchecker" handler), the spellcheck
 *          component of the default handler, no documents
 *  RP-02 - facet_dates and facet_ranges are read from facet_counts, where Solr returns them
 *  RP-03 - highlightParamList(): hl.encoder=html by default, [HighLighting] Encoder empty sends none,
 *          HighLightParams override the settings, keys other than hl and hl.* are ignored
 *  RP-04 - buildSearch() sends HighLightParams and hl.encoder
 *  RP-05 - shardQuery() and buildSearch(): the shards of a DistributedSearch reach the request, unknown names left out
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @package tests
 */

$ezfindRoot = dirname( __DIR__, 2 );
// the classes under test come from this checkout (class_exists without autoload: a kernel whose autoloads name
// another copy of the extension would otherwise test that copy)
foreach ( array( 'ezfSolrDocumentFieldName' => 'classes/ezfsolrdocumentfieldname.php',
                 'ezfSolrDocumentFieldBase' => 'classes/ezfsolrdocumentfieldbase.php',
                 'eZSolr' => 'search/plugins/ezsolr/ezsolr.php',
                 'eZFindElevateConfiguration' => 'classes/ezfindelevateconfiguration.php',
                 'ezfeZPSolrQueryBuilder' => 'classes/ezfezpsolrquerybuilder.php',
                 'ezfSearchResultInfo' => 'classes/ezfsearchresultinfo.php',
                 'eZFindQueryText' => 'classes/ezfindquerytext.php' ) as $ezfindClass => $ezfindFile )
{
    if ( !class_exists( $ezfindClass, false ) )
    {
        require_once $ezfindRoot . '/' . $ezfindFile;
    }
}
unset( $ezfindRoot, $ezfindClass, $ezfindFile );

/** One query field, a fixed policy filter, no language filter and no boost */
class ezfSolrRequestParametersTester extends ezfeZPSolrQueryBuilder
{
    public function __construct()
    {
        $plugin = new stdClass();
        $plugin->postSearchProcessingData = array();
        parent::__construct( $plugin );
    }

    protected function policyLimitationFilterQuery( $limitation = null, $ignoreVisibility = null )
    {
        return 'POLICY';
    }

    protected function buildLanguageFilterQuery()
    {
        return false;
    }

    protected function boostQuery()
    {
        return '';
    }

    protected function getClassAttributes( $classIDArray = false, $classAttributeIDArray = false, $fieldTypeExcludeList = null )
    {
        return array( 'attr_field1_t' );
    }
}

/** ezfind.ini [HighLighting] as a stand-in */
class ezfSolrRequestParametersIni
{
    public $values;

    public function __construct( array $values )
    {
        $this->values = $values;
    }

    public function hasVariable( $group, $name )
    {
        return isset( $this->values[$name] );
    }

    public function variable( $group, $name )
    {
        return $this->values[$name];
    }
}

class ezfSolrRequestParametersTest extends PHPUnit\Framework\TestCase
{
    private $installationID;
    private $shards;
    private $encoder;

    protected function setUp(): void
    {
        $this->installationID = eZSolr::$InstallationID;
        eZSolr::$InstallationID = 'test';
        $solr = eZINI::instance( 'solr.ini' );
        $this->shards = $solr->hasVariable( 'SolrBase', 'Shards' ) ? $solr->variable( 'SolrBase', 'Shards' ) : null;
        $find = eZINI::instance( 'ezfind.ini' );
        $this->encoder = $find->hasVariable( 'HighLighting', 'Encoder' ) ? $find->variable( 'HighLighting', 'Encoder' ) : null;
    }

    protected function tearDown(): void
    {
        eZSolr::$InstallationID = $this->installationID;
        $solr = eZINI::instance( 'solr.ini' );
        if ( $this->shards === null && $solr->hasVariable( 'SolrBase', 'Shards' ) )
            $solr->removeSetting( 'SolrBase', 'Shards' );
        elseif ( $this->shards !== null )
            $solr->setVariable( 'SolrBase', 'Shards', $this->shards );
        $find = eZINI::instance( 'ezfind.ini' );
        if ( $this->encoder === null && $find->hasVariable( 'HighLighting', 'Encoder' ) )
            $find->removeSetting( 'HighLighting', 'Encoder' );
        elseif ( $this->encoder !== null )
            $find->setVariable( 'HighLighting', 'Encoder', $this->encoder );
    }

    private static function highlightIni( array $values = array() )
    {
        return new ezfSolrRequestParametersIni( $values + array(
            'Enabled' => 'true', 'SnippetsPerField' => 1, 'FragmentSize' => 200, 'RequireFieldMatch' => 'true',
            'SimplePre' => '<b>', 'SimplePost' => '</b>' ) );
    }

    /** RP-01 */
    public function testSpellCheckUsesTheDefaultHandler()
    {
        $params = eZSolr::spellCheckParams( 'serach', 'default', true, 3, 0.7 );

        $this->assertArrayNotHasKey( 'qt', $params );
        $this->assertSame( 'true', $params['spellcheck'] );
        $this->assertSame( 'serach', $params['spellcheck.q'] );
        $this->assertSame( 'default', $params['spellcheck.dictionary'] );
        $this->assertSame( 3, $params['spellcheck.count'] );
        $this->assertSame( 0.7, $params['spellcheck.accuracy'] );
        $this->assertSame( 'true', $params['spellcheck.onlyMorePopular'] );
        $this->assertSame( 0, $params['rows'] );

        // the bundled configuration: no handler of that name, the component on the default handler
        $config = file_get_contents( dirname( __DIR__, 2 ) . '/java/solr/ezp-default/conf/solrconfig.xml' );
        $this->assertStringNotContainsString( '<requestHandler name="spellchecker"', $config );
        $this->assertMatchesRegularExpression( '/<requestHandler name="ezpublish"[^>]*default="true"/', $config );
    }

    /** RP-02 */
    public function testDateAndRangeFacetsComeFromFacetCounts()
    {
        $dates = array( 'meta_published_dt' => array( '2026-01-01T00:00:00Z' => 3, 'gap' => '+1MONTH' ) );
        $ranges = array( 'meta_modified_dt' => array( 'counts' => array( '2026-01-01T00:00:00Z' => 2 ) ) );
        $info = new ezfSearchResultInfo( array( 'facet_counts' => array( 'facet_queries' => array(), 'facet_fields' => array(),
                                                                          'facet_dates' => $dates, 'facet_ranges' => $ranges ) ) );
        $this->assertSame( $dates, $info->attribute( 'facet_dates' ) );
        $this->assertSame( $ranges, $info->attribute( 'facet_ranges' ) );

        $none = new ezfSearchResultInfo( array( 'facet_dates' => $dates ) );
        $this->assertFalse( $none->attribute( 'facet_dates' ) );
        $this->assertFalse( $none->attribute( 'facet_ranges' ) );
    }

    /** RP-03 */
    public function testHighlightParameters()
    {
        $params = ezfeZPSolrQueryBuilder::highlightParamList( self::highlightIni(), array( 'a_t', 'b_t' ) );
        $this->assertSame( 'html', $params['hl.encoder'] );
        $this->assertSame( 'a_t b_t', $params['hl.fl'] );
        $this->assertSame( '<b>', $params['hl.simple.pre'] );

        $params = ezfeZPSolrQueryBuilder::highlightParamList( self::highlightIni( array( 'Encoder' => '' ) ), array( 'a_t' ) );
        $this->assertArrayNotHasKey( 'hl.encoder', $params );

        $params = ezfeZPSolrQueryBuilder::highlightParamList( self::highlightIni(), array( 'a_t' ),
                                                              array( 'hl.fragsize' => 80, 'hl' => 'false', 'fq' => 'x:y', 0 => 'z' ) );
        $this->assertSame( 80, $params['hl.fragsize'] );
        $this->assertSame( 'false', $params['hl'] );
        $this->assertArrayNotHasKey( 'fq', $params );
        $this->assertArrayNotHasKey( 0, $params );
    }

    /** RP-04 */
    public function testSearchSendsHighlightParameters()
    {
        eZINI::instance( 'ezfind.ini' )->setVariable( 'HighLighting', 'Encoder', 'html' );
        $builder = new ezfSolrRequestParametersTester();
        $params = $builder->buildSearch( 'word', array( 'EnableElevation' => false, 'HighLightParams' => array( 'hl.snippets' => 4 ) ) );

        $this->assertSame( 4, $params['hl.snippets'] );
        $this->assertSame( 'html', $params['hl.encoder'] );
        $this->assertArrayNotHasKey( 'HighLightParams', $params );
    }

    /** RP-05 */
    public function testDistributedSearchSendsTheShards()
    {
        $ini = array( 'one' => 'http://localhost:8983/solr/one', 'two' => 'http://localhost:8983/solr/two' );
        $this->assertSame( 'http://localhost:8983/solr/one,http://localhost:8983/solr/two',
                           ezfeZPSolrQueryBuilder::shardQuery( array( 'one', 'nope', 'two' ), $ini ) );
        $this->assertNull( ezfeZPSolrQueryBuilder::shardQuery( array( 'nope' ), $ini ) );

        eZINI::instance( 'solr.ini' )->setVariable( 'SolrBase', 'Shards', $ini );
        $builder = new ezfSolrRequestParametersTester();
        $params = $builder->buildSearch( 'word', array( 'EnableElevation' => false, 'DistributedSearch' => array( 'shards' => array( 'two' ) ) ) );
        $this->assertSame( 'http://localhost:8983/solr/two', $params['shards'] );

        $params = $builder->buildSearch( 'word', array( 'EnableElevation' => false ) );
        $this->assertArrayNotHasKey( 'shards', $params );
    }
}
