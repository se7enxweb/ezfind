<?php
/**
 * @package ezfind
 * @class   ezfindInfo
 **/

class ezfindInfo
{
    public static function info()
    {
        return array(
            'Name'      => '<a href="https://github.com/se7enxweb/exp_find">exp_find: Solr search for Exponential (eZ Find LS)</a>',
            'Version'   => "3.0.21",
            'Official status'   => "Supported",
            'Copyright' => 'Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved. Copyright &copy; 1999-2014 eZ Systems AS',
            'License'   => "GNU General Public License v2.0 (or any later version)",
            'Info_url'  => 'https://github.com/se7enxweb/exp_find',
            '3rdparty_software' => array(
                'name'      => 'Apache Solr',
                'Version'   => '4.10.1',
                'copyright' => 'The Apache Software Foundation',
                'license'   => 'Apache License, Version 2.0',
                'info_url'  => 'https://solr.apache.org/'
            )
        );
    }
}
