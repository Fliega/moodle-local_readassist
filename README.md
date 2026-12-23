# ReadAssist for Moodle (`local_readassist`)

[![Moodle Plugin CI](https://github.com/Fliega/moodle-local_readassist/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-local_readassist/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3+](https://img.shields.io/badge/Moodle-4.5%20to%205.3%2B-f98012)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)

ReadAssist reads Moodle pages aloud and adds reading and study tools for every learner, without cloud services,
licence fees or API keys. Speech runs on the voices already in the learner's browser, word definitions come from
dictionary packs stored on your own server, and nothing a learner reads or looks up leaves your site.

Teachers and administrators decide where ReadAssist may be used: Full Study, Exam-Safe (read aloud only, as an
accessibility aid during exams) or No-Go, for the whole site, a course category, a course or a single quiz.

> **Status: beta (0.7.0).** All planned features are in: the policy engine, the control centre, the dictionary
> packs, the web services, the reading toolbar with read aloud and the dictionary card, the study tools, quiz and Book
> readers, Moodle App support, backup and restore of policies, the accessibility conformance report and right-to-left
> layout. Test it on a staging site before you use it in production.

![The reading toolbar reading a course page](docs/screenshots/toolbar.png)

## Features

- **Reading toolbar on every page:** a compact capsule in the corner (Alt+K) reads the page aloud from the first
  sentence on screen (Alt+R), with sentence and word highlighting that does not change the page, a progress ring,
  previous and next sentence, five speeds and a voice picker. The spoken sentence is kept on screen; scroll away and
  a Back to the spoken text button appears. A line spotlight dims everything but the line being read.
- **Best voice first, offline by default:** natural and premium voices of the device rank ahead of older robotic
  ones. Voices that send the text to the browser maker are only used when the site allows them.
- **Speech that reads like a person:** site and course pronunciation rules (whole words, any case), citation marks
  such as [12] skipped, web addresses read as "web link", English abbreviations read in full (Dr. Smith is Doctor,
  Oak Dr. is Drive), quoted speech read slightly higher. Text in another language is read with a voice for that
  language.
![The dictionary card for a selected word](docs/screenshots/dictionary.png)

- **Selection and dictionary:** select text to listen to it; double-click a word, or select it and choose Define, for
  the dictionary card with syllables, IPA, part of speech, definitions, examples, synonyms and a slow pronunciation.
- **Study drawer:** the book button opens key points (the most informative sentences, picked in the browser with
  TF-IDF, each one a link back to its place in the page), an outline of the headings, flashcards, and the reading
  display. The drawer shows how long the page takes to read and to listen to.
![The study drawer with the key points of the page](docs/screenshots/study.png)

- **Reading display:** Atkinson Hyperlegible or OpenDyslexic, wider text spacing (WCAG 1.4.12) and seven colour
  tints over the page, for the content area only. Also on in Exam-Safe mode, as an accessibility aid.
- **Bionic reading, speed reading and focus sound:** stronger first letters drawn without changing the page; a speed
  reader (RSVP) from 250 to 750 words per minute with a fixed focus letter; brown noise made in the browser.
- **Flashcards and exports, kept on the device:** Add card from the selection or the dictionary card saves the word,
  its definition and the sentence around it in the browser, per course. Export them as an Anki deck (.csv) or as
  Cornell notes (.md) with the outline and key points. Nothing is sent to the server.
- **Quiz questions one at a time:** on quiz attempt and review pages every question gets a Listen button next to its
  number. It reads the question number, the question text and the answer options in order, and pauses and resumes.
  Read aloud stays available in Exam-Safe mode, so a quiz can allow it as an accommodation while the study tools stay
  off.
- **Book chapters that lead on:** on a Book chapter only the chapter is read, not the navigation around it. At the
  end of a chapter a five second countdown opens the next chapter the learner can see, with a Stay here button, and
  the next chapter goes on reading. Where the browser does not let a new page speak on its own, play asks for one
  press.
- **Moodle App:** a reading player docks above the tab bar on course and activity pages in the official app. It
  reads the formatted text of the page (pages, Book chapters, quiz questions) with the voices of the device, with
  the same pronunciation rules and policy as the site, and opens a study sheet with key points, the dictionary for a
  selected word, wider text spacing and colour tints. The ReadAssist item in the app menu turns the player on or off
  for the device. The Android app has no speech in its web view, so there the play button opens the page in the
  browser of the device, logged in, where the toolbar reads it.
- **Backup, restore and duplication:** course backups carry the course policy, the course pronunciation rules and the
  policy of every activity, such as an Exam-Safe quiz. Restoring into a new course, or into an existing course with
  its settings overwritten, brings them back; duplicated activities keep their policy. A rule the course already has
  is not added twice, and nothing is restored for users who may not set ReadAssist policies there.
- **Policy where it applies:** teachers see a shield in the toolbar with the policy cascade of the page, change the
  mode and feature locks of the activity or course on the spot, and check the result in a student preview. On No-Go
  pages they still see the toolbar so they can undo it; students see nothing.
![The policy drawer of a quiz, opened from the shield of the toolbar](docs/screenshots/policy.png)

- **Four-tier policy cascade:** Site, Course category (every level), Course and Activity. The site policy is the
  starting point. Once a category, course or activity is Exam-Safe or No-Go, everything inside it can only be made
  stricter.
- **Feature locks:** turn off the dictionary, key takeaways, bionic reading or exports one by one while Full Study
  stays on. Locks set higher up stay on further down.
- **Safe Exam Browser lockdown:** pages opened in Safe Exam Browser always get Exam-Safe mode, with keyboard
  shortcuts and downloads off.
- **Policy where teachers already work:** a ReadAssist section in the course settings form and in every activity
  settings form, and a ReadAssist policy page in the category settings menu.
- **Control centre** (Site administration > Plugins > Local plugins > ReadAssist control centre): a readiness strip
  with the next recommended step, every category, course and activity policy on one page, the site policy, site
  pronunciation rules, and the installed dictionary packs.
- **Pronunciation rules:** words or patterns that read aloud says differently, for one language or all of them.
- **Dictionary packs built on your server:** pick a language and Moodle downloads the open Wiktionary data published
  by [kaikki.org](https://kaikki.org/) and builds a compact SQLite pack in the background: definitions, examples,
  IPA, syllables, synonyms, and inflected forms that lead to their base form (studying to study). No pack host,
  account or API key. Servers without internet access upload the source file or copy it into the import folder.
  Installed packs are rebuilt every month so they follow Wiktionary.
- **Web services checked on the server:** word lookup, policy changes from the page, and usage counting. A lookup on
  an Exam-Safe or No-Go page, in Safe Exam Browser or where the dictionary is locked is refused, whatever the page
  sends.
- **Course pronunciation rules:** teachers add their own rules in the course (More > ReadAssist pronunciation), on top
  of the site rules.
- **Anonymous usage totals:** read aloud plays, dictionary lookups and study tool uses per course and day, shown on
  the Usage tab of the control centre. Counters are deleted after 400 days.
- **Clean up on delete:** policies, pronunciation rules and counters go with the category, course or activity they
  belong to. Policy changes are logged.
- **Accessibility conformance report:** the Compliance tab of the control centre shows a report in the VPAT 2.5
  format (WCAG 2.2 edition) for the ReadAssist interface, every level A and AA criterion with remarks, next to the
  settings of your site that matter for accessibility and data protection (online voices, the student role, Safe
  Exam Browser lockdown, dictionary pack licences, counter retention). Download it as an HTML document for
  procurement files.
- **Right-to-left languages:** the toolbar, drawers and Moodle App player mirror for Arabic, Hebrew and other
  right-to-left languages, and text in another direction than the page is shown in its own direction.

## Requirements

- Moodle 4.5 LTS or later (tested up to 5.3 and Moodle main).
- PHP 8.1 or later. The PHP `sqlite3` extension is needed for word definitions only.

## Installation

1. Download the zip of the latest release, or clone this repository into `local/readassist` (`public/local/readassist`
   on Moodle 5.1 and later).
2. Visit Site administration > Notifications to finish the installation.
3. Open Site administration > Plugins > Local plugins > ReadAssist control centre.

## Configuration

| Where | What |
| --- | --- |
| Control centre > Site policy | Turn ReadAssist on or off, the site mode, site feature locks, Safe Exam Browser lockdown, online voices |
| Reading toolbar > shield | Mode and feature locks of the activity, course or category being viewed, with a student preview |
| Category > More > ReadAssist policy | Mode and feature locks for every course and subcategory inside |
| Course settings > ReadAssist | Mode and feature locks for the course |
| Activity settings > ReadAssist | Mode and feature locks for one activity, for example a quiz |
| Control centre > Pronunciation | Site pronunciation rules |
| Course > More > ReadAssist pronunciation | Pronunciation rules of one course |
| Control centre > Usage | Anonymous usage totals of the last 30 days |
| Control centre > Dictionary packs | Install, rebuild and delete packs, build from your own URL or file, catalogue URL, monthly updates |
| Control centre > Compliance | Accessibility conformance report and site checks, with download |

## Capabilities

| Capability | Default roles | Allows |
| --- | --- | --- |
| `local/readassist:use` | Guest, Authenticated user, Student, Teacher, Editing teacher, Manager | Using ReadAssist |
| `local/readassist:configurecourse` | Editing teacher, Manager | Setting the policy of courses and activities |
| `local/readassist:managesite` | Manager | The control centre and category policies |

## Data stored

| Table | Contents |
| --- | --- |
| `local_readassist_policy` | One row per category, course or activity with its own policy: mode and feature locks |
| `local_readassist_pron` | Pronunciation rules of the site or a course |
| `local_readassist_stats` | Anonymous daily usage totals per course, with no user ids |

Dictionary packs are files in `$CFG->dataroot/readassist/dict/`, outside the database. Source files wait in
`$CFG->dataroot/readassist/import/`. Uninstalling the plugin removes both folders.

## Dictionary packs

1. Open Control centre > Dictionary packs and click **Install** next to a language. The next cron run downloads the
   source and builds the pack; the tab shows the progress. Simple English builds in a few minutes; the full English
   Wiktionary download is about 3 GB and takes a few hours.
2. The list of sources is `dictionaries.json` in this plugin. A newer copy is read once a day from the catalogue URL
   (by default this repository), so new sources appear without a plugin upgrade. Clear the URL to use only the
   bundled list.
3. **Build from your own source** takes any JSON Lines file made by
   [wiktextract](https://github.com/tatuylonen/wiktextract), gzip compressed or not, from an https URL, an upload, or a file
   copied into the import folder (for files over the upload limit and servers without internet access).
4. The PHP `sqlite3` and `zlib` extensions are needed. Downloads follow the site HTTP security settings and need
   about three times the download size in free disk space while the pack is built. Downloads over 20 GB and sources
   over 100 GB unpacked are refused, and 500 MB of disk space always stay free.

Dictionary data comes from Wiktionary and is available under CC BY-SA 4.0 and the GFDL. Each pack keeps the name and
address of its source.

## Web services

| Function | Use |
| --- | --- |
| `local_readassist_lookup_word` | Looks a word up in the pack of the reading language. Refused where the policy turns the dictionary off. Also in the Moodle App service |
| `local_readassist_save_policy` | Sets the mode and locks of a category (`managesite`), course or activity (`configurecourse`) and returns the policy now in effect |
| `local_readassist_record_usage` | Adds read aloud (`tts`) or study tool (`study`) uses, up to 100 per call, to the course counters. Also in the Moodle App service |
| `local_readassist_get_reading_config` | Policy, reading language, pronunciation rules and web address of a course or activity, for the reading player of the Moodle App. In the Moodle App service |

## Privacy

The plugin tables hold no user ids. Study notes, flashcards and voice settings stay in the learner's browser. The only
personal data on the server is the reading language a user picks, kept as a user preference and included in privacy
exports.

The Moodle App keeps the player settings (on or off, spacing, tint, speed) on the device.

Speech runs in the browser. By default only voices that run on the device are used, so the text being read never
leaves it. If the site turns on online voices (Control centre > Site policy), browsers may send the text being read to
their maker's speech service, for example the Natural voices of Microsoft Edge.

## Accessibility

ReadAssist aims at WCAG 2.2 level AA. The Compliance tab of the control centre holds the full conformance report.
Known gaps: Listen, Define and Add card start from a text selection, which keyboard users make with caret browsing
(2.1.1), and the toolbar, fixed to a lower corner, can cover a focused page element behind it (2.4.11).

![The compliance tab with the site checks](docs/screenshots/compliance.png)

## Roadmap

- Speech inside the Android app, once its web view can speak
- Keyboard command to look up the word at the reading position
- Submission to the Moodle plugins directory

## Running the tests

From the Moodle root:

```bash
vendor/bin/phpunit --testsuite local_readassist_testsuite
vendor/bin/behat --config <behat dataroot>/behatrun/behat/behat.yml --tags=@local_readassist
```

## License

Copyright 2026 Fliega ([github.com/Fliega](https://github.com/Fliega)).

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public
License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later
version. See [LICENSE](LICENSE).

The bundled fonts in `fonts/` are licensed under the SIL Open Font License 1.1: Atkinson Hyperlegible (Braille
Institute of America) and OpenDyslexic (Abbie Gonzalez). Their licence texts are next to them.

Use at your own risk.
