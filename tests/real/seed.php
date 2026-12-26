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
 * Creates the course, people and data for the trial that docs/TEST_PLAN.md describes. For test sites only.
 *
 * php local/readassist/tests/real/seed.php --password='...' [--students=60] [--words=20000]
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_readassist\local\pack_builder;
use local_readassist\local\pronunciation;
use local_readassist\local\sqlite_dict;
use local_readassist\local\usage_stats;
use local_readassist\policy\resolver;

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

[$options] = cli_get_params(['password' => '', 'students' => 60, 'words' => 20000]);
if (empty($CFG->debugdeveloper)) {
    cli_error('This script creates people and courses. It only runs on a test site with developer debugging.');
}
if ($options['password'] === '') {
    cli_error('Choose a password for the people of the trial: --password=...');
}
if ($DB->record_exists('course', ['shortname' => 'RA-CELL'])) {
    cli_error('The course RA-CELL exists already. Delete it first.');
}

\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$category = $generator->create_category(['name' => 'Reading & listening']);
$course = $generator->create_course([
    'shortname' => 'RA-CELL', 'fullname' => 'Cells A & B', 'category' => $category->id, 'numsections' => 6,
    'groupmode' => SEPARATEGROUPS,
]);
$exam = $generator->create_course(['shortname' => 'RA-EXAM', 'fullname' => 'Reading in exams', 'category' => $category->id]);

// People: names with characters that have to be escaped, a teacher, a tutor and learners in four groups.
$people = ['ra_teacher' => ['Tara', 'Teacher', 'editingteacher'], 'ra_tutor' => ['Tom', 'Tutor', 'teacher']];
for ($i = 1; $i <= (int)$options['students']; $i++) {
    $people['ra_s' . $i] = [['Zoë', 'Łukasz', 'محمد', '王', 'Jürgen'][$i % 5], 'Learner ' . $i, 'student'];
}
$people['ra_s1'][0] = '<b>Ann</b>';
$groups = [];
for ($i = 0; $i < 4; $i++) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => 'Lab ' . ($i + 1)])->id;
}
$count = 0;
foreach ($people as $username => [$firstname, $lastname, $role]) {
    $user = $generator->create_user(['username' => $username, 'email' => $username . '@example.com']);
    $DB->update_record('user', (object)[
        'id' => $user->id, 'firstname' => $firstname, 'lastname' => $lastname,
        'password' => hash_internal_user_password($options['password']),
    ]);
    $generator->enrol_user($user->id, $course->id, $role);
    $generator->enrol_user($user->id, $exam->id, $role);
    $generator->create_group_member(['groupid' => $groups[$count++ % 4], 'userid' => $user->id]);
}

// Texts: a long page with many links, one from right to left, tables and a book.
$sentence = 'The membrane separates the inside of a cell from its surroundings, and the difference is significant (p&lt;0.05). ';
$long = '';
for ($i = 1; $i <= 80; $i++) {
    $long .= "<h3>Part $i</h3><p>" . str_repeat($sentence, 8) . '<a href="#part' . $i . '">More about part ' . $i . '</a></p>';
}
$links = '';
for ($i = 1; $i <= 120; $i++) {
    $links .= '<li><a href="#">Source ' . $i . ': diffusion and osmosis in plant cells</a></li>';
}
$arabic = '<p dir="rtl" lang="ar">' . str_repeat('الخلية هي الوحدة الأساسية للحياة. ', 60) . '</p>';
$section = 1;
foreach (['Long text' => $long, 'List of sources' => "<ul>$links</ul>", 'Arabic text' => $arabic] as $name => $content) {
    $generator->create_module('page', ['course' => $course->id, 'section' => $section++, 'name' => $name, 'content' => $content]);
}
$book = $generator->create_module('book', ['course' => $course->id, 'section' => 4, 'name' => 'Handbook A & B']);
$bookgenerator = $generator->get_plugin_generator('mod_book');
for ($i = 1; $i <= 30; $i++) {
    $bookgenerator->create_chapter([
        'bookid' => $book->id, 'pagenum' => $i, 'title' => "Chapter $i: p<0.05 & more", 'content' => "<p>$sentence</p>",
        'hidden' => $i === 3 ? 1 : 0,
    ]);
}

// Two quizzes with ten questions on one page: one with every tool, one Exam-Safe.
$questions = $generator->get_plugin_generator('core_question');
foreach ([[$course, 'Practice quiz'], [$exam, 'Exam']] as [$where, $name]) {
    $quiz = $generator->create_module('quiz', [
        'course' => $where->id, 'section' => 1, 'name' => $name, 'questionsperpage' => 0, 'grade' => 10, 'sumgrades' => 10,
    ]);
    $bank = $questions->create_question_category(['contextid' => context_module::instance($quiz->cmid)->id]);
    for ($i = 1; $i <= 10; $i++) {
        $type = ['truefalse', 'multichoice', 'essay', 'shortanswer'][$i % 4];
        $question = $questions->create_question($type, null, ['category' => $bank->id, 'name' => "Question $i"]);
        quiz_add_quiz_question($question->id, $quiz);
    }
    \mod_quiz\quiz_settings::create((int)$quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
}
resolver::save_rule(context_course::instance($exam->id), resolver::MODE_EXAM_SAFE);

// Rules, more overrides than the overview shows, and usage of 400 days.
$systemid = (int)context_system::instance()->id;
$courseid = (int)context_course::instance($course->id)->id;
pronunciation::save_rule($systemid, (object)['term' => 'p<0.05', 'replacement' => 'p below five percent', 'lang' => '*']);
for ($i = 1; $i <= 200; $i++) {
    pronunciation::save_rule($courseid, (object)['term' => "BIO$i", 'replacement' => "Biology $i", 'lang' => '*']);
}
for ($i = 1; $i <= 60; $i++) {
    $page = $generator->create_module('page', ['course' => $exam->id, 'section' => 1, 'name' => "Notes $i"]);
    resolver::save_rule(context_module::instance($page->cmid), $i % 2 ? resolver::MODE_BLOCKED : resolver::MODE_EXAM_SAFE);
}
for ($i = 0; $i < 420; $i++) {
    foreach ([$course->id, $exam->id, SITEID] as $id) {
        usage_stats::record((int)$id, 'tts', 1 + $i % 90, time() - $i * DAYSECS);
    }
}

// A dictionary pack for English, of the size of a small language.
if (sqlite_dict::is_supported()) {
    $source = make_request_directory() . '/source.jsonl';
    $handle = fopen($source, 'w');
    $entry = fn(string $word, string $gloss): string => json_encode([
        'word' => $word, 'lang_code' => 'en', 'pos' => 'noun', 'senses' => [['glosses' => [$gloss]]],
        'forms' => [['form' => $word . 's']],
    ]) . "\n";
    fwrite($handle, $entry('membrane', 'A thin layer around a cell.') . $entry('significant', 'Not by chance, as in p<0.05.'));
    for ($i = 1; $i <= (int)$options['words']; $i++) {
        fwrite($handle, $entry('word' . strtr((string)$i, '0123456789', 'abcdefghij'), "Example entry $i"));
    }
    fclose($handle);
    make_writable_directory(resolver::get_dictionary_dir());
    (new pack_builder('en'))->build($source, sqlite_dict::pack_path('en'), ['lang' => 'en', 'sourcename' => 'Trial']);
}
cli_writeln("Courses RA-CELL ({$course->id}) and RA-EXAM ({$exam->id}) are ready.");
