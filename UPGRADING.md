# Upgrading

Notes for developers and site administrators moving between versions of ReadAssist.

## 0.7.1

- Only https addresses are accepted as dictionary source and catalogue URL (`pack_manager::is_valid_url()`). Entries
  with an http address in an own catalogue are left out. Change the addresses, or copy the source files into the import
  folder.
- `pack_builder` takes an optional third argument, the most bytes read from a source after unpacking. No database
  changes.

## 0.7.0

- Maturity is beta. No database changes.
- New page `admin/compliance.php`, shown as the Compliance tab of the control centre (`cockpit::tabs()`), and new class
  `\local_readassist\local\compliance`. The conformance level of each criterion is in `compliance::CRITERIA`; names
  and remarks are the language strings `wcag<number>` and `wcag<number>_note` (1.4.10 is `wcag1410`).
- New templates `local_readassist/compliance_report` and `local_readassist/compliance_document`.
- In `local_readassist/toolbar` the study and policy drawers are now `div` elements; themes that styled
  `aside.ra-drawer` should use `.ra-drawer`. The styles live in the shadow root, so this only matters to custom
  toolbar styles.
- New data generator `local_readassist_generator::create_policy()` and Behat generator entity
  `local_readassist > policies` (columns `category`, `course` or `activity` by idnumber or short name, `mode` as Full,
  Exam-Safe, No-Go or Inherit, optional `locks`).

## 0.6.0

- New web service `local_readassist_get_reading_config`, in the Moodle App service. Sites that limit the app service
  to listed functions should add it.
- `db/mobile.php` registers the plugin with the Moodle App: init method `\local_readassist\output\mobile::mobile_init`
  (the reading player) and a main menu page `mobile_view`. App files live in `js/mobileapp/` and
  `templates/mobileapp/`. The player script is built from `amd/build/tts_engine.min.js`, `study_tools.min.js` and
  `toolbar_styles.min.js`, so those modules must stay free of imports other than each other.
- `Reader` in `local_readassist/tts_engine` takes an optional `onfinish` callback, called when the last sentence was
  read to the end.
- The toolbar settings gain `reader` (`null`, `{type: 'quiz'}` or the Book chapter details) from
  `\local_readassist\local\page_reader::for_page()`. New AMD module `local_readassist/page_readers`.
- New backup and restore classes in `backup/moodle2/`. No database changes.

## 0.5.0

- `resolver::resolve()` returns two more features: `study` (Full Study only) and `readingaids` (Full Study and
  Exam-Safe). Code that lists the features should expect them.
- The toolbar settings gain `userkey`, `coursename` and `fontsurl`; `toolbar::user_key()` is public.
- New AMD modules `local_readassist/study_tools` and `local_readassist/study_drawer`. New folder `fonts/` with the
  bundled fonts and their licences, declared in `thirdpartylibs.xml`.
- Flashcards and looked-up words live in the browser (IndexedDB database `local_readassist_<key>`), never on the
  server. No database changes.

## 0.4.0

- New hook callback on `\core\hook\output\before_footer_html_generation` adds the reading toolbar
  (`\local_readassist\output\toolbar`, template `local_readassist/toolbar`). The toolbar settings travel in the
  `data-config` attribute of the host element; `local_readassist/app` is started with its id only.
- New AMD modules `local_readassist/app`, `local_readassist/tts_engine` and `local_readassist/toolbar_styles`.
- New config `onlinevoices` in `local_readassist` (default off). No database changes.
- Page layouts `embedded`, `frametop`, `login`, `maintenance`, `print` and `redirect` never get the toolbar. Content
  inside an element with `data-readassist-ignore` is never read.

## 0.3.0

- `resolver::save_rule()` and `resolver::save_site_policy()` now return whether anything changed, and fire
  `\local_readassist\event\policy_updated` or `site_policy_updated` when it did. `save_site_policy()` takes a fifth
  argument, `$log`, to skip the event (used at install).
- New cache definition `local_readassist/rules`. Code that writes `local_readassist_policy` directly must call
  `resolver::delete_rule()` or purge that cache.
- New web services `local_readassist_lookup_word`, `local_readassist_save_policy` and
  `local_readassist_record_usage`. No database changes.
- New scheduled task `\local_readassist\task\purge_usage` (weekly) and new class
  `\local_readassist\local\usage_stats`.

## 0.2.0

- New config in `local_readassist`: `manifesturl` (catalogue URL, defaults to this repository's
  `dictionaries.json`; empty uses the bundled list only), `autosync`, `manifestcache`, `manifestfetched` and one
  `packstatus_<lang>` per language with a build status. No database changes.
- New classes: `\local_readassist\local\sqlite_dict` (lookup), `pack_builder`, `pack_catalog`, `pack_manager`, and
  the tasks `\local_readassist\task\build_pack` (ad hoc) and `sync_dictionaries` (scheduled, monthly).
- Pack file format 1: tables `meta`, `entries` and `lemmas`. Packs of another format are ignored by lookups.

## 0.1.0

- First release. Tables `local_readassist_policy`, `local_readassist_pron` and `local_readassist_stats`.
- Site policy settings: `enabled`, `defaultmode`, `seblockdown`, `lockdictionary`, `locktldr`, `lockbionic` and
  `lockexports` in the `local_readassist` config.
- `\local_readassist\policy\resolver::resolve()` returns the effective policy of a context as an array, ready to
  pass to the page.
