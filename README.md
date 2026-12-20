# ReadAssist for Moodle (`local_readassist`)

[![Moodle Plugin CI](https://github.com/Fliega/moodle-local_readassist/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-local_readassist/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3+](https://img.shields.io/badge/Moodle-4.5%20to%205.3%2B-f98012)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)

ReadAssist reads Moodle pages aloud and adds reading and study tools for every learner, without cloud services,
licence fees or API keys. Speech runs on the voices already in the learner's browser, word definitions come from
dictionary packs stored on your own server, and nothing a learner reads or looks up leaves your site.

Teachers and administrators decide where ReadAssist may be used: Full Study, Exam-Safe (read aloud only, as an
accessibility aid during exams) or No-Go, for the whole site, a course category, a course or a single quiz.

> **Status: alpha (0.1.0).** This release contains the policy engine, the policy settings in course, activity and
> category settings, and the control centre. The reading toolbar, the dictionary and the study tools follow in the
> next releases. Not for production use yet.

## Features in this release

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
| Control centre > Site policy | Turn ReadAssist on or off, the site mode, site feature locks, Safe Exam Browser lockdown |
| Category > More > ReadAssist policy | Mode and feature locks for every course and subcategory inside |
| Course settings > ReadAssist | Mode and feature locks for the course |
| Activity settings > ReadAssist | Mode and feature locks for one activity, for example a quiz |
| Control centre > Pronunciation | Site pronunciation rules |
| Control centre > Dictionary packs | Packs found in `$CFG->dataroot/readassist/dict/` |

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

Dictionary packs are files in `$CFG->dataroot/readassist/dict/`, outside the database. Uninstalling the plugin
removes them.

## Privacy

The plugin tables hold no user ids. Study notes, flashcards and voice settings stay in the learner's browser. The only
personal data on the server is the reading language a user picks, kept as a user preference and included in privacy
exports.

## Roadmap

- Offline dictionary: SQLite lookup engine, dictionary pack sync and upload, monthly pack updates
- Reading toolbar: read aloud with word highlighting that does not change the page, voice ranking, pronunciation
  rules applied in speech
- Study tools: key takeaways, bionic reading, speed reading, focus sounds, Anki and Cornell notes exports
- Moodle App support, quiz question readers, Book chapter auto-advance, course backup and restore of policies
- Accessibility conformance report and right-to-left layout

## Running the tests

From the Moodle root:

```bash
vendor/bin/phpunit --testsuite local_readassist_testsuite
```

## License

Copyright 2026 Fliega ([github.com/Fliega](https://github.com/Fliega)).

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public
License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later
version. See [LICENSE](LICENSE).

Use at your own risk.
