# Dictionary packs

Word definitions come from dictionary packs that Moodle builds on its own server. The source is the open Wiktionary data
published by [kaikki.org](https://kaikki.org/). A pack is a compact SQLite file with definitions, examples, IPA,
syllables, synonyms and inflected forms that lead to their base form (for example *studying* to *study*). No account or
API key is needed.

## Installing a pack

1. Open *Control centre > Dictionary packs* and select **Install** next to a language.
2. The next cron run downloads the source and builds the pack. The tab shows the progress.

Simple English takes a few minutes. The download of the full English Wiktionary is about 3 GB and takes a few hours.
Installed packs are rebuilt every month. This can be switched off.

## Catalogue

The list of sources is `dictionaries.json` in this plugin. A newer copy is read once a day from the catalogue URL, by
default this repository, so new sources appear without an upgrade of the plugin. When the URL is empty, only the bundled
list is used.

## Own sources and servers without internet access

**Build from your own source** accepts any JSON Lines file made by
[wiktextract](https://github.com/tatuylonen/wiktextract), with or without gzip compression, from:

- an https URL,
- an upload, or
- a file copied into the import folder, for files over the upload limit and servers without internet access.

## Requirements and limits

- The PHP extensions `sqlite3` and `zlib` are needed.
- Downloads follow the HTTP security settings of the site.
- The certificate of the server is checked. For a server of your own whose certificate comes from your own authority, set
  `curl.cainfo` in `php.ini`, for the web server and for cron, to a file with the certificates of the public authorities and
  yours. Otherwise the build ends with "SSL certificate problem", and a catalogue from there is not read.
- Building a pack needs about three times the download size in free disk space.
- Downloads over 20 GB and sources over 100 GB unpacked are refused. 500 MB of disk space always stay free.

## Storage

Packs are stored in `$CFG->dataroot/readassist/dict/`, source files in `$CFG->dataroot/readassist/import/`. Uninstalling
the plugin removes both folders.

## Licence of the data

The data comes from Wiktionary and is available under CC BY-SA 4.0 and the GFDL. Each pack stores the name and address
of its source.
