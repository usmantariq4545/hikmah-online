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

namespace local_hikmahsetup;

use core_course\hook\after_form_submission;
use core_course\hook\before_course_viewed;

/**
 * Sends the creator of a new course to its setup checklist on their first visit to the course.
 *
 * A one-shot user preference holds the new course id. It is set only when the course was made on the course form
 * (the submitted data carries the form's save button), so courses made by CLI scripts, web services, restores and
 * test generators never set it, and it belongs to the person who submitted the form.
 *
 * @package    local_hikmahsetup
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class landing {
    /** User preference: id of the course this user just created on the course form. */
    public const PREFERENCE = 'local_hikmahsetup_landing';

    /**
     * After a new course is saved from the course form, remember it for the person who saved it.
     *
     * @param after_form_submission $hook
     */
    public static function after_form_submission(after_form_submission $hook): void {
        $data = $hook->get_data();
        if (!$hook->isnewcourse || empty($data->id) || !isloggedin() || isguestuser()) {
            return;
        }
        if (!isset($data->saveanddisplay) && !isset($data->saveandreturn)) {
            return; // Not the course form: create_course() called by a script, a web service or a generator.
        }
        set_user_preference(self::PREFERENCE, (int) $data->id);
    }

    /**
     * Use up the pending landing for a course: true (once) when the current user should go to its checklist.
     *
     * @param int $courseid
     * @return bool
     */
    public static function take(int $courseid): bool {
        $pending = (int) get_user_preferences(self::PREFERENCE, 0);
        if (!$pending || $pending !== $courseid) {
            return false;
        }
        unset_user_preference(self::PREFERENCE);
        return has_capability('moodle/course:update', \context_course::instance($courseid));
    }

    /**
     * The creator's first visit to the new course goes to the checklist.
     *
     * @param before_course_viewed $hook
     */
    public static function before_course_viewed(before_course_viewed $hook): void {
        if (isloggedin() && !isguestuser() && self::take((int) $hook->course->id)) {
            redirect(checklist::url((int) $hook->course->id));
        }
    }
}
