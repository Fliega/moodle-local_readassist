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
 * Behat data generator of ReadAssist.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_readassist_generator extends behat_generator_base {
    /**
     * Lists the entities that scenarios can create.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'policies' => [
                'singular' => 'policy',
                'datagenerator' => 'policy',
                'required' => ['mode'],
                'switchids' => ['category' => 'categoryid', 'course' => 'courseid', 'activity' => 'cmid'],
            ],
        ];
    }

    /**
     * Turns the mode name of a scenario into its value.
     *
     * @param array $data Row of the scenario table.
     * @return array
     */
    protected function preprocess_policy(array $data): array {
        $modes = [
            'inherit' => \local_readassist\policy\resolver::MODE_INHERIT,
            'nogo' => \local_readassist\policy\resolver::MODE_BLOCKED,
            'examsafe' => \local_readassist\policy\resolver::MODE_EXAM_SAFE,
            'full' => \local_readassist\policy\resolver::MODE_FULL,
        ];
        $mode = strtolower(str_replace(['-', ' '], '', (string)$data['mode']));
        if (!array_key_exists($mode, $modes)) {
            throw new Exception('Unknown ReadAssist mode "' . $data['mode'] . '": use Full, Exam-Safe, No-Go or Inherit.');
        }
        $data['mode'] = $modes[$mode];
        return $data;
    }
}
