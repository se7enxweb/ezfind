<?php
/**
 * Creates the table of exp_find (ezfind_elevate_configuration) in the installation's
 * database, from share/db_schema.dba, with the kernel's schema handler of that database.
 * Run with: php bin/php/ezexec.php <this file>
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

$db = eZDB::instance();
if ( in_array( 'ezfind_elevate_configuration', array_keys( $db->eZTableList() ), true ) )
{
    echo "PASS: table ezfind_elevate_configuration exists\n";
    return;
}

$schemaArray = eZDbSchema::read( 'extension/ezfind/share/db_schema.dba', true );
if ( !is_array( $schemaArray ) || empty( $schemaArray['schema'] ) )
{
    echo "FAIL: no schema in extension/ezfind/share/db_schema.dba\n";
    exit( 1 );
}
$schemaArray['type'] = $db->databaseName();
$schemaArray['instance'] = $db;
$dbSchema = eZDbSchema::instance( $schemaArray );
if ( !$dbSchema || !$dbSchema->insertSchema( array( 'schema' => true, 'data' => false ) ) )
{
    echo "FAIL: could not create ezfind_elevate_configuration on " . $db->databaseName() . "\n";
    exit( 1 );
}
echo "PASS: table ezfind_elevate_configuration created (" . $db->databaseName() . ")\n";
