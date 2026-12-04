# OJS Scopus/Crossref Plugin
![CI Tests](https://github.com/RBoelter/citations/actions/workflows/stable-3_5_0.yml/badge.svg?branch=stable-3_5_0)

![GitHub release (latest by date including pre-releases)](https://img.shields.io/github/v/release/RBoelter/citations?include_prereleases&label=latest%20release)
![GitHub code size in bytes](https://img.shields.io/github/languages/code-size/RBoelter/citations)
![GitHub](https://img.shields.io/github/license/RBoelter/citations)
[![OJS-Version](https://img.shields.io/badge/pkp--ojs-3.5.x-brightgreen)](https://github.com/pkp/ojs/tree/stable-3_5_0)
![GitHub All Releases](https://img.shields.io/github/downloads/RBoelter/citations/total)

## Installation
Install the plugin via plugin gallery

## Settings
Go to the plugin settings and fill in the required fields:

---
### IMPORTANT NOTE

***The Cited-by service no longer needs to be requested from Crossref - it is enabled for everyone by default. To use Crossref within this plugin, enter your existing Crossref credentials (the same ones used for the DOIs plugin) in the settings below.***

***You must also [contact Scopus](https://dev.elsevier.com/sc_apis.html) to ask for an API key, if you want to use Scopus within this plugin!***

---

![Settings](https://user-images.githubusercontent.com/7657717/128507483-caa0c298-1a72-49e4-bf1c-a6a21ef96c8b.png "Settings")

## What the plugin sends, and where

The citations are fetched by your server, not by the reader's browser, and only for the published articles of your journal:

- **Crossref** receives the article's DOI with your Crossref user name and password (Crossref accepts them only in the request URL).
- **Scopus** receives the DOI and your API key (in a request header).
- **Europe PMC** receives the DOI, if enabled.

The Google Scholar and Europe PMC logos link to a search for the DOI; those sites see the reader only when the reader clicks.

A result is cached for a day per article, or for 15 minutes when a service did not answer, so the services are normally asked once a day per article. Only one request at a time asks them; readers arriving meanwhile see the previous result. Changing the settings fetches fresh results. A service that is not configured or does not know the article is left out instead of showing "0"; a service that did not answer keeps showing its last result, if there is one.

## Notes on the settings

- The Scopus API key and the Crossref password are never shown in the settings form again. Leave a field empty to keep the stored value; tick "Remove the stored ..." below it to delete the value.
- "Enable total number of citations" decides whether the numbers are shown. Before 3.4.0.4 and 3.5.0.3 the option had no effect: if it is unticked in your settings, the numbers disappear after the update. Tick it to keep them.
- "Block height": an empty field or 0 now means no limit, as the field's description says. Before 3.4.0.4 and 3.5.0.3 both gave a height of 300 pixels; enter 300 to keep that.

## Article Details
The plugin should now be displayed in the article details:

![scopus2](https://user-images.githubusercontent.com/7657717/78779793-d9418e80-799d-11ea-8e04-6429a26d0286.jpg)
