Installing exp_find
===================

exp_find is the Apache Solr search engine for Exponential, the continuation of
eZ Find. The [README](../README.md) describes every step in detail; this is the
short version.

Requirements
------------

- Exponential 6.x
- PHP 7.4 or 8.0 to 8.7, with the curl extension
- Java 8 for the bundled Solr 4.10.1 (`java/start.jar`), or a Solr 4.x server of
  your own with the configuration in `java/solr/ezp-default/conf`

Installing
----------

1. Install the package. Exponential requires it, so an installation made with
   Composer already has it in `extension/ezfind`. Otherwise:

   ```bash
   composer require se7enxweb/exp_find
   ```

   It replaces the older package names `se7enxweb/ezfind`, `se7enxweb/ezfind-ls`
   and `ezsystems/ezfind-ls`. The extension stays inactive until a site enables it.

2. Enable it in `settings/override/site.ini.append.php`, before ezwebin, ezdemo
   and ezflow:

   ```ini
   [ExtensionSettings]
   ActiveExtensions[]=ezfind
   ActiveExtensions[]=ezwebin
   ActiveExtensions[]=ezflow
   ```

3. Create the table `ezfind_elevate_configuration`, with
   `extension/ezfind/share/db_schema.dba` (`bin/php/ezsqlinsertschema.php`) or the
   SQL file of your database in `extension/ezfind/sql/<mysql|postgresql|oracle>`:

   ```bash
   mysql -u <user> -p <database> < extension/ezfind/sql/mysql/schema.sql
   ```

4. Regenerate the autoloads and clear the caches:

   ```bash
   php bin/php/ezpgenerateautoloads.php --extension
   php bin/php/ezcache.php --clear-all
   ```

5. Start Solr. The bundled one:

   ```bash
   cd extension/ezfind/java
   java -Dezfind -jar start.jar
   ```

   The user running Java needs write access to `extension/ezfind/java/solr/` and
   `extension/ezfind/java/logs/`. Larger sites give Java more memory, for example
   `java -server -Xmx1500m -Xms1500m -Dezfind -jar start.jar`. The kernel's
   `exp:solr start` runs the same Solr when `settings/solr.ini [SolrSettings]
   Enabled=true` and `Url` and `BinaryPath` are empty.

6. Index the content:

   ```bash
   php extension/ezfind/bin/php/updatesearchindexsolr.php -s <admin siteaccess> --clean
   ```

Configuration
-------------

- exp_find: `extension/ezfind/settings/ezfind.ini` and `solr.ini` explain every
  setting; override them in `settings/override/<file>.append.php`. The Solr core
  is `[SolrBase] SearchServerURI` in `solr.ini`
  (default `http://localhost:8983/solr/ezp-default`).
- Solr: one Solr instance can serve several Exponential installations. The index
  directory is set by `dataDir` in
  `extension/ezfind/java/solr/ezp-default/conf/solrconfig.xml`; make sure the user
  running Solr can write there.
- The `-Dezfind` option only marks the Java process, so it is easy to find in a
  process list.

Running as a service
--------------------

Scripts to run the bundled Solr as a Linux service are in
`extension/ezfind/bin/scripts/<debian|rhel|gentoo>`; each one explains its
installation in its comments.
