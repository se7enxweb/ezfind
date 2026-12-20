# exp_find

exp_find is the Apache Solr search engine for Exponential. It replaces the built-in
database search of an installation with [Apache Solr](https://solr.apache.org/):
results ranked by relevance, the search words highlighted in the results, facets
("narrow by content type, author, date ..."), spelling suggestions, suggestions
while typing, and the ability to pin chosen content to the top of the results for
a search phrase ("elevation").

exp_find is the continuation of eZ Find. It is a search engine plugin: once a site
enables it, the normal `content/search` page, the admin search box and
`fetch( content, search )` all go through Solr, and the extension adds a richer
`fetch( ezfind, search )` for templates.

- Package: [`se7enxweb/exp_find`](https://packagist.org/packages/se7enxweb/exp_find)
- Source and issues: <https://github.com/se7enxweb/exp_find> (formerly
  `se7enxweb/ezfind`; the old address redirects here)
- License: GNU General Public License v2.0 (or any later version), see [LICENSE](LICENSE)

**Package names.** The Composer package `se7enxweb/exp_find` replaces
`se7enxweb/ezfind`, `se7enxweb/ezfind-ls` and `ezsystems/ezfind-ls`. The extension
itself keeps its directory name, `extension/ezfind`, its module `ezfind`, its
settings files and its fetch functions, so existing sites, templates and
overrides work unchanged.

## Contents

- [What you get](#what-you-get)
- [Requirements and supported versions](#requirements-and-supported-versions)
- [Installation](#installation)
- [Enabling exp_find on a site](#enabling-exp_find-on-a-site)
- [Solr](#solr)
- [Indexing](#indexing)
- [Configuration](#configuration)
- [Usage](#usage)
- [Permissions](#permissions)
- [Cron jobs and command line scripts](#cron-jobs-and-command-line-scripts)
- [Upgrading](#upgrading)
- [Troubleshooting](#troubleshooting)
- [Tests](#tests)
- [Contributing](#contributing)
- [Copyright and license](#copyright-and-license)

## What you get

- **Relevance ranking.** A match in the name or a short attribute of an object
  counts more than a match deep in a text block. Boosts by class, attribute,
  datatype or meta field are configurable (`[IndexBoost]`, `[QueryBoost]`).
- **Highlighting** of the search words in the results (`[HighLighting]`).
- **Facets and filters** on content type, author, keywords, publication date and
  class attributes, through `fetch( ezfind, search )`.
- **Spell checking** ("did you mean ...", `[SpellCheck]`).
- **Suggestions while typing** in the admin search box, the site's search box and
  search page (ezwebin, ezdemo) and the ezflow search block. The list is an
  accessible combobox (keyboard and screen readers), in plain JavaScript.
  With Exponential 6.0.15 or later the administration's header search and search
  page are the kernel's, with exp_find as their engine (see
  [The admin search](#the-admin-search)).
- **Elevation**: an admin tab, *eZ Find*, where an editor pins an object to the
  top of the results for a search phrase, per language.
- **More like this**: content similar to a node, an object, a URL or a text.
- **Multilingual setups** with one Solr core per language (`[LanguageSearch]`),
  and one index shared by several installations (`[SiteSettings]`).
- **Indexing control**: commit-within, soft commits, scheduled optimizing,
  excluded classes (`[IndexOptions]`, `[IndexExclude]`).
- **An ezflow block** named *Search*, with spell checking and facets as options.
- A bundled **Solr 4.10.1** server with a ready core (`java/solr/ezp-default`) and
  service scripts for Debian, RHEL and Gentoo (`bin/scripts`).
- Translations of the interface in many languages (`translations/`).

## Requirements and supported versions

| | Supported | Tested in CI |
| --- | --- | --- |
| Exponential | 6.x (6.0.14 and the main branch) | the kernel's main branch, on SQLite |
| PHP | 7.4 and 8.0 to 8.7, with the **curl** extension | `php -l` on 7.4, 8.0, 8.1, 8.2, 8.3, 8.4, 8.5 and 8.6; the Solr integration test on 7.4, 8.0, 8.3, 8.5 and 8.6 |
| Apache Solr | 4.10.1, bundled in `java/` | the bundled 4.10.1 |
| Java (for the bundled Solr) | Java 8 | Temurin 8 |

- The ezjscore extension (part of Exponential) answers the suggestions.
- exp_find adds one database table, `ezfind_elevate_configuration`
  ([Enabling, step 2](#enabling-exp_find-on-a-site)).
- The bundled schema includes the fields of the eztags extension
  (`ezf_df_tags`, `ezf_df_tag_ids`), so content with tags is indexed.
- A Solr server of your own runs the configuration and schema in
  `java/solr/ezp-default/conf`, which are written for Solr 4.x (the bundled
  version).

## Installation

Exponential requires `se7enxweb/exp_find`, so every installation made with
Composer already has it in `extension/ezfind`. To add it to a project by hand, run
from the root of the installation:

```bash
composer require se7enxweb/exp_find
```

The Exponential legacy installer (`se7enxweb/exponential-legacy-installer`) puts
the extension in `extension/ezfind`.

**Installed is not enabled.** The extension stays inactive until a site lists it
in `ActiveExtensions[]`. Until then the installation keeps the built-in database
search (`site.ini [SearchSettings] SearchEngine=eZSearchEngine`), nothing is sent to
Solr, and the kernel's `settings/solr.ini` keeps `[SolrSettings] Enabled=false`.

Without Composer, download a release from
<https://github.com/se7enxweb/exp_find/releases> and unpack it so that the files
are in `extension/ezfind/` (`extension/ezfind/ezinfo.php` must exist).

## Enabling exp_find on a site

1. Activate the extension in `settings/override/site.ini.append.php`. exp_find
   comes **before** ezwebin, ezdemo and ezflow, so that its search templates are
   used:

   ```ini
   [ExtensionSettings]
   ActiveExtensions[]=ezfind
   ActiveExtensions[]=ezjscore
   ActiveExtensions[]=ezwebin
   ```

   Enable it in `ActiveExtensions[]` rather than in one siteaccess's
   `ActiveAccessExtensions[]`: publishing in the administration and the command
   line scripts must use the same search engine as the site. The extension's own
   `settings/site.ini.append.php` switches the search engine to Solr
   (`[SearchSettings] SearchEngine=ezsolr`).

2. Create the table, with the schema file for any supported database:

   ```bash
   php bin/php/ezsqlinsertschema.php --type=mysql --user=<user> --password=<password> \
       extension/ezfind/share/db_schema.dba <database>
   ```

   or with the SQL file of your database (`sql/mysql`, `sql/postgresql`, `sql/oracle`):

   ```bash
   mysql -u <user> -p <database> < extension/ezfind/sql/mysql/schema.sql
   ```

3. Point exp_find at Solr, in `settings/override/solr.ini.append.php`, if Solr
   does not run at the default address:

   ```ini
   [SolrBase]
   SearchServerURI=http://localhost:8983/solr/ezp-default
   ```

4. Regenerate the autoload array and clear the caches:

   ```bash
   php bin/php/ezpgenerateautoloads.php --extension
   php bin/php/ezcache.php --clear-all
   ```

5. Start Solr ([Solr](#solr)) and index the content ([Indexing](#indexing)).

To turn exp_find off again, remove `ActiveExtensions[]=ezfind` and clear the
caches; the site goes back to the built-in search (run
`php bin/php/updatesearchindex.php --clean` to rebuild that index).

## Solr

### The bundled Solr

For a small or medium site the bundled Solr 4.10.1 is enough. It needs Java 8:

```bash
cd extension/ezfind/java
java -Dezfind -jar start.jar
```

It listens on port 8983 and serves the core `ezp-default`
(`http://localhost:8983/solr/ezp-default`, the default `SearchServerURI`). The
user running Java needs write access to `extension/ezfind/java/solr/` (the index
is in `java/solr/ezp-default/data`) and `extension/ezfind/java/logs/`. Larger
sites give Java more memory, for example
`java -server -Xmx1500m -Xms1500m -Dezfind -jar start.jar`. The `-Dezfind` option
only marks the process, so it is easy to find in a process list.

The kernel's `exp:solr` command starts and stops it for you. Enable it in
`settings/override/solr.ini.append.php`:

```ini
[SolrSettings]
Enabled=true
```

With `Url` and `BinaryPath` empty, `exp:solr start` runs
`extension/ezfind/java/start.jar`; `exp:solr status`, `ping`, `stop` and
`restart` do what they say. To run Solr as a system service instead, follow the
comments in `bin/scripts/<debian|rhel|gentoo>/solr`.

### A Solr server of your own

Create a core from `java/solr/ezp-default/conf` (schema, `solrconfig.xml`,
stop words, synonyms, elevation) and set `[SolrBase] SearchServerURI` to that
core. That configuration is written for Solr 4.x. A setup with one core per
language is described in [doc/multicore-HOWTO.txt](doc/multicore-HOWTO.txt).

## Indexing

Build the index once after enabling exp_find, and again after a change to the
Solr configuration or the indexing settings:

```bash
php extension/ezfind/bin/php/updatesearchindexsolr.php -s <admin siteaccess> --clean
```

`--clean` first removes this installation's documents from the index;
`--conc=<n>` runs several processes in parallel. After that, publishing,
moving, hiding and removing content update the index as they happen (or through
the `indexcontent` cron job with `site.ini [SearchSettings] DelayedIndexing=enabled`).

## Configuration

Do not edit the files in `extension/ezfind/settings`; put your changes in
`settings/override/<file>.append.php` or in a siteaccess.

### solr.ini: where Solr is

```ini
[SolrBase]
# The Solr core exp_find talks to
SearchServerURI=http://localhost:8983/solr/ezp-default
ConnectionTimeout=10
# Raise it for large indexes (long commits and optimizes)
ProcessTimeout=20
ProcessMaxRetries=2
# Basic authentication, if your Solr server asks for it
SearchServerAuthentication=disabled
SearchServerAuthenticationMethod=basic
SearchServerUserPass=
# Named shards (other cores or servers), used by 'distributed_search'
Shards[]
#Shards[eng-GB]=http://localhost:8983/solr/eng-GB
```

### ezfind.ini: what is indexed and how it is searched

| Section | Main settings | What they do |
| --- | --- | --- |
| `[SiteSettings]` | `URLProtocol`, `IndexPubliclyAvailable`, `SearchOtherInstallations` | URL prefix of results; share the index with other installations and search theirs. |
| `[SearchHandler]` | `DefaultSearchHandler` (`ezpublish`, `standard`, `simplestandard`, `heuristic`), `MaxBooleanClauses` | The Solr query handler; `ezpublish` (edismax) is recommended. |
| `[LanguageSearch]` | `SearchMainLanguageOnly`, `MultiCore`, `DefaultCore`, `LanguagesCoresMap[]` | Language fallback in results; one core per language. |
| `[AutoCompleteSettings]` | `AutoComplete`, `Limit`, `FacetField`, `FacetMethod`, `MinQueryLength` | Suggestions while typing. |
| `[SpellCheck]` | `SpellCheck`, `DefaultDictionary` | Spelling suggestions. |
| `[FacetSettings]` | `SiteNameList[]` | Display names of installations in facets. |
| `[SolrFieldMapSettings]` | `DatatypeMap[]`, `DatatypeMapSort[]`, `DatatypeMapFacet[]`, `DatatypeMapFilter[]`, `CustomMap[]`, `CustomAttributeMap[]` | How each datatype is stored in Solr; custom field classes. |
| `[IndexOptions]` | `OptimizeOnCommit`, `DisableDirectCommits`, `CommitWithin`, `DisableDeleteCommits`, `EnableSolrAttributeStorage`, `EnableSoftCommits` | When Solr commits and optimizes. |
| `[IndexBoost]` | `MetaField[]`, `Class[]`, `Attribute[]`, `Datatype[]`, `ReverseRelatedScale` | Index-time boosts. |
| `[IndexExclude]` | `ClassIdentifierList[]` | Classes that are never indexed. |
| `[SearchFilters]` | `FilterHiddenFromDB` | Filter hidden nodes using the database. |
| `[MoreLikeThis]` | `ExtractionFields`, `MinTermFreq`, `MinDocFreq`, `MinWordLength`, `MaxWordLength`, `MaxQueryTerms`, `BoostTerms` | Tuning of more-like-this. |
| `[HighLighting]` | `Enabled`, `RequireFieldMatch`, `SimplePre`, `SimplePost`, `SnippetsPerField`, `FragmentSize` | Highlighting in results. |
| `[IndexPlugins]` | `General[]`, `Class[]` | Your own PHP classes that change a document before it is indexed. |
| `[ExtendedAttributeFilters]` | `FiltersList[]` | Search filters such as `geodist` and `ezfindallwords`. |
| `[QueryBoost]` | `RawBoostQueries[]` | Query-time boosts. |

Every setting is explained in the comments of [settings/ezfind.ini](settings/ezfind.ini).
An override that turns on suggestions for a site and lets Solr batch the commits:

```ini
# settings/siteaccess/<site>/ezfind.ini.append.php
[AutoCompleteSettings]
AutoComplete=enabled
Limit=10
MinQueryLength=2

[IndexOptions]
DisableDirectCommits=true
CommitWithin=5000
```

### Settings the extension brings along

- `site.ini [SearchSettings]`: `SearchEngine=ezsolr`, `SearchViewHandling=template`,
  `AllowEmptySearch=enabled`, `EnableWildcard=true`.
- `cronjob.ini`: the parts listed under [Cron jobs](#cron-jobs-and-command-line-scripts).
- `block.ini`: the ezflow block `Search` (custom attributes `enable-spellcheck`
  and `show-facets`).
- `ezjscore.ini`: the server function `ezfind` (class `eZFindServerCallFunctions`),
  which answers the suggestions.
- `menu.ini`: the admin tab, below.

## Usage

### The admin tab

The extension adds an **eZ Find** tab (the tab keeps that label) to the administration's top menu. In the
admin4 design it shows a search icon (`Icon=search` in `[Topmenu_ezfind]` of
`settings/menu.ini.append.php`). The tab opens **Elevation** (`ezfind/elevate`):

1. Choose the object to promote: browse for it on the elevation page, or use
   the eZ Find entry of a node's context menu in the content tree.
2. Type the search phrase it should be elevated for and choose the language
   (or all languages).
3. Save. That object is now listed first when someone searches for the phrase.

The page also lists the existing elevations and filters them by phrase and
language. `ezfind/elevation_detail/<object id>` lists every phrase an object is
elevated for, and `ezfind/remove_elevation` removes one.

In admin4 every action button of these pages carries its icon before the label
(`<span class="a4-icon a4-bi-<name>" aria-hidden="true"></span>`, an icon of the
kernel's admin components), and the templates use only the shared `a4-*`
classes.

### The admin search

Which header search and search page the administration shows depends on the
Exponential version:

| Exponential | Header search | Search page (`content/search`) |
| --- | --- | --- |
| 6.0.15 or later | The kernel's: suggestions for content, PDF pages, users, classes and administration pages while typing | The kernel's `content/search_page.tpl`: a filter bar with exp_find's facets, sorting and the former advanced search, searching with `fetch( ezfind, search )` |
| Earlier versions | exp_find's: word suggestions from Solr (`ezfind::autocomplete`) | exp_find's page with facets |

exp_find recognizes the newer kernel by `[SearchSuggestSettings]` in
`admininterface.ini`. Its two templates for the design admin,
`design/admin/templates/page_search.tpl` and `design/admin/templates/content/search.tpl`,
are read before the kernel's of the same name, so each one hands over to the
kernel's file when that section exists and keeps exp_find's own markup otherwise.
This covers every administration design built on the design admin:

- **admin and admin2**: exp_find's templates are read, and hand over.
- **admin3, admin4, admin4l and the designs built on them**: the kernel's
  `page_search.tpl` and `content/search.tpl` of those designs are read before
  design admin's, so exp_find's templates are not used at all.

Turning the suggestions off (`[SearchSuggestSettings] Enabled=false`) leaves the
kernel's plain search field; it does not bring exp_find's back. exp_find stays the
search engine either way (`site.ini [SearchSettings] SearchEngine=ezsolr`), and
the site's search box and search page (ezwebin, ezdemo, ezflow) keep exp_find's
suggestions on every version.

### Searching from a template

`fetch( ezfind, search, hash( ... ) )` returns a hash with `SearchResult` (the
nodes), `SearchCount`, `StopWordArray` and `SearchExtras` (facets, spelling
suggestions and more). A search with facets, as the bundled ezwebin search page
does it:

```smarty
{def $search = fetch( ezfind, search, hash(
        'query',       $search_text,
        'offset',      $view_parameters.offset,
        'limit',       10,
        'sort_by',     hash( 'score', 'desc' ),
        'facet',       fetch( ezfind, getDefaultSearchFacets ),
        'filter',      fetch( ezfind, filterParameters ),
        'spell_check', array( true() ) ) )}

{foreach $search.SearchResult as $node}
    {node_view_gui view=line content_node=$node}
{/foreach}
```

The parameters of `fetch( ezfind, search )` are `query`, `offset`, `limit`,
`facet`, `filter`, `sort_by`, `class_id`, `section_id`, `subtree_array`,
`ignore_visibility`, `limitation`, `as_objects`, `spell_check`,
`boost_functions`, `query_handler`, `enable_elevation`, `force_elevation`,
`publish_date`, `distributed_search`, `fields_to_return`,
`search_result_clustering`, `extended_attribute_filter` and
`class_attribute_id` (see `modules/ezfind/function_definition.php`).

A facet is a hash with a `field` (a meta field such as `class` or `author`, or
`<class identifier>/<attribute identifier>`), a `name` and a `limit`:

```smarty
'facet', array( hash( 'field', 'class',        'name', 'Content type', 'limit', 5 ),
                hash( 'field', 'article/tags', 'name', 'Keywords',     'limit', 5 ) )
```

A filter is a list of `field:value` strings. They are combined with `AND`, or
with `OR` when the first element is `'or'`:

```smarty
'filter', array( 'or', 'article/tags:Solr', 'article/tags:Search' )
```

`sort_by` takes `score`, `name`, `published`, `modified`, `class_name`,
`class_identifier`, `class_id`, `section_id`, `author`, `path` or a
`<class identifier>/<attribute identifier>`, each with `asc` or `desc`.

### Other fetch functions

```smarty
{* content similar to node 42 *}
{def $similar = fetch( ezfind, moreLikeThis, hash( 'query_type', 'nid', 'query', 42, 'limit', 5 ) )}

{* the facets and filters of the current request *}
{def $facets  = fetch( ezfind, facetParameters )
     $filters = fetch( ezfind, filterParameters )}

{* the elevations for a phrase, as the admin tab lists them *}
{def $elevated = fetch( ezfind, elevateConfiguration, hash( 'searchQuery', 'solr', 'limit', 10 ) )}

{* a raw request to a Solr core; the answer is in $raw.result *}
{def $raw = fetch( ezfind, rawSolrRequest, hash( 'baseURL', 'http://localhost:8983/solr/ezp-default',
                                                  'request', 'select',
                                                  'parameters', hash( 'q', '*:*', 'rows', 0 ) ) )}
```

`moreLikeThis` takes the `query_type` `nid` (node ID), `oid` (object ID), `url`
or `text`.

### Template operators

- `solr_escape` escapes the characters that have a meaning in the Solr query
  syntax: `{$search_text|solr_escape}`.
- `solr_quotes_escape` escapes double quotes, for a value inside a quoted phrase.

## Permissions

The module `ezfind` has one policy function, **`elevate`**. Give it to the
editors who manage elevation (Roles and policies, *ezfind / elevate*). It covers
the views `elevate`, `elevation_detail` and `remove_elevation`, and the admin tab
is only shown to users who have it.

Searching needs no extra policy: visitors search through `content/search`, and
the results only contain what the user may read.

## Cron jobs and command line scripts

Cron parts (run with `php runcronjobs.php <part>`):

| Part | Script | What it does |
| --- | --- | --- |
| `frequent` | `cronjobs/ezfindexsubtree.php` | Re-indexes the subtrees queued after a move or a section change. |
| `ezfindexsubtree` | `cronjobs/ezfindexsubtree.php` | The same, as a part of its own. |
| `ezfoptimizeindex` | `cronjobs/ezfoptimizeindex.php` | Optimizes the Solr index; run it daily or weekly. |

With delayed indexing (`site.ini [SearchSettings] DelayedIndexing=enabled`) the
kernel's `indexcontent` cron job sends the queued objects to Solr.

Scripts:

```bash
# (Re)build the whole index; --clean first removes this installation's documents,
# --conc runs several processes in parallel
php extension/ezfind/bin/php/updatesearchindexsolr.php -s <admin siteaccess> --clean --conc=4

# Commit or optimize by hand
php extension/ezfind/bin/php/ezsolrcommit.php -s <admin siteaccess>
php extension/ezfind/bin/php/ezsolroptimize.php -s <admin siteaccess>
```

`updatesearchindexsolr.php --help` lists its other options (`--clean-all`,
`--php-exec`, `--commit-within` and the database options).

## Upgrading

### From se7enxweb/ezfind or ezsystems/ezfind-ls

`se7enxweb/exp_find` replaces the older package names. Exponential 6 requires it,
so a `composer update` of the kernel brings it in on its own. Where a project
names the old package itself, switch the name:

```bash
composer remove --no-update se7enxweb/ezfind
composer require se7enxweb/exp_find
```

Nothing else changes: the extension stays in `extension/ezfind` with the same
settings, templates, module and table, and the Solr index can be kept. Clear the
caches afterwards (`php bin/php/ezcache.php --clear-all`).

### From one release to the next

1. `composer update se7enxweb/exp_find` (or unpack the new release over
   `extension/ezfind`).
2. Read the release notes on <https://github.com/se7enxweb/exp_find/releases> and
   the changelogs in [doc/changelogs](doc/changelogs); upgrade steps of older
   versions are in [doc/upgrading](doc/upgrading).
3. If the Solr configuration in `java/solr/ezp-default/conf` changed, copy it to
   your Solr core, restart Solr and rebuild the index.
4. Regenerate the autoloads and clear the caches
   ([Enabling, step 4](#enabling-exp_find-on-a-site)).

## Troubleshooting

- **No results at all**: check that Solr answers at `SearchServerURI`
  (`curl http://localhost:8983/solr/ezp-default/admin/ping`) and that the index
  was built (`updatesearchindexsolr.php`).
- **The site still uses the built-in search**: `ezfind` is not in
  `ActiveExtensions[]`, or the INI cache is stale
  (`php bin/php/ezcache.php --clear-tag=ini`).
- **New content is not found**: with `DisableDirectCommits=true` something else
  has to commit (`CommitWithin`, Solr's `autoCommit`, or `ezsolrcommit.php`); with
  delayed indexing the `indexcontent` cron job has to run.
- **The old search page is shown**: exp_find must come before ezwebin, ezdemo and
  ezflow in `ActiveExtensions[]`; clear the template override cache afterwards
  (`php bin/php/ezcache.php --clear-id=template-override`).
- **"Call to undefined function curl_init()"**: install the PHP curl extension.
- **The bundled Solr does not start**: it needs Java 8 and write access to
  `java/solr` and `java/logs`; its log is in `java/logs`. Port 8983 must be free.
- **No suggestions in the search box**: set `[AutoCompleteSettings] AutoComplete=enabled`
  for the siteaccess and check that ezjscore is active.

## Tests

Every push and pull request runs:

- **Exponential CI** and **CI**: `php -l` on every PHP file on PHP 7.4 and 8.0 to 8.6,
  `composer validate`, and the agreement of the version in `ezinfo.php`,
  `extension.xml` and `composer.json`.
- **Solr integration** (`.github/workflows/integration.yml`): a throwaway
  Exponential installation (the kernel's main branch, SQLite) with this checkout
  installed through Composer as `se7enxweb/exp_find`, the bundled Solr 4.10.1 on
  Java 8, and [tests/integration/run.sh](tests/integration/run.sh). It checks
  that the package lands in `extension/ezfind` and stays inactive until enabled,
  indexes the installation, finds new content through `content/search` and
  `fetch( ezfind, search )` with facets and filters, runs more-like-this, checks
  that removed content leaves the index, opens the site's and the
  administration's search and the *eZ Find* tab, and fails on any deprecation,
  warning or error of the extension in the logs. It runs on PHP 7.4, 8.0, 8.3, 8.5
  and 8.6. On PHP 7.4 the kernel's installer runs on PHP 8.3, and indexing,
  searching and the web checks run on 7.4.

To run the integration test on your own machine, with Solr already running:

```bash
git clone https://github.com/se7enxweb/exponential.git site
ADMIN_PASSWORD='<a password of 10 or more characters>' \
SOLR_URL=http://127.0.0.1:8983/solr/ezp-default \
    bash tests/integration/setup-site.sh site .
ADMIN_PASSWORD='<the same password>' bash tests/integration/run.sh site
```

## Contributing

Bug reports and pull requests are welcome at <https://github.com/se7enxweb/exp_find>.
Please state the Exponential, PHP and Solr versions and how to reproduce the
problem.

## Copyright and license

Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
Copyright (C) 1999 - 2014 eZ Systems AS. All rights reserved.

exp_find is free software: you can redistribute it and/or modify it under the
terms of the GNU General Public License as published by the Free Software
Foundation, either version 2 of the License, or (at your option) any later
version. It is distributed in the hope that it will be useful, but WITHOUT ANY
WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
PARTICULAR PURPOSE. See the GNU General Public License in [LICENSE](LICENSE) for
more details.

The bundled Apache Solr is licensed under the Apache License, Version 2.0.

eZ Find was created by eZ Systems AS for eZ Publish, together with contributors
from the eZ Community (see [CREDITS.txt](CREDITS.txt)). 7x and the Exponential
Foundation develop it as exp_find for Exponential.

**Official status:** Officially Supported for Exponential 6.
