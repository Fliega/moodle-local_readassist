# Changelog

All notable changes to ReadAssist are listed here.

## 1.0.3 - 2027-01-01

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.0.2 - 2027-01-01

- In courses with a language such as "English (US) K-12" or a text with an unusual language mark, nothing was read and the study tools did
  not open. The text is read now.
- Looking up a second word while the first answer was still on its way could end with the entry of the first word under the second, in the
  page and in the Moodle app.
- When a policy could not be saved, only screen readers were told. The message now stands above the button.
- "There is no text to read" and "Saved to flashcards" were also only told to screen readers. Both are visible now.
- A double click on the cross of a flashcard also deleted the next card.
- The focus sound could start although it was switched off again, or play twice.
- After a long break, people who logged in again while they wrote a pronunciation rule or changed a policy saw an error or another page. They
  are back at their form now.
- The names of categories and courses with a policy, hidden ones too, were in the source of the page for everybody. Now only people who may
  change the policy get them.
- The certificate of the server was not checked when the catalogue or a dictionary source was downloaded, so somebody in between could have
  sent other data. It is checked now. Sites that download from a server with a certificate of their own authority name that authority in
  `curl.cainfo` of `php.ini`.
- On MySQL and MariaDB, restoring a course left out pronunciation rules that differ from another one only in upper and lower case or
  accents, such as the patterns "\d+" and "\D+".

## 1.0.1 - 2026-12-31

- The dictionary card no longer covers the word it explains. It opens below or above the word and scrolls where there is little room.

## 1.0.0 - 2026-12-27

First stable version. The code is the same as in 0.7.3.

- All browser tests also run in Firefox now.

## 0.7.3 - 2026-12-26

- The launcher no longer lies on buttons and links of a page, for example on "Save" of a question preview on a phone. When
  the page stands still after scrolling, the launcher looks for a free place near its corner and shows only its icon where
  the space is narrow. Corner, stored settings and Alt+K are unchanged.
- On phones, the launcher lies below the open course index and the open block drawer. The open toolbar stays above them.
- Launcher and toolbar also keep clear of bars that stick to the lower edge while the page scrolls, such as status
  bars of other plugins in a quiz attempt.
- A word lookup, a usage count or a change of the policy after the session has ended no longer opens the login page over
  the page, so an unsaved answer in a quiz stays. The toolbar shows a message instead. Requests without an answer
  end after 60 seconds.
- Passages in a language for which the device has no allowed voice are left out with a message, as it was for whole pages.
  Before, the browser chose a voice itself, which could be one that sends the text online.
- Definitions and pronunciation rules with a "<", such as "p<0.05", are no longer cut. Before, such a rule also kept the
  reading configuration of its course from loading in the Moodle App.
- Links and text on the accent colour are readable in dark mode.
- A selected word with signs such as `<b>` is looked up. The dictionary answered with an error before.
- On Moodle 4.5, the states in the control centre and in the compliance report have their colour, and distances, numbers and
  muted texts look like on newer versions.

## 0.7.2

- The launcher and the toolbar no longer lie over other fixed controls in the same corner, such as a sticky footer or the
  badge of an exam monitor: they move up. Controls that are scrolled into view stay above the launcher, and pages with a
  low footer get some space at their end, so that "Finish attempt" in a secure window can be reached.
- On Moodle 4.5, managers without site configuration find the control centre in the administration menu.
- Names with characters such as `&` are shown correctly.
- Layout: the locks in the policy form stand on lines of their own, and the compliance report fits the screen of a phone.

## 0.7.1

Security.

- Dictionary sources and the catalogue URL must use https, also after a redirect. A pack that was installed from an
  http address keeps working, but it is no longer rebuilt: the Rebuild button and the monthly task report that the
  address is not accepted. An http catalogue URL is not read any more and the Dictionary packs tab says so.
- Downloads stop above 20 GB, builds stop above 100 GB of unpacked data or at a line longer than 16 MB, and both stop
  when less than 500 MB of disk space is free. The installed pack stays in place when a build is stopped.

## 0.7.0

Compliance and release. First beta.

- Accessibility conformance report: a Compliance tab in the control centre (`admin/compliance.php`) with a report in
  the VPAT 2.5 format, WCAG 2.2 edition, for the ReadAssist interface: product details, evaluation methods, terms,
  and every level A and AA success criterion with its conformance level and remarks. Two criteria are Partially
  Supports: 2.1.1 Keyboard (Listen, Define and Add card start from a text selection) and 2.4.11 Focus Not Obscured
  (the toolbar is fixed to a lower corner). Download report saves it as a document of its own (HTML) for
  procurement files and printing.
- Site checks next to the report: whether ReadAssist is on, whether students may use it, where speech is made (online
  voices), Safe Exam Browser lockdown, installed dictionary packs and the retention of the usage counters. A data
  protection table lists everything ReadAssist keeps, on the server and in the browser.
