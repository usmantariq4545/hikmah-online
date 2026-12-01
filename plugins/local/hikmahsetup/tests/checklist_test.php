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
 * Tests for each checklist item.
 *
 * @package    local_hikmahsetup
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_hikmahsetup\checklist
 */
final class checklist_test extends \advanced_testcase {
    /**
     * Course custom fields as 060-courses.php makes them.
     *
     * @return \core_customfield\field_controller[] shortname => field
     */
    private function create_fields(): array {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $category = $generator->create_category();
        $fields = [];
        foreach (['shortdesc' => 'text', 'mode' => 'select', 'language' => 'select', 'price' => 'text'] as $name => $type) {
            $config = $type === 'select' ? ['options' => "One\nTwo"] : ['displaysize' => 50, 'maxlength' => 250];
            $fields[$name] = $generator->create_field(['categoryid' => $category->get('id'), 'shortname' => $name,
                'type' => $type, 'configdata' => $config]);
        }
        return $fields;
    }

    /**
     * Fresh copy of a course record.
     *
     * @param int $courseid
     * @return \stdClass
     */
    private function course(int $courseid): \stdClass {
        global $DB;
        return $DB->get_record('course', ['id' => $courseid]);
    }

    /**
     * Only a teacher role counts.
     */
    public function test_teacher(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->assertFalse(checklist::has_teacher($course));
        $this->getDataGenerator()->enrol_user($this->getDataGenerator()->create_user()->id, $course->id, 'student');
        $this->assertFalse(checklist::has_teacher($course));
        $this->getDataGenerator()->enrol_user($this->getDataGenerator()->create_user()->id, $course->id, 'teacher');
        $this->assertTrue(checklist::has_teacher($course));
    }

    /**
     * A free course needs an enabled self (or approval) enrolment.
     */
    public function test_enrolment_free_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->create_fields();
        $course = $this->getDataGenerator()->create_course();
        $self = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'self'], '*', MUST_EXIST);
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_DISABLED, ['id' => $self->id]);
        $this->assertTrue(checklist::is_free($course));
        $this->assertFalse(checklist::has_enrolment($course));
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['id' => $self->id]);
        $this->assertTrue(checklist::has_enrolment($course));
    }

    /**
     * A paid course needs an enabled fee enrolment with a cost and an enabled payment account.
     */
    public function test_enrolment_paid_course(): void {
        global $DB;
        $this->resetAfterTest();
        $fields = $this->create_fields();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $generator->add_instance_data($fields['price'], $course->id, '5000');
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $course->id, 'enrol' => 'self']);
        $this->assertFalse(checklist::is_free($course));
        $this->assertFalse(checklist::has_enrolment($course), 'Self enrolment does not do for a paid course');

        $fee = enrol_get_plugin('fee');
        $fee->add_instance($course, ['cost' => 0, 'currency' => 'PKR', 'status' => ENROL_INSTANCE_ENABLED]);
        $this->assertFalse(checklist::has_enrolment($course), 'No cost, no account');

        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment_account();
        $id = $fee->add_instance($course, ['cost' => 5000, 'currency' => 'PKR', 'customint1' => $account->get('id'),
            'status' => ENROL_INSTANCE_DISABLED]);
        $this->assertFalse(checklist::has_enrolment($course), 'Disabled');
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['id' => $id]);
        $this->assertTrue(checklist::has_enrolment($course));

        $DB->set_field('payment_accounts', 'enabled', 0, ['id' => $account->get('id')]);
        $this->assertFalse(checklist::has_enrolment($course), 'Payment account disabled');
    }

    /**
     * A visible BigBlueButton class with opening and closing times.
     */
    public function test_live_classes(): void {
        $this->resetAfterTest();
        $this->setAdminUser(); // A class with a start time adds a calendar event.
        $course = $this->getDataGenerator()->create_course();
        $this->assertFalse(checklist::has_live_classes($course));
        $this->getDataGenerator()->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $this->assertFalse(checklist::has_live_classes($course), 'No times');
        $start = make_timestamp(2030, 1, 5, 10, 0);
        $times = ['course' => $course->id, 'openingtime' => $start, 'closingtime' => $start + HOURSECS];
        $this->getDataGenerator()->create_module('bigbluebuttonbn', $times + ['visible' => 0]);
        $this->assertFalse(checklist::has_live_classes($course), 'Hidden');
        $this->getDataGenerator()->create_module('bigbluebuttonbn', $times);
        $this->assertTrue(checklist::has_live_classes($course));
    }

    /**
     * Short description, mode and language must all be filled.
     */
    public function test_catalog_details(): void {
        $this->resetAfterTest();
        $fields = $this->create_fields();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $course = $this->getDataGenerator()->create_course();
        $this->assertFalse(checklist::has_catalog_details($course));
        $generator->add_instance_data($fields['shortdesc'], $course->id, 'A short description');
        $generator->add_instance_data($fields['mode'], $course->id, 1);
        $this->assertFalse(checklist::has_catalog_details($course), 'Language missing');
        $generator->add_instance_data($fields['language'], $course->id, 2);
        $this->assertTrue(checklist::has_catalog_details($course));
    }

    /**
     * The certificate item is optional and links to the rules page.
     */
    public function test_certificate(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->assertFalse(checklist::has_certificate($course));
        $items = array_column(checklist::items($course), null, 'key');
        $this->assertTrue($items['certificate']['optional']);
        $this->assertNotEmpty($items['certificate']['links']);
    }

    /**
     * An overview image counts.
     */
    public function test_image(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->assertFalse(checklist::has_image($course));
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_course::instance($course->id)->id,
            'component' => 'course',
            'filearea' => 'overviewfiles',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'cover.png',
        ], $png);
        $this->assertTrue(checklist::has_image($this->course($course->id)));
    }

    /**
     * Publish makes the course visible and fires course_updated.
     */
    public function test_visible_and_publish(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['visible' => 0]);
        $items = array_column(checklist::items($course), null, 'key');
        $this->assertCount(7, $items);
        $this->assertFalse($items['visible']['done']);

        $sink = $this->redirectEvents();
        checklist::publish($course->id);
        $events = array_filter($sink->get_events(), static fn($e) => $e instanceof \core\event\course_updated);
        $sink->close();
        $this->assertCount(1, $events);
        $course = $this->course($course->id);
        $this->assertEquals(1, $course->visible);
        $items = array_column(checklist::items($course), null, 'key');
        $this->assertTrue($items['visible']['done']);
        $this->assertSame([], $items['visible']['links']);
    }
}
