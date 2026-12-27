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

namespace bbbext_hikmah\external;

use bbbext_hikmah\local\watch;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Stores what the current user has played of a recording.
 *
 * @package    bbbext_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_watch extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Live class (course module id)'),
            'recordingid' => new external_value(PARAM_INT, 'Recording id'),
            'segments' => new external_multiple_structure(new external_single_structure([
                'from' => new external_value(PARAM_FLOAT, 'Second where playing started'),
                'to' => new external_value(PARAM_FLOAT, 'Second where playing stopped'),
            ]), 'Everything played since the page opened'),
            'position' => new external_value(PARAM_INT, 'Second to carry on from next time'),
        ]);
    }

    /**
     * Store it. The recording must have been opened by this user on the classroom page first (watch::open).
     *
     * @param int $cmid
     * @param int $recordingid
     * @param array $segments
     * @param int $position
     * @return array
     */
    public static function execute(int $cmid, int $recordingid, array $segments, int $position): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'recordingid', 'segments', 'position'));
        [, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'bigbluebuttonbn');
        self::validate_context($cm->context); // Also refuses a class this user may not open.
        require_capability('mod/bigbluebuttonbn:view', $cm->context);
        return watch::save(
            (int) $cm->instance,
            (int) $USER->id,
            $params['recordingid'],
            array_map(static fn(array $s): array => [$s['from'], $s['to']], $params['segments']),
            $params['position']
        );
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'percent' => new external_value(PARAM_INT, 'Percent of the class watched'),
            'watched' => new external_value(PARAM_BOOL, 'Whether that is enough for the class to count'),
        ]);
    }
}
