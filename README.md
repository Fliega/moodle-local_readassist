<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="ReadAssist reads a page about mitochondria aloud. The sentence is marked, the word energy is highlighted. The voice belongs to the device, and no speech service is asked."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-local_readassist/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/features.md"><img src="docs/images/button-reference.svg" width="150" alt="Every function"></a>
<a href="docs/dictionary-packs.md"><img src="docs/images/button-dictionary.svg" width="162" alt="Add a dictionary"></a>
</p>

Press `Alt+R` on a Moodle page and ReadAssist reads it to you, sentence by sentence. It uses the voices that are already on the
computer or phone, so it needs no licence key and no account.

### May students use it in an exam?

That is up to you, for each quiz, course or category:

| | Full Study | Exam-Safe | No-Go |
|---|:---:|:---:|:---:|
| Reading aloud, line spotlight | yes | yes | no |
| Fonts, spacing, colour tints | yes | yes | no |
| Dictionary, key points, flashcards | yes | no | no |

Inside an Exam-Safe or No-Go course, a quiz can only be stricter. The server refuses dictionary lookups there too, and
pages in Safe Exam Browser are Exam-Safe by default.

<table>
<tr>
<td width="50%" valign="top">
<img src="docs/screenshots/policy.png" alt="Policy of a quiz with the modes Inherit, Full Study, Exam-Safe and No-Go">
<br>A teacher sets the mode on the quiz itself, and can look at it as a student.
</td>
<td width="50%" valign="top">
<img src="docs/screenshots/dictionary.png" alt="Dictionary card of a word with definition and pronunciation">
<br>A double-click explains a word, once an administrator has installed a dictionary.
</td>
</tr>
</table>

<details>
<summary><b>When text does leave the device</b>: only if the site allows online voices</summary>

<br>

Some browsers offer voices that send the text to their maker, for example the Natural voices of Microsoft Edge. They are off
until an administrator allows them. Dictionary words are looked up on your own Moodle server. Flashcards and notes stay in the
browser; the tables of the plugin hold no user ids.

</details>

<details>
<summary><b>Where it falls short</b>: some actions need a text selection, and the Android app cannot speak</summary>

<br>

- How good it sounds depends on the voices of the device.
- *Listen*, *Define* and *Add card* start from a selection. With the keyboard alone, this needs caret browsing.
- The toolbar in the corner can cover a focused element of the page.
- The Moodle App for Android opens the page in the browser of the device to read it.
- Flashcards do not move from one device to another.

The control centre has an accessibility report (VPAT 2.5) with a remark for every criterion.

</details>

**Install:** upload the ZIP under *Site administration > Plugins > Install plugins*, Moodle 4.5 to 5.3. Reading works at once. A
dictionary needs cron and the PHP extensions `sqlite3` and `zlib`.

## Quality

<details>
<summary>103 unit tests, and 483 positions on 18 pages where the button covers nothing. Not tried on Safari or with screen readers.</summary>

<br>

| What | How much (version 1.0.2; the rows marked * were measured with 1.0.0) |
|---|---|
| Unit tests | 103 tests with 996 checks, Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 25 scenarios with 333 steps in Chrome, Moodle 4.5 and 5.3; in Firefox with version 1.0.1 |
| JavaScript tests | 44 tests, also with a server that refuses, hangs or has ended the login |
| Button beside other controls * | 483 scroll positions on 18 pages in three widths, also from right to left: no control covered |
| Together with other plugins * | the browser tests of the Timeline question type and of CertLedger pass with ReadAssist installed |
| Data * | 200 pronunciation rules, 61 policies in one course, a dictionary of 20,002 words, backup and two restores |
| Outages * | ended session and cut connection during a quiz attempt |

The trials were made with 0.7.3, which has the same code. Not tested: Safari, screen readers, the voices of phones, and the full
English dictionary. The [test plan](docs/TEST_PLAN.md) lets you repeat it on your own site.

</details>

---

<p align="center"><a href="docs/reference.md">Reference</a> | <a href="CHANGELOG.md">Changes</a> | <a href="SUPPORT.md">Help</a> | <a href="SECURITY.md">Security</a> | <a href="LICENSE">GPL v3 or later</a>, by <a href="http://fliega.com">Fliega</a>, no warranty</p>
