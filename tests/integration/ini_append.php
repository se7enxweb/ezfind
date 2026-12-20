<?php
/**
 * Adds lines to a settings file of the form "<?php /* ... * / ?>", before its closing
 * comment: php ini_append.php <file> <line> [<line> ...]
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

$file = $argv[1];
$lines = array_slice( $argv, 2 );
$text = file_get_contents( $file );
$end = strrpos( $text, '*/' );
if ( $end === false )
{
    fwrite( STDERR, "FAIL: $file has no closing */\n" );
    exit( 1 );
}
$text = rtrim( substr( $text, 0, $end ) ) . "\n\n" . implode( "\n", $lines ) . "\n\n" . substr( $text, $end );
file_put_contents( $file, $text );
echo "PASS: added to $file: " . implode( ' ', $lines ) . "\n";