- Right-to-left layout: the Back to the spoken text button and the student preview bar stay centred in right-to-left
  languages, paddings of the launcher, capsule and preview bar follow the reading direction, and the reading player
  and study sheet of the Moodle App mirror. Page text shown in the toolbar (titles, key points, speed reader) and
  dictionary entries take their own direction, and dictionary entries carry the language of the pack.
- The study and policy drawers are `div` elements with the dialog role (axe-core reported the role as not allowed on
  `aside`). The control centre link in the policy drawer and the feature lock rows are at least 24 pixels high.
- Behat acceptance tests: reading a page aloud, Exam-Safe and No-Go for students and teachers, setting a policy from
  the toolbar, the quiz Listen buttons, Book auto-advance and Stay here, and the compliance page. Speech is replaced by
  a stand-in during the tests, so they run without voices. New data generator for policies
  (`local_readassist > policies`).
- README screenshots in `docs/screenshots/`.

## 0.6.0

Classroom and mobile.

- Quiz reader: on quiz attempt and review pages each question has a Listen button next to its number that reads the
  question number, text and answer options, and pauses and resumes. Available wherever read aloud is, Exam-Safe
  included.
- Book reader: on Book chapters the toolbar reads the chapter content only. When a chapter has been read to the end,
  a five second countdown with a Stay here button opens the next chapter the user can see, which goes on reading.
  When the browser does not allow speech on the new page without a tap, the toolbar asks for one press of play.
- Moodle App: the plugin registers with the app (`db/mobile.php`). A reading player docks above the tab bar on
  course and activity pages and reads the formatted text of the page with the device voices, sentence by sentence
  with highlighting, using the same sentence splitting, voice ranking, pronunciation rules and key points as the
  site (the shared AMD builds are loaded into the app). A study sheet offers key points, the dictionary for a
  selected word, wider text spacing and colour tints, as the policy allows. Android builds of the app cannot speak
  in their web view, so there play opens the page in the device browser with automatic login. A ReadAssist item in
  the app menu turns the player on or off and sets spacing and tint for the device.
- New web service `local_readassist_get_reading_config` (Moodle App service): policy, reading language,
  pronunciation rules and web address of a course or activity.
- Backup and restore: course backups hold the course policy and course pronunciation rules, activity backups the
  activity policy. Restored into a new course, or an existing course with its settings overwritten, the course
  policy replaces the existing one; rules already in the course are not added twice; activities keep their policy
  on restore, import and duplication. Values from the backup are checked as in the forms, and nothing is restored
  for users without `local/readassist:configurecourse`.

## 0.5.0

Study tools.

- Study drawer, opened from the book button of the toolbar, with four tabs: Key points, Flashcards, Outline and
  Reading. It shows the word count and the time to read and to listen at the chosen speed.
- Key points: the four sentences that carry the most information on the page, picked in the browser with TF-IDF over
  the paragraphs (stopwords for English, German, French, Spanish, Italian, Dutch and Portuguese). Selecting one
  scrolls to it and highlights it for a moment.
- Outline of the page headings, with the same jump.
- Reading display: Atkinson Hyperlegible and OpenDyslexic fonts (bundled, SIL Open Font License), wider line, letter
  and word spacing as in WCAG 1.4.12, and seven colour tints laid over the page. Applies to the content area only,
  while the toolbar is open; icons, code and formulas keep their fonts. Available in Exam-Safe mode too.
- Bionic reading: the first letters of every word drawn stronger with the CSS Custom Highlight API, so the page is
  not changed.
- Speed reader (RSVP) from the selection or from the first sentence on screen: 250 to 750 words per minute, the
  focus letter of each word kept in one place, longer pauses after sentences and clauses, keyboard controls.
- Focus sound: brown noise made in the browser with the Web Audio API, with a volume control. No sound file.
- Flashcards: Add card in the selection bar and + Flashcard in the dictionary card. Cards keep the word, part of
  speech, IPA, first definition and the sentence around the word. They are kept in IndexedDB on the device, per
  course, in a store named with a hash of the user and site so people sharing a computer do not see each other's.
- Exports made in the browser: Anki deck (CSV with UTF-8 byte order mark and Anki header lines, spreadsheet formulas
  neutralised) and Cornell notes in Markdown (headings and cards as cues, key points as the summary).
- Looked-up words are kept on the device for 30 days (1 day when not found), so repeat lookups need no request.
- Policy: new features `study` (Full Study only: drawer, outline, speed reader, focus sound) and `readingaids`
  (Full Study and Exam-Safe). Key points follow the TL;DR lock, bionic reading the bionic lock, flashcards and
  exports the exports lock, which also covers Safe Exam Browser.
- Study tool uses are added to the anonymous usage counters, once per tool and page.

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
