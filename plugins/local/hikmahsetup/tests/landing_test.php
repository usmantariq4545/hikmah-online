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

/**
 * Tests for the one-shot landing on the checklist after a course is made on the course form.
 *
 * @package    local_hikmahsetup
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_hikmahsetup\landing
 */
final class landing_test extends \advanced_testcase {
    /**
     * Course data as the course form submits it.
     *
     * @param string $button the save button pressed, or '' for none (a script)
     * @return \stdClass
     */
    private function form_data(string $button): \stdClass {
        $data = (object) ['fullname' => 'New course', 'shortname' => 'NEW' . random_string(4), 'category' => 1];
        if ($button !== '') {
            $data->$button = 'Save';
        }
        return $data;
    }

    /**
     * A course made on the course form flags it for the person who saved it, through the real hook.
     */
    public function test_set_on_course_form(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = create_course($this->form_data('saveanddisplay'));
        $this->assertEquals($course->id, get_user_preferences(landing::PREFERENCE));
        $course = create_course($this->form_data('saveandreturn'));
        $this->assertEquals($course->id, get_user_preferences(landing::PREFERENCE));
    }

    /**
     * Courses made by scripts (CLI, web services, generators) never set it.
     */
    public function test_not_set_by_scripts(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        create_course($this->form_data(''));
        $this->getDataGenerator()->create_course();
        $this->assertNull(get_user_preferences(landing::PREFERENCE));
    }

    /**
     * Not for guests or when nobody is logged in.
     */
    public function test_not_set_without_user(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setUser(0);
        $course = create_course($this->form_data('saveanddisplay'));
        $this->assertNotEmpty($course->id);
        $this->setGuestUser();
        create_course($this->form_data('saveanddisplay'));
        $this->assertNull(get_user_preferences(landing::PREFERENCE));
    }

    /**
     * Editing an existing course on the form does not set it.
     */
    public function test_not_set_on_update(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $data = $this->form_data('saveanddisplay');
        $data->id = $course->id;
        update_course($data);
        $this->assertNull(get_user_preferences(landing::PREFERENCE));
    }

    /**
     * The landing is used once, only for its course, and only by someone who may edit the course.
     */
    public function test_take(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $other = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $this->assertFalse(landing::take($course->id), 'Nothing pending');
        set_user_preference(landing::PREFERENCE, $course->id);
        $this->assertFalse(landing::take($other->id), 'Another course');
        $this->assertEquals($course->id, get_user_preferences(landing::PREFERENCE), 'Kept for its own course');
        $this->assertTrue(landing::take($course->id));
        $this->assertNull(get_user_preferences(landing::PREFERENCE), 'Used up');
        $this->assertFalse(landing::take($course->id), 'Only once');

        // Another user's pending landing does not apply.
        $student = $generator->create_and_enrol($course, 'student');
        set_user_preference(landing::PREFERENCE, $course->id, $teacher);
        $this->setUser($student);
        $this->assertFalse(landing::take($course->id));

        // Without moodle/course:update it is cleared but does not redirect.
        set_user_preference(landing::PREFERENCE, $course->id);
        $this->assertFalse(landing::take($course->id));
        $this->assertNull(get_user_preferences(landing::PREFERENCE));
    }
}
