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

use moodle_url;
use stdClass;

/**
 * The setup checklist of a course: each item is worked out live from the course, with a link to the Moodle
 * page that does it.
 *
 * @package    local_hikmahsetup
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class checklist {
    /** Course custom fields the catalog needs (set in config/settings/060-courses.php). */
    public const CATALOG_FIELDS = ['shortdesc', 'mode', 'language'];

    /**
     * The checklist page of a course.
     *
     * @param int $courseid
     * @return moodle_url
     */
    public static function url(int $courseid): moodle_url {
        return new moodle_url('/local/hikmahsetup/index.php', ['id' => $courseid]);
    }

    /**
     * Non-empty Hikmah custom field values of a course.
     *
     * @param int $courseid
     * @return array shortname => value
     */
    public static function fields(int $courseid): array {
        $values = [];
        $handler = \core_course\customfield\course_handler::create();
        foreach ($handler->get_instance_data($courseid, true) as $data) {
            $value = $data->export_value();
            if (is_string($value)) {
                $value = trim(strip_tags($value));
            }
            if ($value !== null && $value !== '') {
                $values[$data->get_field()->get('shortname')] = $value;
            }
        }
        return $values;
    }

    /**
     * Someone has a teacher role (editing or not) in the course.
     *
     * @param stdClass $course
     * @return bool
     */
    public static function has_teacher(stdClass $course): bool {
        global $DB;
        $sql = "SELECT 1
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid
                 WHERE ra.contextid = :contextid AND r.shortname IN ('editingteacher', 'teacher')";
        return $DB->record_exists_sql($sql, ['contextid' => \context_course::instance($course->id)->id]);
    }

    /**
     * The course is free: its "price" field is empty or zero.
     *
     * @param stdClass $course
     * @return bool
     */
    public static function is_free(stdClass $course): bool {
        $price = self::fields($course->id)['price'] ?? '';
        return (float) preg_replace('/[^0-9.]/', '', (string) $price) <= 0;
    }

    /**
     * Learners can get in: an enabled fee enrolment with a cost and a payment account, or, for a free course,
     * an enabled self or approval (enrol_apply) enrolment.
     *
     * @param stdClass $course
     * @return bool
     */
    public static function has_enrolment(stdClass $course): bool {
        global $DB;
        $instances = $DB->get_records('enrol', ['courseid' => $course->id, 'status' => ENROL_INSTANCE_ENABLED]);
        foreach ($instances as $instance) {
            if ($instance->enrol !== 'fee' || (float) $instance->cost <= 0 || empty($instance->customint1)) {
                continue;
            }
            $account = ['id' => $instance->customint1, 'enabled' => 1, 'archived' => 0];
            if ($DB->record_exists('payment_accounts', $account)) {
                return true;
            }
        }
        if (!self::is_free($course)) {
            return false;
        }
        foreach ($instances as $instance) {
            if (in_array($instance->enrol, ['self', 'apply'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * At least one visible BigBlueButton activity with opening and closing times.
     *
     * @param stdClass $course
     * @return bool
     */
    public static function has_live_classes(stdClass $course): bool {
        global $DB;
        $ids = [];
        foreach (get_fast_modinfo($course)->get_instances_of('bigbluebuttonbn') as $cm) {
            if ($cm->visible) {
                $ids[] = $cm->instance;
            }
        }
        if (!$ids) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($ids);
        return $DB->record_exists_select('bigbluebuttonbn', "id $insql AND openingtime > 0 AND closingtime > 0", $params);
    }

    /**
     * Short description, mode and language are filled.
     *
     * @param stdClass $course
     * @return bool
     */
    public static function has_catalog_details(stdClass $course): bool {
        $fields = self::fields($course->id);
        foreach (self::CATALOG_FIELDS as $shortname) {
            if (!isset($fields[$shortname])) {
                return false;
            }
        }
        return true;
    }

    /**
     * The course has a course certificate activity.
     *
     * @param stdClass $course
     * @return bool
     */
    public static function has_certificate(stdClass $course): bool {
        return (bool) get_fast_modinfo($course)->get_instances_of('coursecertificate');
    }

    /**
     * The course has an overview image.
     *
     * @param stdClass $course
     * @return bool
     */
    public static function has_image(stdClass $course): bool {
        foreach ((new \core_course_list_element($course))->get_course_overviewfiles() as $file) {
            if ($file->is_valid_image()) {
                return true;
            }
        }
        return false;
    }

    /**
     * Where to set certificate rules: local_hikmahcompletion's page when installed, else the course page.
     *
     * @param stdClass $course
     * @return moodle_url
     */
    public static function certificate_url(stdClass $course): moodle_url {
        if (\core_component::get_component_directory('local_hikmahcompletion')) {
            return new moodle_url('/local/hikmahcompletion/rules.php', ['courseid' => $course->id]);
        }
        return new moodle_url('/course/view.php', ['id' => $course->id]);
    }

    /**
     * Make the course visible through update_course(), which fires course_updated. Callers check
     * moodle/course:visibility and the sesskey.
     *
     * @param int $courseid
     */
    public static function publish(int $courseid): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        course_change_visibility($courseid, true);
        if (class_exists('\local_hikmahaccess\coursevisibility')) {
            // Published now: drop any "go public at" time so it cannot act on the course later.
            \local_hikmahaccess\coursevisibility::schedule($courseid, null);
        }
    }

    /**
     * Every item, worked out now.
     *
     * @param stdClass $course
     * @return array[] each {key, done, optional, title, help, links: [{url, label}]}
     */
    public static function items(stdClass $course): array {
        $id = (int) $course->id;
        $edit = new moodle_url('/course/edit.php', ['id' => $id]);
        $link = static fn(moodle_url $url, string $label): array => [
            'url' => $url->out(false),
            'label' => get_string($label, 'local_hikmahsetup'),
        ];
        $participants = new moodle_url('/user/index.php', ['id' => $id]);
        $enrolments = new moodle_url('/enrol/instances.php', ['id' => $id]);
        $addfee = new moodle_url('/enrol/editinstance.php', ['type' => 'fee', 'courseid' => $id]);
        $editmode = new moodle_url('/course/view.php', ['id' => $id, 'edit' => 1, 'sesskey' => sesskey()]);
        $enrollinks = [$link($enrolments, 'action_enrolment')];
        if (!self::is_free($course)) {
            $enrollinks[] = $link($addfee, 'action_addfee');
        }
        $items = [
            'teacher' => [self::has_teacher($course), [$link($participants, 'action_teacher')]],
            'enrolment' => [self::has_enrolment($course), $enrollinks],
            'live' => [self::has_live_classes($course), [$link($editmode, 'action_live')]],
            'catalog' => [self::has_catalog_details($course), [$link($edit, 'action_editcourse')]],
            'certificate' => [self::has_certificate($course), [$link(self::certificate_url($course), 'action_certificate')]],
            'image' => [self::has_image($course), [$link($edit, 'action_editcourse')]],
            'visible' => [!empty($course->visible), []],
        ];
        $result = [];
        foreach ($items as $key => [$done, $links]) {
            $result[] = [
                'key' => $key,
                'done' => $done,
                'optional' => $key === 'certificate',
                'title' => get_string('item_' . $key, 'local_hikmahsetup'),
                'help' => get_string('item_' . $key . '_help', 'local_hikmahsetup'),
                'links' => $done ? [] : $links,
            ];
        }
        return $result;
    }
}
