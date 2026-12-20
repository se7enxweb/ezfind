<?php
/**
 * Prints the active extensions of the installation, one per line.
 * Run with: php bin/php/ezexec.php <this file>
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

foreach ( eZExtension::activeExtensions() as $extension )
{
    echo $extension, "\n";
}
