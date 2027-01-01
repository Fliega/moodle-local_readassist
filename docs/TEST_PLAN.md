# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 4.5 to 5.3 with PHP 8.1 or later, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `local/readassist` (from Moodle 5.1 on `public/local/readassist`) and installed under *Site
  administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The
  script below needs both.
- The PHP extensions `sqlite3` and `zlib` for the dictionary
- Chrome or Edge with at least one voice, loudspeakers, and a phone or the phone view of the browser with 390 pixels width

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php local/readassist/tests/real/seed.php --students=60 --words=20000 --password=choose-one
```

The script takes about a minute and a half. It replaces the English dictionary pack of the site by a small one. Delete the
two courses afterwards to remove everything except the people and the pack.

## Test data

| Data | Content |
|---|---|
| Course RA-CELL, "Cells A & B" | Full Study, four separate groups, 200 pronunciation rules such as "BIO7" to "Biology 7" |
| "Long text" | 80 parts with headings, 80 links, "p<0.05" in every sentence |
| "List of sources" | 120 links, one below the other |
| "Arabic text" | 60 sentences from right to left |
| "Handbook A & B" | 30 chapters, chapter 3 is hidden |
| "Practice quiz" | 10 questions of four types on one page |
| Course RA-EXAM | Exam-Safe, a quiz with 10 questions, 60 pages with a policy of their own |
| `ra_teacher`, `ra_tutor` | teacher with and without editing rights |
| `ra_s1` to `ra_s60` | learners, names such as `<b>Ann</b>`, Łukasz, محمد and 王 |
| Dictionary | 20,002 English words, among them "membrane" and "significant" |
| Usage | 420 days for three courses |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite local_readassist_testsuite` | no failures, no deprecations of Moodle |
| One test | `vendor/bin/phpunit --filter test_lookup_keeps_less_than_sign` | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@local_readassist` | all scenarios pass |
| JavaScript tests | `node --test 'tests/js/*.test.mjs'` in the folder of the plugin, with Node 22.15 or newer; no Moodle needed | no failures |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 local/readassist` | no output |
| JavaScript build and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by a unit or browser test.

## Short round

- [ ] TP-01 Open "Long text" as `ra_s5`. The launcher stands in the lower left corner. Alt+K opens and closes the toolbar.
  (automatic)
- [ ] TP-02 Press play. The first sentence on the screen is read and marked, "p<0.05" is spoken as "p below five percent".
- [ ] TP-03 Double-click "membrane". The dictionary card shows "A thin layer around a cell."
- [ ] TP-04 Double-click "significant". The definition ends with "p<0.05." and is not cut. (automatic)
- [ ] TP-05 Open the study drawer. Key points and outline have entries, and each one leads to its place on the page.
- [ ] TP-06 Open "List of sources" with 390 pixels width and scroll slowly to the end. Whenever the page stands still, no
  link is below the launcher. (automatic)
- [ ] TP-07 Open the quiz of RA-EXAM. Every question has a *Listen* button, the study tools are missing. (automatic)
- [ ] TP-08 As `ra_teacher`, set the activity to No-Go with the shield in the toolbar. The launcher is gone for `ra_s5`.
- [ ] TP-09 Open the control centre as administrator, all tabs. No error, 63 policies, no notice of PHP.
- [ ] TP-10 Switch to dark mode. Text on coloured buttons is readable.
- [ ] TP-11 Look at the browser console after these steps. No errors of the plugin.
- [ ] TP-12 On Moodle 4.5, open the control centre with all its tabs and the compliance report. *Ready* is green, *Partially Supports*
  yellow and other labels grey, with distances between them, as on 5.3.

## Launcher and other controls

- [ ] TP-20 Scroll through a course page, a forum, the calendar, a settings form and the question bank with 390, 768 and
  1366 pixels width. At every stop, click what is next to the launcher: the click reaches the page.
- [ ] TP-21 Open and close the course index and the block drawer. The launcher moves beside them and does not lie on
  their entries.
- [ ] TP-22 Open the question preview of a long question on a phone and press *Save*. It works at the first tap.
- [ ] TP-23 Install a second plugin with a button in a corner, for example Annotator or an exam monitor. Both buttons can
  be used. Scroll to the end of the page: the help button of Moodle can be used too.
