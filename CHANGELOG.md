# Changelog

All notable changes to ReadAssist are listed here.

## 0.4.0

Reading toolbar and speech.

- Reading toolbar on every page where the policy allows it, drawn in a shadow root so themes and annotation tools
  never meet it. It follows the theme colours, including dark mode.
- Read aloud from the first sentence on screen, or the selected text, with sentence and word highlighting through the
  CSS Custom Highlight API: the page is never changed. Progress ring, previous and next sentence, speeds from 0.85x to
  1.75x, voice picker, follow-me scrolling with a Back to the spoken text button, line spotlight.
- Voice ranking: natural, premium and enhanced voices first, sound effect voices last. Voices that run online are
  only used when the new site setting Online voices is on (off by default).
- Speech normaliser: site and course pronunciation rules, whole words and any case; citation marks removed; web
  addresses read as a short phrase; English abbreviations read in full depending on context; quoted speech read with
  a slightly higher pitch. Paragraphs with their own lang attribute are read with a voice for that language. Hidden
  text, screen reader only text, code, form controls and filtered translations are skipped.
- Selection bar (Listen, Define) and dictionary card on double-click, with syllables, IPA, definitions, examples,
  synonyms and normal and slow pronunciation.
- Governance drawer for users who may change the policy of the page: the cascade, the policy in effect, mode and
  feature locks saved on the spot, the stricter limit set higher up, and a student preview. No-Go pages keep the
  toolbar for them so the policy can be undone.
- Keyboard: Alt+R reads or pauses, Alt+K opens or closes the toolbar, Escape closes popups. Shortcuts are off in Safe
  Exam Browser.
- Read aloud starts are added to the anonymous usage counters, in batches.

## 0.3.0

Web services, events and lifecycle.

- Web service `local_readassist_lookup_word`: looks a word up in the pack of the reading language. The policy of the
  page is checked on the server, so Exam-Safe and No-Go pages, Safe Exam Browser and locked dictionaries get no
  definitions.
- Web service `local_readassist_save_policy`: sets the policy of a category, course or activity and returns the
  policy now in effect, for the governance drawer.
- Web service `local_readassist_record_usage`: anonymous read aloud and study tool counters per course and day.
- Events `policy_updated` and `site_policy_updated`, fired only when something changed.
- Policies, pronunciation rules and usage counters are removed with their category, course or activity, including
  the activities of a deleted course.
- Policy rules are cached (application cache `rules`), so pages do not query the policy table once the cache is warm.
- Course pronunciation rules page (Course > More > ReadAssist pronunciation).
- Usage tab in the control centre, and a weekly task that deletes counters older than 400 days.

## 0.2.0

Dictionary packs, built on the Moodle server from open Wiktionary data.

- Catalogue of 20 Wiktionary editions published by kaikki.org, with one-click Install. A newer catalogue is read daily
  from a configurable catalogue URL, falling back to the bundled `dictionaries.json`.
- Ad hoc build task: downloads the source through Moodle's HTTP client, streams it line by line and writes a compact
  SQLite pack (definitions, examples, IPA, syllables, synonyms, inflected forms) in batched transactions, then swaps
  it in with one rename. A failed build keeps the installed pack and shows the reason.
- Build from your own URL, an uploaded file, or a file copied into `$CFG->dataroot/readassist/import/`.
- Read-only lookup engine that resolves inflected forms to their base form and regional languages to their main
  pack.
- Monthly scheduled task that rebuilds packs installed from a URL, with a setting to turn it off.
- Dictionary packs tab: installed packs with source, entries, size, build time and status, Rebuild and Delete.

## 0.1.0

First alpha: policy engine and settings.

- Four-tier policy cascade (Site, Course category, Course, Activity) with Full Study, Exam-Safe and No-Go modes.
  Below an Exam-Safe or No-Go tier, policies can only become stricter.
- Feature locks for the dictionary, key takeaways, bionic reading and exports.
- Safe Exam Browser detection, forcing Exam-Safe mode while the lockdown setting is on.
- ReadAssist section in the course and activity settings forms, and a category policy page.
- Control centre with readiness strip, policy overview, site policy, site pronunciation rules and installed
  dictionary packs.
- Reading language resolved from the user preference, the course language and the session language.
- Privacy provider exporting the reading language preference.
