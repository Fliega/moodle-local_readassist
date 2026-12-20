# Upgrading

Notes for developers and site administrators moving between versions of ReadAssist.

## 0.1.0

- First release. Tables `local_readassist_policy`, `local_readassist_pron` and `local_readassist_stats`.
- Site policy settings: `enabled`, `defaultmode`, `seblockdown`, `lockdictionary`, `locktldr`, `lockbionic` and
  `lockexports` in the `local_readassist` config.
- `\local_readassist\policy\resolver::resolve()` returns the effective policy of a context as an array, ready to
  pass to the page.