- [ ] TP-24 Press Tab from the start of the page. The launcher gets the focus, Enter opens the toolbar, Escape closes it.
  (automatic)
- [ ] TP-25 Move the toolbar to the other corner and reload. It stays there.
- [ ] TP-26 Open "Arabic text" with the language Arabic. Launcher and toolbar are mirrored.
- [ ] TP-27 At 390 pixels, open the course index and then the block drawer. The launcher is behind them. Close them: it is back in
  its corner and opens the toolbar. (automatic)
- [ ] TP-28 Open the question preview in windows between 360 and 1000 pixels width and 500 and 900 pixels height, and scroll in small
  steps. The launcher never lies on a button that can be pressed. Buttons that are switched off, such as *Start again* in a new
  preview, may be below it.
- [ ] TP-29 With a plugin that shows a bar at the lower edge of a quiz attempt, open an attempt at 390 pixels and scroll in steps to the
  end. The text and the buttons of the bar are never below the launcher. (a bar that sticks to the edge: automatic)

- [ ] TP-76 On a phone, open a page whose last line is next to the launcher. Tap left, right and above the launcher: each tap reaches the
  page. Scroll to the end: the last line stands above the launcher, and above the open toolbar too. (automatic)

## Reading and studying, as a learner

- [ ] TP-30 Pause, resume, next and previous sentence, all five speeds. The mark follows the voice.
- [ ] TP-31 Scroll away while it reads. *Back to the spoken text* appears and leads back.
- [ ] TP-32 Read chapter 2 of "Handbook A & B" to the end. After the countdown, chapter 4 opens and reading goes on. The
  hidden chapter 3 is left out. (automatic)
- [ ] TP-33 Read "Arabic text". An Arabic voice is chosen; without one, a message says so and nothing
  is read. (automatic)
- [ ] TP-34 Choose OpenDyslexic, wide spacing and a tint, reload. The choice is kept.
- [ ] TP-35 Add three flashcards and export them for Anki. The file has three lines, "p<0.05" is complete.
- [ ] TP-36 Start the speed reader with 750 words per minute and close it with Escape. The focus is back on the button.
- [ ] TP-37 Look up a word that does not exist. The card says that it was not found.
- [ ] TP-75 Look up a word in the middle, at the top and at the bottom of a window of 1200 x 600 pixels. The word stays visible beside the card, also after the entry has loaded.
- [ ] TP-77 Slow the network down to 8 seconds per request, double-click "membrane" and then at once "significant". The card of
  "significant" keeps its own entry when the first answer comes in. The same in the Moodle app with *Define*. (automatic)
- [ ] TP-78 Set the course language to a children's or school version, such as "English (US) K-12", and press play. The text is read, and the
  study drawer opens. (automatic)
- [ ] TP-79 Open a page that holds only a picture and press play. The toolbar says that there is no text to read. (automatic)
- [ ] TP-80 Save three flashcards from the selection bar. A message confirms each one. Then double-click the cross of the first: only this
  card is gone. (automatic)
- [ ] TP-81 Tick the focus sound and take the tick away at once, several times, on a phone too. The sound follows the tick and never plays
  twice. (automatic)

## Policies, as teacher and administrator

- [ ] TP-40 Course RA-EXAM: set an activity to Full Study. The toolbar stays in Exam-Safe, because the course is stricter.
  (automatic)
- [ ] TP-41 Lock only the dictionary for a course. Double-clicking a word shows no card, key points still work.
- [ ] TP-42 `ra_tutor` sees no shield, and the course settings of ReadAssist are refused.
- [ ] TP-43 Add the rule "p<0.01" to "p below one percent" for the course, save, open it again. The "<" is still there.
  (automatic)
- [ ] TP-44 Enter a rule with a broken pattern. The form names the fault and keeps the text.
- [ ] TP-45 Open the page in Safe Exam Browser. Exam-Safe is active, Alt+K does nothing.
- [ ] TP-47 Look at the source of a page in RA-EXAM as `ra_s5` and search for the name of the category. It is not there. As `ra_teacher`
  the shield lists it. (automatic)
