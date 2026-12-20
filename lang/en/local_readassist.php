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
$string['autosync'] = 'Monthly updates';
$string['autosync_help'] = 'Wiktionary grows every day. When on, packs installed from a URL are downloaded and built again once a month, in the background. Packs built from an uploaded or dropped file are not changed.';
$string['autosync_label'] = 'Rebuild installed packs every month';
$string['cachedef_rules'] = 'Policy rules of categories, courses and activities';
$string['cascade'] = 'Policy cascade';
$string['cascadeheading'] = 'How policies apply';
$string['cascadeintro'] = 'The site policy is the starting point. Course categories, courses and activities can each set their own mode. Once a category, course or activity is set to Exam-Safe or No-Go, everything inside it can only be made stricter, never looser. Feature locks add up: a feature locked higher up stays locked further down. Safe Exam Browser always gets Exam-Safe mode while the exam browser lockdown is on.';
$string['categorypolicy'] = 'ReadAssist policy';
$string['categorypolicyintro'] = 'This policy applies to every course and subcategory in this category, unless they set their own. Choose Exam-Safe or No-Go for exam categories: courses inside can then only be made stricter.';
$string['controlcentre'] = 'ReadAssist control centre';
$string['define'] = 'Define';
$string['dictionaryoff'] = 'The dictionary is not available here.';
$string['effectivemode'] = 'In effect in this category: {$a}';
$string['enabled'] = 'ReadAssist';
$string['enabled_help'] = 'When off, ReadAssist does not load on any page, whatever the category, course and activity policies say. Policies and rules are kept.';
$string['enabled_label'] = 'Load ReadAssist on this site';
$string['eventpolicyupdated'] = 'ReadAssist policy updated';
$string['eventsitepolicyupdated'] = 'ReadAssist site policy updated';
$string['governance'] = 'ReadAssist policy here';
$string['hidetoolbar'] = 'Hide the reading toolbar';
$string['js_badge_examsafe'] = 'Exam-Safe';
$string['js_badge_nogo'] = 'No-Go';
$string['js_badge_seb'] = 'Safe Exam Browser';
$string['js_baseform'] = 'Base form: {$a}';
$string['js_dict_error'] = 'The dictionary could not be reached. Try again.';
$string['js_dict_loading'] = 'Looking up…';
$string['js_dict_notfound'] = 'No dictionary entry for "{$a}".';
$string['js_dict_slow'] = 'Slow';
$string['js_dict_speak'] = 'Listen';
$string['js_effective'] = 'In effect here: {$a}';
$string['js_finished'] = 'Finished reading.';
$string['js_link'] = 'web link';
$string['js_nogohint'] = 'ReadAssist is off here for students.';
$string['js_nosentences'] = 'There is no text to read here.';
$string['js_nospeech'] = 'This browser cannot read aloud.';
$string['js_novoice'] = 'This device has no voice for {$a} that may be used here.';
$string['js_pause'] = 'Pause';
$string['js_play'] = 'Read aloud';
$string['js_policy_ceiling'] = 'A higher level sets {$a}, so here it can only be made stricter.';
$string['js_policy_failed'] = 'The policy was not saved. {$a}';
$string['js_policy_saved'] = 'Policy saved.';
$string['js_position'] = 'Sentence {$a->current} of {$a->total}';
$string['js_ready'] = 'Press play to read from the top of the screen.';
$string['js_site'] = 'Site';
$string['js_speed'] = 'Reading speed {$a}x';
$string['js_synonyms'] = 'Synonyms: {$a}';
$string['js_voice'] = 'Voice: {$a}. Select to try the next voice.';
$string['js_voicedefault'] = 'Device voice';
$string['js_voiceonline'] = '{$a} (online)';
$string['listen'] = 'Listen';
$string['lockbionic'] = 'Bionic reading';
$string['lockdictionary'] = 'Dictionary';
$string['lockexports'] = 'Flashcard and notes exports';
$string['locks'] = 'Turn off study features';
$string['locks_help'] = 'Turns off single study features while Full Study stays on. A feature turned off here stays off in everything inside this context. Exam-Safe and No-Go turn off every study feature anyway.';
$string['locktldr'] = 'Key takeaways (TL;DR)';
$string['manifesturl'] = 'Catalogue URL';
$string['manifesturl_help'] = 'Address of the list of dictionary sources offered below. The list is read once a day. Leave empty to use only the list that comes with the plugin. Only the list is read from this address: the dictionary data always comes from the source each entry names.';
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
$string['nextsentence'] = 'Next sentence';
$string['onlinevoices'] = 'Online voices';
$string['onlinevoices_help'] = 'Some browsers offer voices that run on the servers of the browser maker, such as the Natural voices of Microsoft Edge and the Google voices of Chrome on computers. With these voices, the text being read is sent to that company. When off, ReadAssist uses only voices that run on the device, and tells users when their device has none for a language.';
$string['onlinevoices_label'] = 'Allow browser voices that send the text online';
$string['overrides'] = 'Category, course and activity policies';
$string['overrides_more'] = '{$a} older policies are not listed.';
$string['overrides_none'] = 'No category, course or activity sets its own policy yet. The site policy applies everywhere.';
$string['overridewhere'] = 'Where';
$string['packbuild'] = 'Build pack';
$string['packbuilt'] = 'Built';
$string['packbusy'] = 'A pack for this language is already waiting or being built. Wait until it has finished.';
$string['packdeleteconfirm'] = 'Delete the {$a} dictionary pack? Word definitions in this language stop working until a pack is installed again.';
$string['packdeleted'] = 'Dictionary pack deleted.';
$string['packdownloadfailed'] = 'The download failed: {$a}';
$string['packedition'] = 'Source';
$string['packentries'] = 'Entries';
$string['packimportfile'] = 'File in the import folder';
$string['packimportmissing'] = 'The source file was not found.';
$string['packinstall'] = 'Install';
$string['packinstallreplace'] = 'Install instead';
$string['packinvalidrequest'] = 'This build request is not complete.';
$string['packinvalidurl'] = 'Enter a full http or https address.';
$string['packlangcode'] = 'Language in the data';
$string['packlangcode_help'] = 'Wiktionary language code of the words to keep, such as en, de or zh. Wiktionary files can hold words of many languages. Leave empty to use the code of the pack language.';
$string['packlangcodeinvalid'] = 'Enter a language code such as en, de or zh.';
$string['packlanguage'] = 'Pack language';
$string['packlanguage_help'] = 'The language the pack is used for. Readers get definitions from the pack that matches the language of the page they read.';
$string['packnorebuild'] = 'This pack was built from a file, so it cannot be rebuilt by itself. Build it again from the file.';
$string['packnospace'] = 'Not enough free disk space in the data folder: about {$a->needed} is needed and {$a->free} is free.';
$string['packqueued'] = 'The pack will be built in the background by the next cron run. Large sources take from minutes to a few hours.';
$string['packready'] = 'Ready';
$string['packrebuild'] = 'Rebuild';
$string['packscatalog'] = 'Add a language';
$string['packscatalogempty'] = 'The catalogue lists no sources.';
$string['packscatalogintro'] = 'Moodle downloads the open Wiktionary data published by kaikki.org and builds the pack on this server. No account, key or other service is needed. The size is that of the unpacked source data; the finished pack is much smaller.';
$string['packsettings'] = 'Catalogue and monthly updates';
$string['packsfolder'] = 'Installed packs are stored in {$a}, one file per language, such as en.sqlite.';
$string['packsinstalled'] = 'Installed packs';
$string['packsintro'] = 'Dictionary packs give word definitions, pronunciation, syllables and synonyms without sending anything outside your server. Read aloud and the other study tools work without them.';
$string['packsnone'] = 'No dictionary pack is installed.';
$string['packsnosqlite'] = 'The PHP sqlite3 extension is not enabled on this server, so installed packs cannot be read.';
$string['packsource'] = 'Source';
$string['packsource_import'] = 'File in the import folder';
$string['packsource_upload'] = 'Upload a file';
$string['packsource_url'] = 'Download from a URL';
$string['packsourceempty'] = 'The source holds no words with the language code {$a}. Check the language in the data.';
$string['packsourceinvalid'] = 'The source is not a Wiktionary JSON Lines file from kaikki.org or wiktextract.';
$string['packsourcename'] = 'Built from';
$string['packsourcesize'] = 'Source data';
$string['packsourceunreadable'] = 'The source file cannot be read.';
$string['packsownsource'] = 'Build from your own source';
$string['packsownsourceintro'] = 'Use any JSON Lines file made by wiktextract, gzip compressed or not, such as another kaikki.org download. On servers without internet access, copy the file into {$a} and choose it here: files there can be larger than the upload limit.';
$string['packstate_building'] = 'Building: {$a->progress} entries so far';
$string['packstate_downloading'] = 'Downloading {$a->message}';
$string['packstate_failed'] = 'Failed';
$string['packstate_queued'] = 'Waiting for cron';
$string['packstate_stalled'] = 'Stopped without finishing';
$string['packunknownsource'] = 'This source is not in the catalogue.';
$string['packupload'] = 'Source file';
$string['packupload_help'] = 'A .jsonl.gz or .jsonl file. Large files may be over the upload limit of this site: copy them into the import folder instead.';
$string['packuploadtype'] = 'Choose a .jsonl.gz or .jsonl file.';
$string['packurl'] = 'Source URL';
$string['packurl_help'] = 'Address of a JSON Lines file made by wiktextract, such as a download from kaikki.org. The file is downloaded when the build starts. The site HTTP security settings apply.';
$string['packwritefailed'] = 'The pack file could not be written to the data folder.';
$string['pluginname'] = 'ReadAssist';
$string['policymode'] = 'ReadAssist mode';
$string['policymode_help'] = 'Full Study: every reading and study tool. Exam-Safe: read aloud and the line spotlight only, for students who need them in exams. No-Go: ReadAssist does not load. Inherit: use the policy of the course category or course. Once a parent is Exam-Safe or No-Go, this setting can only make it stricter.';
$string['policysaved'] = 'Policy saved.';
$string['previoussentence'] = 'Previous sentence';
$string['privacy:metadata:preference:lang'] = 'The language the user chose for reading aloud and the dictionary.';
$string['pronadd'] = 'Add rule';
$string['prondeleteconfirm'] = 'Delete the pronunciation rule for "{$a}"?';
$string['prondeleted'] = 'Pronunciation rule deleted.';
$string['pronedit'] = 'Edit rule';
$string['pronintro'] = 'Pronunciation rules change how read aloud says a word everywhere on the site, for example to spell out an acronym or read a course code. Courses can add their own rules.';
$string['pronintrocourse'] = 'Pronunciation rules change how read aloud says a word in this course, for example to read a course code, a name or a technical term the right way. The page text does not change.';
$string['pronisregex'] = 'Pattern';
$string['pronisregex_help'] = 'Treat the term as a regular expression, for example [A-Z]{3}[0-9]{3} for course codes. Atomic groups, possessive quantifiers and recursion are not allowed because browsers cannot run them.';
$string['pronisregex_label'] = 'The term is a regular expression';
$string['pronlang'] = 'Language';
$string['pronnone'] = 'No site pronunciation rules yet.';
$string['pronnonecourse'] = 'This course has no pronunciation rules yet.';
$string['pronpattern'] = 'Pattern';
$string['pronregexinvalid'] = 'This pattern is not valid, or uses syntax that browsers cannot run.';
$string['pronreplacement'] = 'Read as';
$string['pronreplacement_help'] = 'What read aloud says instead, written the way it sounds. The page text does not change.';
$string['pronsaved'] = 'Pronunciation rule saved.';
$string['pronsiterules'] = '{$a} site-wide rules also apply. Rules added here are applied after them.';
$string['pronterm'] = 'Term';
$string['pronterm_help'] = 'The word or phrase to replace when reading aloud. Whole words only, ignoring case.';
$string['pronunciationcourse'] = 'ReadAssist pronunciation';
$string['readassist:configurecourse'] = 'Set the ReadAssist policy of courses and activities';
$string['readassist:managesite'] = 'Manage ReadAssist for the site and course categories';
$string['readassist:use'] = 'Use ReadAssist';
$string['recenter'] = 'Back to the spoken text';
$string['savepolicy'] = 'Save policy';
$string['saverule'] = 'Save rule here';
$string['seblockdown'] = 'Exam browser lockdown';
$string['seblockdown_help'] = 'When on, pages opened in Safe Exam Browser always get Exam-Safe mode, and keyboard shortcuts and downloads are off. Turn off only if your exam setup handles this elsewhere.';
$string['seblockdown_label'] = 'Use Exam-Safe mode in Safe Exam Browser';
$string['selectiontools'] = 'Selected text';
$string['sitedefault'] = 'Site policy';
$string['sitepolicyintro'] = 'The site policy applies wherever a category, course or activity does not set its own.';
$string['spotlight'] = 'Line spotlight';
$string['status'] = 'Status';
$string['status_off'] = 'Off';
$string['status_on'] = 'On';
$string['studentpreview'] = 'Student preview';
$string['studentpreviewexit'] = 'Exit preview';
$string['studentpreviewon'] = 'Student preview: this is what students see.';
$string['tab_overview'] = 'Overview';
$string['tab_packs'] = 'Dictionary packs';
$string['tab_policy'] = 'Site policy';
$string['tab_pronunciation'] = 'Pronunciation';
$string['tab_usage'] = 'Usage';
$string['task_buildpack'] = 'Build a ReadAssist dictionary pack';
$string['task_purgeusage'] = 'Delete old ReadAssist usage counters';
$string['task_syncdictionaries'] = 'Rebuild ReadAssist dictionary packs';
$string['toolbar'] = 'Reading toolbar';
$string['usage_dictionary'] = 'Dictionary lookups';
$string['usage_study'] = 'Study tool uses';
$string['usage_tts'] = 'Read aloud plays';
$string['usagecourses'] = 'Busiest courses';
$string['usageintro'] = 'Totals of the last {$a} days. ReadAssist counts uses per course and day only: no names, user ids, pages or looked up words are stored. Counters are deleted after 400 days.';
$string['usagenone'] = 'Nothing used in this period yet.';
$string['usagesite'] = 'Pages outside courses';
