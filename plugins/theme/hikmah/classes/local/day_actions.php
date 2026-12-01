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

namespace theme_hikmah\local;

use moodle_exception;
use stdClass;

/**
 * Day (course section) actions offered on the course detail page: show or hide a day, add a day.
 * Every change goes through core's course format actions, which log the standard events.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class day_actions {
    /**
     * Whether the current user may show and hide days.
     *
     * @param \context_course $context
     * @return bool
     */
    public static function can_toggle(\context_course $context): bool {
        return isloggedin() && !isguestuser()
            && has_all_capabilities(['moodle/course:update', 'moodle/course:sectionvisibility'], $context);
    }

    /**
     * Whether the current user may add days.
     *
     * @param \context_course $context
     * @return bool
     */
    public static function can_add(\context_course $context): bool {
        return isloggedin() && !isguestuser() && has_capability('moodle/course:update', $context);
    }

    /**
     * Show or hide one day (and, as core does, its activities).
     *
     * @param stdClass $course
     * @param int $sectionid course_sections id
     * @param bool $visible
     */
    public static function set_visible(stdClass $course, int $sectionid, bool $visible): void {
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:update', $context);
        require_capability('moodle/course:sectionvisibility', $context);

        $section = get_fast_modinfo($course)->get_section_info_by_id($sectionid, MUST_EXIST);
        if ((int) $section->section === 0 || !empty($section->component)) {
            throw new moodle_exception('invalidsection', 'error');
        }
        \core_courseformat\formatactions::section($course)->set_visibility($section, $visible);
    }

    /**
     * Add a day at the end of the course, named "Day N" after the days already there.
     *
     * @param stdClass $course
     * @return stdClass the new course_sections record (with its name)
     */
    public static function add_day(stdClass $course): stdClass {
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:update', $context);

        $format = course_get_format($course);
        if (!$format->uses_sections()) {
            throw new moodle_exception('invalidsection', 'error');
        }
        $days = 0;
        foreach (get_fast_modinfo($course)->get_section_info_all() as $section) {
            if ((int) $section->section !== 0 && empty($section->component)) {
                $days++;
            }
        }
        if ($days >= $format->get_max_sections()) {
            throw new moodle_exception('syllabus_maxdays', 'theme_hikmah');
        }

        $actions = \core_courseformat\formatactions::section($course);
        $record = $actions->create();
        $record->name = get_string('syllabus_dayname', 'theme_hikmah', $days + 1);
        $actions->update(get_fast_modinfo($course)->get_section_info_by_id($record->id, MUST_EXIST), ['name' => $record->name]);
        return $record;
    }
}
