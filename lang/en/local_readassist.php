<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * English strings for ReadAssist.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['alllanguages'] = 'All languages';
$string['cascadeheading'] = 'How policies apply';
$string['cascadeintro'] = 'The site policy is the starting point. Course categories, courses and activities can each set their own mode. Once a category, course or activity is set to Exam-Safe or No-Go, everything inside it can only be made stricter, never looser. Feature locks add up: a feature locked higher up stays locked further down. Safe Exam Browser always gets Exam-Safe mode while the exam browser lockdown is on.';
$string['categorypolicy'] = 'ReadAssist policy';
$string['categorypolicyintro'] = 'This policy applies to every course and subcategory in this category, unless they set their own. Choose Exam-Safe or No-Go for exam categories: courses inside can then only be made stricter.';
$string['controlcentre'] = 'ReadAssist control centre';
$string['effectivemode'] = 'In effect in this category: {$a}';
$string['enabled'] = 'ReadAssist';
$string['enabled_help'] = 'When off, ReadAssist does not load on any page, whatever the category, course and activity policies say. Policies and rules are kept.';
$string['enabled_label'] = 'Load ReadAssist on this site';
$string['lockbionic'] = 'Bionic reading';
$string['lockdictionary'] = 'Dictionary';
$string['lockexports'] = 'Flashcard and notes exports';
$string['locks'] = 'Turn off study features';
$string['locks_help'] = 'Turns off single study features while Full Study stays on. A feature turned off here stays off in everything inside this context. Exam-Safe and No-Go turn off every study feature anyway.';
$string['locktldr'] = 'Key takeaways (TL;DR)';
$string['mode_blocked'] = 'No-Go (ReadAssist off)';
$string['mode_blocked_desc'] = 'No-Go: ReadAssist does not load at all.';
$string['mode_examsafe'] = 'Exam-Safe (read aloud only)';
$string['mode_examsafe_desc'] = 'Exam-Safe: read aloud and the line spotlight stay on as an accessibility aid. The dictionary, key takeaways, bionic reading and exports are off, in the page and on the server.';
$string['mode_full'] = 'Full Study';
$string['mode_full_desc'] = 'Full Study: read aloud, line spotlight, dictionary, key takeaways, bionic reading, speed reading and exports.';
$string['mode_inherit'] = 'Inherit';
$string['next_enable'] = 'ReadAssist is off for the whole site. Turn it on in the Site policy tab.';
$string['next_packs'] = 'Read aloud and the study tools work now. Add a dictionary pack to turn on word definitions.';
$string['next_ready'] = 'Everything is ready. Set Exam-Safe or No-Go on exam categories, courses or quizzes.';
$string['next_sqlite'] = 'Read aloud and the study tools work now. Word definitions need the PHP sqlite3 extension: ask your server administrator to enable it.';
$string['nextaction'] = 'Next step:';
$string['overrides'] = 'Category, course and activity policies';
$string['overrides_more'] = '{$a} older policies are not listed.';
$string['overrides_none'] = 'No category, course or activity sets its own policy yet. The site policy applies everywhere.';
$string['overridewhere'] = 'Where';
$string['packcode'] = 'Code';
$string['packsfolder'] = 'Dictionary packs are read from {$a}. Each pack is one file named after its language, such as en.sqlite.';
$string['packsintro'] = 'Dictionary packs give word definitions, pronunciation and syllables without sending anything outside your server. Read aloud and the other study tools work without them.';
$string['packsnone'] = 'No dictionary pack is installed.';
$string['packsnosqlite'] = 'The PHP sqlite3 extension is not enabled on this server, so installed packs cannot be read.';
$string['pluginname'] = 'ReadAssist';
$string['policymode'] = 'ReadAssist mode';
$string['policymode_help'] = 'Full Study: every reading and study tool. Exam-Safe: read aloud and the line spotlight only, for students who need them in exams. No-Go: ReadAssist does not load. Inherit: use the policy of the course category or course. Once a parent is Exam-Safe or No-Go, this setting can only make it stricter.';
$string['policysaved'] = 'Policy saved.';
$string['privacy:metadata:preference:lang'] = 'The language the user chose for reading aloud and the dictionary.';
$string['pronadd'] = 'Add rule';
$string['prondeleteconfirm'] = 'Delete the pronunciation rule for "{$a}"?';
$string['prondeleted'] = 'Pronunciation rule deleted.';
$string['pronedit'] = 'Edit rule';
$string['pronintro'] = 'Pronunciation rules change how read aloud says a word everywhere on the site, for example to spell out an acronym or read a course code. Courses can add their own rules.';
$string['pronisregex'] = 'Pattern';
$string['pronisregex_help'] = 'Treat the term as a regular expression, for example [A-Z]{3}[0-9]{3} for course codes. Atomic groups, possessive quantifiers and recursion are not allowed because browsers cannot run them.';
$string['pronisregex_label'] = 'The term is a regular expression';
$string['pronlang'] = 'Language';
$string['pronnone'] = 'No site pronunciation rules yet.';
$string['pronpattern'] = 'Pattern';
$string['pronregexinvalid'] = 'This pattern is not valid, or uses syntax that browsers cannot run.';
$string['pronreplacement'] = 'Read as';
$string['pronreplacement_help'] = 'What read aloud says instead, written the way it sounds. The page text does not change.';
$string['pronsaved'] = 'Pronunciation rule saved.';
$string['pronterm'] = 'Term';
$string['pronterm_help'] = 'The word or phrase to replace when reading aloud. Whole words only, ignoring case.';
$string['readassist:configurecourse'] = 'Set the ReadAssist policy of courses and activities';
$string['readassist:managesite'] = 'Manage ReadAssist for the site and course categories';
$string['readassist:use'] = 'Use ReadAssist';
$string['savepolicy'] = 'Save policy';
$string['seblockdown'] = 'Exam browser lockdown';
$string['seblockdown_help'] = 'When on, pages opened in Safe Exam Browser always get Exam-Safe mode, and keyboard shortcuts and downloads are off. Turn off only if your exam setup handles this elsewhere.';
$string['seblockdown_label'] = 'Use Exam-Safe mode in Safe Exam Browser';
$string['sitedefault'] = 'Site policy';
$string['sitepolicyintro'] = 'The site policy applies wherever a category, course or activity does not set its own.';
$string['status'] = 'Status';
$string['status_off'] = 'Off';
$string['status_on'] = 'On';
$string['tab_overview'] = 'Overview';
$string['tab_packs'] = 'Dictionary packs';
$string['tab_policy'] = 'Site policy';
$string['tab_pronunciation'] = 'Pronunciation';
