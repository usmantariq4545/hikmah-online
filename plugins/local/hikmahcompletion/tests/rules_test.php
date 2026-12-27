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

namespace local_hikmahcompletion;

/**
 * Tests for the certificate rules.
 *
 * @package    local_hikmahcompletion
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_hikmahcompletion\rules
 */
final class rules_test extends \advanced_testcase {
    /**
     * Without course values the site defaults apply.
     */
    public function test_defaults(): void {
        $this->resetAfterTest();
        set_config('defaultgrade', 60, 'local_hikmahcompletion');
        set_config('defaultattendance', 80, 'local_hikmahcompletion');
        $course = $this->getDataGenerator()->create_course();
        $rules = rules::get($course->id);
        $this->assertSame(60, $rules['grade']);
        $this->assertSame(80, $rules['attendance']);
        $this->assertFalse($rules['gradeset']);
    }

    /**
     * A course without a certificate is left alone.
     */
    public function test_no_certificate_no_changes(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 0]);
        $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'completion' => 1]);
        $this->assertSame([], rules::sync($course->id));
        $this->assertSame(0, (int) get_course($course->id)->enablecompletion);
    }

    /**
     * With a certificate: completion criteria and the restriction are written once; a second run changes nothing.
     */
    public function test_sync_is_idempotent(): void {
        global $DB;
        $this->resetAfterTest();
        if (!\core_component::get_component_directory('mod_coursecertificate')) {
            $this->markTestSkipped('mod_coursecertificate is not installed.');
        }
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'completion' => 1, 'grade' => 10]);
        $template = $generator->get_plugin_generator('tool_certificate')->create_template((object) ['name' => 'T']);
        $certificate = $generator->create_module('coursecertificate', ['course' => $course->id,
            'template' => $template->get_id()]);

        // Adding the certificate already applied the rules (observer), so there is nothing left to change.
        $this->assertSame([], rules::sync($course->id));
        $this->assertTrue($DB->record_exists('course_completion_criteria', ['course' => $course->id,
            'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY, 'moduleinstance' => $quiz->cmid]));
        $availability = json_decode($DB->get_field('course_modules', 'availability', ['id' => $certificate->cmid]));
        $this->assertSame('&', $availability->op);
        $this->assertContains($quiz->cmid, array_column($availability->c, 'cm'));
    }

    /**
     * Scheduled live classes: each counts when the learner was marked Present or watched its recording. Late without
     * watching does not count, and someone who only watches recordings gets the certificate without any mark or grade.
     */
    public function test_live_or_recording_counts(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        foreach (['mod_coursecertificate', 'mod_attendance', 'local_hikmahattendance', 'bbbext_hikmah'] as $component) {
            if (!\core_component::get_component_directory($component)) {
                $this->markTestSkipped("$component is not installed.");
            }
        }
        require_once($CFG->dirroot . '/mod/attendance/locallib.php');
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $rooms = [];
        foreach ([1, 2] as $section) {
            // Adding the class also makes its register session and link (local_hikmahattendance).
            $rooms[] = $generator->create_module('bigbluebuttonbn', ['course' => $course->id, 'section' => $section,
                'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1,
                'openingtime' => time() - (3 - $section) * DAYSECS, 'closingtime' => time() - (3 - $section) * DAYSECS + HOURSECS]);
        }
        $template = $generator->get_plugin_generator('tool_certificate')->create_template((object) ['name' => 'T']);
        $certificate = $generator->create_module('coursecertificate', ['course' => $course->id,
            'template' => $template->get_id()]);

        rules::sync($course->id);
        $this->assertSame([], rules::sync($course->id));
        $register = get_fast_modinfo($course->id)->get_instances_of('attendance');
        $this->assertCount(1, $register);
        $this->assertSame(COMPLETION_TRACKING_NONE, (int) reset($register)->completion);
        $availability = json_decode($DB->get_field('course_modules', 'availability', ['id' => $certificate->cmid]));
        $this->assertEqualsCanonicalizing(array_column($rooms, 'cmid'), array_column($availability->c, 'cm'));
        $this->assertSame(['completion'], array_values(array_unique(array_column($availability->c, 'type'))));

        $watcher = $generator->create_and_enrol($course, 'student');
        $mixed = $generator->create_and_enrol($course, 'student');
        $late = $generator->create_and_enrol($course, 'student');
        $this->mark($rooms[0], [$mixed->id => 'P', $late->id => 'P']);
        $this->mark($rooms[1], [$mixed->id => 'A', $late->id => 'L']);
        foreach ([[$rooms[0], $watcher], [$rooms[1], $watcher], [$rooms[1], $mixed]] as [$room, $user]) {
            $this->assertFalse($this->certificate_open($course, $certificate, $user));
            \bbbext_hikmah\local\watch::open((int) $room->id, (int) $user->id, (int) $room->id, 1000, 1000);
            $DB->set_field('bbbext_hikmah_watch', 'timeopened', time() - 1000, []);
            \bbbext_hikmah\local\watch::save((int) $room->id, (int) $user->id, (int) $room->id, [[0, 950]], 0);
        }
        $this->assertTrue($this->certificate_open($course, $certificate, $watcher));
        $this->assertTrue($this->certificate_open($course, $certificate, $mixed));
        $this->assertFalse($this->certificate_open($course, $certificate, $late));

        // A corrected mark counts at once, and so does taking it back.
        $this->mark($rooms[1], [$late->id => 'P']);
        $this->assertTrue($this->certificate_open($course, $certificate, $late));
        $this->mark($rooms[1], [$late->id => 'A']);
        $this->assertFalse($this->certificate_open($course, $certificate, $late));
    }

    /**
     * Take attendance for a live class the way the register does.
     *
     * @param \stdClass $room
     * @param string[] $marks user id => status acronym
     */
    private function mark(\stdClass $room, array $marks): void {
        global $DB;
        $link = $DB->get_record('local_hikmahattendance_link', ['bbbid' => $room->id], '*', MUST_EXIST);
        $attendance = $DB->get_record('attendance', ['id' => $link->attendanceid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('attendance', $attendance->id, 0, false, MUST_EXIST);
        $params = new \mod_attendance_take_page_params();
        $params->sessionid = $link->sessionid;
        $params->grouptype = 0;
        $structure = new \mod_attendance_structure($attendance, $cm, get_course($cm->course), null, $params);
        $ids = [];
        foreach ($structure->get_statuses() as $status) {
            $ids[$status->acronym] = $status->id;
        }
        $logs = [];
        foreach ($marks as $userid => $acronym) {
            $logs[$userid] = (object) ['sessionid' => $link->sessionid, 'studentid' => $userid, 'statusid' => $ids[$acronym],
                'statusset' => implode(',', $ids), 'remarks' => '', 'timetaken' => time(), 'takenby' => get_admin()->id];
        }
        $structure->save_log($logs);
    }

    /**
     * Whether the certificate is open for a learner.
     *
     * @param \stdClass $course
     * @param \stdClass $certificate
     * @param \stdClass $user
     * @return bool
     */
    private function certificate_open(\stdClass $course, \stdClass $certificate, \stdClass $user): bool {
        get_fast_modinfo(0, 0, true);
        return (bool) get_fast_modinfo($course->id, $user->id)->get_cm($certificate->cmid)->available;
    }

    /**
     * Minimums of 0 (a recorded course): no attendance and no grade check, so watching is enough.
     */
    public function test_zero_minimums_drop_attendance_and_grade(): void {
        global $DB;
        $this->resetAfterTest();
        foreach (['mod_coursecertificate', 'mod_attendance'] as $component) {
            if (!\core_component::get_component_directory($component)) {
                $this->markTestSkipped("$component is not installed.");
            }
        }
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $fields = $generator->get_plugin_generator('core_customfield');
        $category = $fields->create_category(['component' => 'core_course', 'area' => 'course']);
        foreach ([rules::FIELD_GRADE, rules::FIELD_ATTENDANCE] as $shortname) {
            $fields->create_field(['categoryid' => $category->get('id'), 'type' => 'text', 'shortname' => $shortname]);
        }
        $course = $generator->create_course(['enablecompletion' => 1]);
        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => 2, 'completionview' => 1]);
        $register = $generator->create_module('attendance', ['course' => $course->id, 'grade' => 100]);
        $room = $generator->create_module('bigbluebuttonbn', ['course' => $course->id, 'completion' => 2,
            'completionview' => 1, 'openingtime' => time(), 'closingtime' => time() + HOURSECS]);
        $template = $generator->get_plugin_generator('tool_certificate')->create_template((object) ['name' => 'T']);
        $certificate = $generator->create_module('coursecertificate', ['course' => $course->id,
            'template' => $template->get_id()]);

        rules::save($course->id, 0, 0);
        rules::sync($course->id);

        $availability = json_decode($DB->get_field('course_modules', 'availability', ['id' => $certificate->cmid]));
        $this->assertContains($page->cmid, array_column($availability->c, 'cm'));
        $this->assertContains($room->cmid, array_column($availability->c, 'cm'));
        $this->assertSame(1, (int) $DB->get_field('course_modules', 'completionview', ['id' => $room->cmid]));
        $this->assertNotContains($register->cmid, array_column($availability->c, 'cm'));
        $this->assertNotContains('grade', array_column($availability->c, 'type'));
    }
}