- [ ] TP-48 As `ra_teacher`, start to change a rule, end the session in a second tab and save. After the login the same rule is open again,
  unchanged. The same with a new rule, and as administrator with the site policy, the policy of a category and the address of the
  catalogue. (automatic)
- [ ] TP-46 Switch ReadAssist off for the site. No page loads its scripts.

## Refused access

- [ ] TP-50 As a learner, open `admin/manage.php`, `admin/compliance.php`, `pronunciation.php?courseid=...` and
  `admin/category_policy.php?contextid=...`. All refuse.
- [ ] TP-51 Call `local_readassist_save_policy` as a learner, with a foreign course, with mode 99 and with a wrong session
  key. All refuse, nothing changes. (automatic)
- [ ] TP-52 Call `local_readassist_lookup_word` for a course without enrolment. It refuses. With a word of 50,000 letters it
  answers "not found".
- [ ] TP-53 Call `local_readassist_record_usage` with the count 1000000000. It refuses. (automatic)

## Failures

- [ ] TP-60 Start a quiz attempt, write into the essay question, end the session in a second tab, then double-click a word.
  The page and the text stay, no login page opens. (automatic)
- [ ] TP-61 Change a policy with the shield after the session has ended. "The policy was not saved." appears above the button.
  (automatic)
- [ ] TP-62 Switch the network off and look up a word. The card shows a message; reading goes on.
- [ ] TP-63 Slow the network down to 8 seconds per request. One lookup sends one request, and the page stays usable.
- [ ] TP-64 Rename the file of the pack in the data folder (`readassist/dict/en.sqlite`). A lookup says that the dictionary is
  not available, reading goes on. After renaming it back, lookups work again.

- [ ] TP-83 Put a small source file on a test server with a certificate that it signed itself, and build a pack from its https address. The
  build fails with "SSL certificate problem", and no pack appears. Name the certificate in `curl.cainfo`, restart PHP and build again: it
  works. The same with the address of the catalogue, which otherwise shows only the bundled list. (automatic)

## Copies and deletion

- [ ] TP-70 Back up RA-CELL and restore it twice as new courses. Each copy has 200 rules. The same with RA-EXAM: 61
  policies each. (automatic)
- [ ] TP-71 Duplicate an activity with a policy. The copy has the same policy. (automatic)
- [ ] TP-72 Delete a copy. Its rules, policies and counters are gone, those of the original stay.
- [ ] TP-82 On MariaDB, add the patterns `\d+ mg` and `\D+ mg` and the terms "resume" and "résumé" to a course, then restore its backup
  into an existing course twice. Each of the four is there once. (automatic)
- [ ] TP-73 Export the personal data of a learner. It holds the reading language, if one was chosen, and nothing else.
- [ ] TP-74 Run the task "purge usage". Counters older than 400 days are gone.

## Real test

Use the data of the script with 60 learners on a site that also has the other plugins you use.

1. Take the pages of TP-20 as learner and as administrator. Scroll by about a third of the window and wait a moment each time.
   Goal: at no stop does the launcher lie on a control.
2. Work through a quiz attempt as a learner with *Listen* on every question, then finish it.
3. Go through TP-40 to TP-46 as `ra_teacher` while `ra_s5` has the page open. The change is there after a reload.
4. End the session and cut the network in the middle of an attempt. No answer may be lost.

Figures from version 0.7.3, Moodle 5.3 with PostgreSQL, Chrome 156, on a laptop:

| What | Measured | Limit |
|---|---|---|
| 18 pages in three widths, stops with the launcher on a control | 0 of 338, with version 0.7.2 it was 109 of 250 | 0 |
| The same with course index open, from right to left, and with Annotator, Study Note and the help button | 0 of 145 | 0 |
| Backup and restore of a course with 61 policies | 2.0 s and 1.7 s | 30 s |
| Script for the test data | 90 s | |

## Tracing a problem

- No launcher: control centre > Overview shows the policy that applies. The shield in the toolbar names the level.
- No sound: test the voice in the settings of the device. The voice picker lists only voices of the browser.
- No definitions: control centre > Dictionary packs, then the log of the task "build pack" under *Tasks > Logs*.
- The launcher covers something: note the page, the width of the window and what is fixed at its edge, with a picture.
- A report needs the versions of Moodle, plugin and browser, the theme, the policy of the page and the browser console.
