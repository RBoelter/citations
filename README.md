# Scopus/Crossref Citations Plugin for OJS
![CI Tests](https://github.com/RBoelter/citations/actions/workflows/stable-3_4_0.yml/badge.svg?branch=stable-3_4_0)

![GitHub release (latest by date including pre-releases)](https://img.shields.io/github/v/release/RBoelter/citations?include_prereleases&label=latest%20release)
![GitHub code size in bytes](https://img.shields.io/github/languages/code-size/RBoelter/citations)
![GitHub](https://img.shields.io/github/license/RBoelter/citations)
[![OJS-Version](https://img.shields.io/badge/pkp--ojs-3.4.x-brightgreen)](https://github.com/pkp/ojs/tree/stable-3_4_0)
![GitHub All Releases](https://img.shields.io/github/downloads/RBoelter/citations/total)

Shows on the article page how often an article has been cited, and by whom:

- **Crossref** (Cited-by): the number and the list of citing works. Needs your journal's Crossref member credentials.
- **Scopus**: the number and the list of citing documents. Needs a Scopus API key.
- **Europe PMC**: the number of works whose references contain the article's DOI, linked to that search on Europe PMC.
- **Google Scholar**: a link to a Google Scholar search for the article's DOI.

The citations appear in the article details of every published article that has a DOI.

![Citations in the article details](https://user-images.githubusercontent.com/7657717/78779793-d9418e80-799d-11ea-8e04-6429a26d0286.jpg)

*Screenshot of an earlier version.*

## Compatibility

| OJS | Plugin version | Branch |
|---|---|---|
| 3.5 | 3.5.0.x | `stable-3_5_0` |
| 3.4 | 3.4.0.x | `stable-3_4_0` |

## Installation

Install the plugin from the plugin gallery (Settings > Website > Plugins > Plugin Gallery), or download the release for your OJS version from [Releases](https://github.com/RBoelter/citations/releases) and upload it under Settings > Website > Plugins > Upload A New Plugin.

## Settings

Open the plugin's settings in the list of installed plugins.

| Setting | What it does |
|---|---|
| Provider | Which services to ask: Scopus & Crossref, only Scopus, or only Crossref. |
| Scopus API key | Your key from [Elsevier](https://dev.elsevier.com/sc_apis.html). Keys are free for non-commercial use, but return Scopus data only once Elsevier has enabled your access. |
| Crossref user name and password | The credentials you use at doi.crossref.org for your journal's DOI prefix. A personal login is your e-mail address, a slash and the role, e.g. `name@example.org/myrole`; Crossref refuses it without the role. A shared role login is the role name alone. Only Crossref [members](https://www.crossref.org/membership/) can retrieve citations; Cited-by itself has no extra charge. |
| Enable total number of citations | Shows the numbers. |
| Enable "cited by" article listing | Shows the citing works from Scopus and Crossref. |
| Enable Google Scholar | Shows the Google Scholar link. |
| Enable Europe PMC | Shows the link to Europe PMC, with its number when the total number of citations is enabled. |
| Block height | Maximum height of the list in pixels. Empty or 0 means no limit. |

The Scopus API key and the Crossref password are never shown in the settings form again. Leave a field empty to keep the stored value; tick "Remove the stored ..." below it to delete the value.

## What the plugin sends, and where

The citations are fetched by your server, not by the reader's browser, and only for the published articles of your journal:

- **Crossref** receives the article's DOI with your Crossref user name and password (Crossref accepts them only in the request URL).
- **Scopus** receives the DOI and your API key (in a request header).
- **Europe PMC** receives the DOI, if enabled.

The Google Scholar and Europe PMC logos link to a search for the DOI; those sites see the reader only when the reader clicks.

A result is cached for a day per article, or for 15 minutes when a service did not answer, so the services are normally asked once a day per article. Only one request at a time asks them; readers arriving meanwhile see the previous result. Changing the settings fetches fresh results. A service that is not configured or does not know the article is left out instead of showing "0"; a service that did not answer keeps showing its last result, if there is one.

When Scopus has several records for a DOI (for example a reprint and the original article), the plugin shows the one with the most citations. The list shows all citing works Crossref knows (articles, book chapters, conference papers, dissertations, reports, standards and datasets) and the first 25 citing documents Scopus returns; a work that both list appears once.

## Upgrading to 3.4.0.4 or 3.5.0.3

- "Enable total number of citations" now takes effect. Before, the numbers were always shown: if the option is unticked in your settings, the numbers disappear after the update. Tick it to keep them.
- "Block height": an empty field or 0 now means no limit, as the field's description says. Before, both gave a height of 300 pixels; enter 300 to keep that.
- These releases fix security issues in all earlier versions: the citation list could run script from the metadata of citing works, and the public citations address queried Scopus and Crossref with your credentials for any DOI. Please update.

## Development

The unit tests need no running OJS. Inside an OJS installation:

```
cd plugins/generic/citations
php ../../../lib/pkp/lib/vendor/bin/phpunit
```

The code follows PKP's coding style; check it from the OJS root with

```
php lib/pkp/lib/vendor/bin/php-cs-fixer fix --dry-run --diff --config=plugins/generic/citations/.php-cs-fixer.php
```

The Cypress tests in `cypress/tests/functional/` run in CI on PKP's test data, together with the two checks above.

## Security

Please report security issues privately via "Report a vulnerability" on the [Security tab](https://github.com/RBoelter/citations/security) of this repository.

## License

GNU General Public License v3, see [LICENSE](LICENSE).
