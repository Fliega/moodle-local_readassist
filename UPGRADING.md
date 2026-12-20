# Upgrading

Notes for developers and site administrators moving between versions of ReadAssist.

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
