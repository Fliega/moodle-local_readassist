# ReadAssist for Moodle

A local plugin that reads Moodle pages aloud and adds a dictionary, reading aids and study tools. Policies control where
each function may be used, including during exams.

[![CI](https://github.com/Fliega/moodle-local_readassist/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-local_readassist/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-local_readassist?include_prereleases&label=release)](https://github.com/Fliega/moodle-local_readassist/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Feature reference](docs/features.md) · [Dictionary packs](docs/dictionary-packs.md) · [Changelog](CHANGELOG.md) ·
[Support](SUPPORT.md)

![Course page with the reading toolbar and a highlighted sentence](docs/screenshots/toolbar.png)

## Overview

Reading services for websites often process page content on external servers and require a licence or an API key.
ReadAssist uses the voices that are installed on the learner's device and dictionary data stored on the Moodle server. By
default, the text being read is not sent to an external service.

Administrators and teachers decide where the functions are available. Each category, course and activity can use the mode
*Full Study*, *Exam-Safe* (reading aloud and reading display only) or *No-Go*. This makes it possible to offer reading
aloud as an accommodation in a quiz while the dictionary and the study tools are switched off.

## Features

### Reading

- Reading toolbar with sentence and word highlighting, five speeds, voice selection and a line spotlight
- Pronunciation rules for the site and for courses
- Reader for quiz questions, and a Book reader that continues with the next chapter
- Reading player in the Moodle App
- Fonts for easier reading, wider text spacing, colour tints, bionic reading and a speed reader

### Studying

- Dictionary card with definitions, IPA, syllables, examples and synonyms
- Study drawer with key points and an outline of the page
- Flashcards stored in the browser, with export for Anki and as Cornell notes

### Administration

- Policies for site, category, course and activity; lower tiers can only be stricter once a tier is Exam-Safe or No-Go
- Separate locks for the dictionary, key points, bionic reading and exports
- Exam-Safe mode in Safe Exam Browser
- Control centre with policies, pronunciation rules, dictionary packs and anonymous usage totals
- Accessibility conformance report in the VPAT 2.5 format, with download
- Support for right-to-left languages

The [feature reference](docs/features.md) describes all functions in detail.

## Screenshots

**Dictionary card for a selected word**

![Dictionary card with definition and pronunciation of a word](docs/screenshots/dictionary.png)

**Study drawer with key points**

![Study drawer with the key points of the page](docs/screenshots/study.png)

**Policy of a quiz**

![Policy drawer of a quiz with modes and feature locks](docs/screenshots/policy.png)

**Accessibility conformance report and site checks**

![Compliance tab of the control centre](docs/screenshots/compliance.png)

## Compatibility

| | |
| --- | --- |
| Component | `local_readassist` |
| Install path | `local/readassist` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.0.0 |
| Dependencies | None. PHP extensions `sqlite3` and `zlib` for dictionary packs |

## Quality

| What | How much, version 1.0.0 |
| --- | --- |
| Unit tests | 96 tests with 961 checks, on Moodle 5.3 with PostgreSQL and MariaDB, on Moodle 4.5 with PostgreSQL |
| Browser tests | 15 scenarios with 167 steps in Chrome and in Firefox on Moodle 5.3, in Chrome on Moodle 4.5 |
| Launcher beside the controls of other pages | 483 scroll positions on 18 pages in three widths, also with open drawers, from right to left and beside buttons of other plugins: no control covered |
| Suites of other plugins with ReadAssist installed | Timeline question type (15 scenarios), CertLedger (25), Exam Heartbeat (8) |
| Data | 200 pronunciation rules, 61 policies in one course, a dictionary of 20,002 words, backup and two restores |
| Outages | ended session and cut connection during a quiz attempt |

The code is the same as in version 0.7.3, from which the figures of the trials come.
Not tested: Safari, screen readers, voices of phones, and the full English dictionary pack. The figures do
not replace a trial on your own site. The
[test plan](https://github.com/Fliega/moodle-local_readassist/blob/main/docs/TEST_PLAN.md) describes all cases, the test
data and the measured figures.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-local_readassist/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `local/readassist`
   (`public/local/readassist` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Open *Site administration > Plugins > Local plugins > ReadAssist control centre*.
4. For word definitions, install a [dictionary pack](docs/dictionary-packs.md). This requires cron and the PHP extensions
   `sqlite3` and `zlib`.

## Configuration

| Location | Options |
| --- | --- |
| Control centre > Site policy | Switch ReadAssist on or off, site mode, locks, Safe Exam Browser, online voices |
| Control centre > Pronunciation | Pronunciation rules of the site |
| Control centre > Dictionary packs | Install, rebuild and delete packs, own sources, catalogue URL, monthly updates |
| Control centre > Usage | Anonymous usage totals of the last 30 days |
| Control centre > Compliance | Accessibility conformance report and site checks |
| Category > More > ReadAssist policy | Mode and locks for all courses and subcategories |
| Course settings > ReadAssist | Mode and locks for the course |
| Course > More > ReadAssist pronunciation | Pronunciation rules of the course |
| Activity settings > ReadAssist | Mode and locks for one activity |
| Reading toolbar > shield | Mode and locks of the current activity, course or category, with a student preview |

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `local/readassist:use` | Guest, authenticated user, student, teachers, manager | Use ReadAssist |
| `local/readassist:configurecourse` | Editing teacher, manager | Set the policy of courses and activities |
| `local/readassist:managesite` | Manager | Control centre and category policies |

## Web services

| Function | Purpose | Moodle App |
| --- | --- | --- |
| `local_readassist_lookup_word` | Look up a word in the pack of the reading language | Yes |
| `local_readassist_get_reading_config` | Policy, language, pronunciation rules and address of a course or activity | Yes |
| `local_readassist_record_usage` | Add read aloud (`tts`) or study tool (`study`) uses, up to 100 per call, to the counters | Yes |
| `local_readassist_save_policy` | Set the policy of a category (`managesite`), course or activity (`configurecourse`) | No |

The server checks the policy on every lookup. Requests are refused on Exam-Safe and No-Go pages, in Safe Exam Browser, and
where the dictionary is locked.

## Security and privacy

- Speech is produced in the browser. By default, only voices that run on the device are used.
- When the site allows online voices, browsers may send the text being read to the speech service of their maker, for
  example for the Natural voices of Microsoft Edge.
- Flashcards, study notes and voice settings stay in the browser of the learner. The Moodle App keeps the player settings
  on the device.
- The plugin tables contain policies, pronunciation rules and daily usage totals per course. They hold no user ids.
- The only personal data on the server is the reading language selected by a user. It is stored as a user preference and
  included in privacy exports.
- The server connects to kaikki.org or another configured source to build dictionary packs, and to GitHub for the
  catalogue. Only https addresses are accepted.

## Backup and restore

Course backups contain the course policy, the course pronunciation rules and the policy of each activity. They are restored
into new courses, and into existing courses when their settings are overwritten. Duplicated activities keep their policy.
Existing pronunciation rules are not added twice. Nothing is restored for users who may not set ReadAssist policies.

## Accessibility

The target is WCAG 2.2 level AA. The Compliance tab of the control centre contains the full conformance report. Two
criteria are partially supported:

- **2.1.1 Keyboard:** Listen, Define and Add card start from a text selection. Keyboard users need caret browsing for it.
- **2.4.11 Focus Not Obscured:** the toolbar in the lower corner can cover a focused element of the page.

## Known limitations

- The available voices and their quality depend on the browser and the device.
- The Android version of the Moodle App cannot speak in its web view. The page opens in the browser of the device instead.
- After an automatic change to the next Book chapter, some browsers require one press of the play button.
- Flashcards are stored per browser and are not transferred between devices.
- Large dictionary packs need considerable disk space and time, see [Dictionary packs](docs/dictionary-packs.md).

## Roadmap

- Speech in the Android app when its web view supports it
- Keyboard command for looking up the word at the reading position
- Submission to the Moodle plugins directory

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.

The fonts in `fonts/` are licensed under the SIL Open Font License 1.1: Atkinson Hyperlegible (Braille Institute of
America) and OpenDyslexic (Abbie Gonzalez). Their licence texts are stored next to them. Dictionary data from Wiktionary is
available under CC BY-SA 4.0 and the GFDL.
