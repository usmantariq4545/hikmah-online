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

use core_course\route\controller\course_navigation;

/**
 * Previous and Next between the sections of a course.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class section_nav {
    /**
     * Template data for theme_hikmah/section_nav.
     *
     * @param \stdClass $course
     * @param int $sectionid the section being viewed
     * @return array empty when there is nowhere to go
     */
    public static function export(\stdClass $course, int $sectionid): array {
        $modinfo = get_fast_modinfo($course);
        $section = $modinfo->get_section_info_by_id($sectionid);
        // Parts inside a section are left through the class list.
        if (!$section || $section->is_delegated()) {
            return [];
        }
        $format = course_get_format($course);
        $nav = [];
        foreach (['previous', 'next'] as $direction) {
            // Moodle's own rule: skips sections the user may not know about.
            if ($to = (new course_navigation())->get_adjacent_section($modinfo, $section, $direction)) {
                $nav[$direction] = [
                    'name' => $format->get_section_name($to),
                    'url' => (new \moodle_url('/course/section.php', ['id' => $to->id]))->out(false),
                ];
            }
        }
        return $nav;
    }
}
