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

namespace paygw_hikmahtransfer;

use stdClass;

/**
 * Free places in a paid course: a learner joins the open part (a free masterclass) through self enrolment and may
 * later pay for the rest of the same course, without registering again.
 *
 * A course offers this when it has a group with the id number GROUP. The paid activities are restricted to that group.
 * Anyone enrolled by a method other than self enrolment (paid, by hand, cohort) is put in the group at once; a learner
 * outside it holds a free place. Staff can also give someone the full course by adding them to the group.
 *
 * @package    paygw_hikmahtransfer
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class freeplace {
    /** @var string Id number of the group of learners who have the full course. */
    public const GROUP = 'hikmah-fullcourse';

    /**
     * The full-course group of a course, or null when the course has no free places.
     *
     * @param int $courseid
     * @return stdClass|null
     */
    public static function group(int $courseid): ?stdClass {
        global $CFG;
        require_once($CFG->libdir . '/grouplib.php');
        return groups_get_group_by_idnumber($courseid, self::GROUP) ?: null;
    }

    /**
     * Whether the user is in the course on a free place only, so paying would give them something.
     *
     * @param int $courseid
     * @param int $userid
     * @return bool
     */
    public static function has(int $courseid, int $userid): bool {
        $group = self::group($courseid);
        return $group && is_enrolled(\context_course::instance($courseid), $userid, '', true)
            && !groups_is_member($group->id, $userid);
    }

    /**
     * An enrolment was added, changed or removed: keep the full-course group in step.
     *
     * @param \core\event\base $event user_enrolment_created, _updated or _deleted
     */
    public static function enrolment_changed(\core\event\base $event): void {
        if (($event->other['enrol'] ?? '') === 'self') {
            return; // A free place neither gives nor takes the full course (staff may have added the learner by hand).
        }
        self::sync((int) $event->courseid, (int) $event->relateduserid);
    }

    /**
     * Put a user with a full enrolment in the group and drop their free place, so they have one enrolment; take out a
     * user whose full enrolment ended.
     *
     * @param int $courseid
     * @param int $userid
     */
    public static function sync(int $courseid, int $userid): void {
        global $CFG, $DB;
        if (!($group = self::group($courseid))) {
            return;
        }
        require_once($CFG->dirroot . '/group/lib.php');

        $full = $DB->record_exists_sql(
            "SELECT 1
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = :courseid AND ue.userid = :userid AND e.enrol <> 'self'
                AND ue.status = :active AND e.status = :enabled",
            ['courseid' => $courseid, 'userid' => $userid, 'active' => ENROL_USER_ACTIVE, 'enabled' => ENROL_INSTANCE_ENABLED]
        );
        if (!$full) {
            groups_remove_member($group->id, $userid);
            return;
        }
        groups_add_member($group->id, $userid);
        $places = $DB->get_records_sql(
            "SELECT e.*
               FROM {enrol} e
               JOIN {user_enrolments} ue ON ue.enrolid = e.id
              WHERE e.courseid = :courseid AND ue.userid = :userid AND e.enrol = 'self'",
            ['courseid' => $courseid, 'userid' => $userid]
        );
        foreach ($places as $instance) {
            enrol_get_plugin('self')->unenrol_user($instance, $userid);
        }
    }
}
