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

namespace theme_hikmah;

use theme_hikmah\local\course_detail;
use theme_hikmah\local\day_actions;

/**
 * Tests for the course detail syllabus: locked items, day editing links, show/hide and add a day.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\course_detail
 * @covers     \theme_hikmah\local\day_actions
 */
final class syllabus_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;

    /**
     * A course with an open page, a page restricted to a future date and one restricted to a past date.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enableavailability', 1);
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['format' => 'topics', 'numsections' => 3]);
        $future = json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => time() + YEARSECS]], 'showc' => [true]]);
        $past = json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => time() - DAYSECS]], 'showc' => [true]]);
        $gen->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Open page']);
        $gen->create_module('page', ['course' => $course->id, 'section' => 2, 'name' => 'Future page', 'availability' => $future]);
        $gen->create_module('page', ['course' => $course->id, 'section' => 2, 'name' => 'Past page', 'availability' => $past]);
        $this->course = get_course($course->id);
    }

    /**
     * Items of the syllabus keyed by name.
     *
     * @return array
     */
    private function items(): array {
        $items = [];
        foreach (course_detail::syllabus($this->course) as $section) {
            foreach ($section['items'] as $item) {
                $items[$item['name']] = $item;
            }
        }
        return $items;
    }

    public function test_visitor_sees_restricted_items_locked_without_edit_links(): void {
        $this->setUser(0);
        $items = $this->items();
        $this->assertCount(3, $items);
        $this->assertFalse($items['Open page']['locked']);
        $this->assertTrue($items['Future page']['locked']);
        $this->assertTrue($items['Past page']['locked']);
        $this->assertSame(s(get_string('syllabus_lockedreason', 'theme_hikmah')), $items['Future page']['reason']);
        foreach (course_detail::syllabus($this->course) as $section) {
            $this->assertFalse($section['canedit']);
            $this->assertArrayNotHasKey('editurl', $section);
            $this->assertArrayNotHasKey('sectionid', $section);
        }
    }

    public function test_guest_gets_no_edit_links(): void {
        $this->setGuestUser();
        $this->assertFalse(course_detail::can_edit(\context_course::instance($this->course->id)));
        foreach (course_detail::syllabus($this->course) as $section) {
            $this->assertArrayNotHasKey('editurl', $section);
        }
    }

    public function test_enrolled_learner_sees_lock_only_while_closed(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $items = $this->items();
        $this->assertTrue($items['Future page']['locked']);
        $this->assertFalse($items['Past page']['locked']);
        // The learner gets core's own text for the condition, not the generic line.
        $this->assertNotSame(s(get_string('syllabus_lockedreason', 'theme_hikmah')), $items['Future page']['reason']);
        $this->assertNotSame('', $items['Future page']['reason']);
    }

    public function test_activity_manager_without_course_update_gets_no_edit_day_link(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context_course::instance($this->course->id);
        assign_capability('moodle/course:update', CAP_PROHIBIT, $roleid, $context->id);
        $this->setUser($user);
        $first = course_detail::syllabus($this->course)[0];
        $this->assertTrue($first['canedit']);
        $this->assertArrayHasKey('addurl', $first);
        $this->assertArrayNotHasKey('editurl', $first);
        $this->assertFalse(day_actions::can_add($context));
    }

    public function test_teacher_cannot_hide_a_day_of_another_course(): void {
        $other = $this->getDataGenerator()->create_course(['format' => 'topics', 'numsections' => 1]);
        $section = get_fast_modinfo($other)->get_section_info(1);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->expectException(\moodle_exception::class);
        day_actions::set_visible($this->course, $section->id, false);
    }

    public function test_teacher_gets_edit_links_and_full_reason(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $sections = course_detail::syllabus($this->course);
        $this->assertCount(3, $sections);
        $first = $sections[0];
        $this->assertTrue($first['canedit']);
        $this->assertTrue($first['cantoggle']);
        $this->assertStringContainsString('/course/editsection.php', $first['editurl']);
        $this->assertStringContainsString('/editmode.php', $first['addurl']);
        $this->assertSame('hide', $first['toggleaction']);
        $items = $this->items();
        $this->assertTrue($items['Future page']['locked']);
        $this->assertNotSame('', $items['Future page']['reason']);
        $this->assertNotSame(s(get_string('syllabus_lockedreason', 'theme_hikmah')), $items['Future page']['reason']);
    }

    public function test_non_editing_teacher_gets_no_edit_links(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'teacher'));
        $this->assertFalse(course_detail::can_edit(\context_course::instance($this->course->id)));
    }

    public function test_restricted_flag(): void {
        $modinfo = get_fast_modinfo($this->course);
        $flags = [];
        foreach ($modinfo->get_cms() as $cm) {
            $flags[$cm->name] = course_detail::is_restricted($cm);
        }
        $this->assertSame(['Open page' => false, 'Future page' => true, 'Past page' => true], $flags);
    }

    public function test_teacher_hides_and_shows_a_day(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $section = get_fast_modinfo($this->course)->get_section_info(1);
        day_actions::set_visible($this->course, $section->id, false);
        $this->course = get_course($this->course->id);
        $this->assertFalse((bool) get_fast_modinfo($this->course)->get_section_info(1)->visible);

        // Editors keep the hidden day, marked, with its items; visitors no longer see it.
        $sections = course_detail::syllabus($this->course);
        $this->assertCount(3, $sections);
        $this->assertTrue($sections[0]['hidden']);
        $this->assertSame('show', $sections[0]['toggleaction']);
        $this->assertCount(1, $sections[0]['items']);
        $this->setUser(0);
        $this->assertCount(2, course_detail::syllabus($this->course));

        $this->setAdminUser();
        day_actions::set_visible($this->course, $section->id, true);
        $this->course = get_course($this->course->id);
        $this->assertTrue((bool) get_fast_modinfo($this->course)->get_section_info(1)->visible);
    }

    public function test_student_cannot_hide_a_day(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $section = get_fast_modinfo($this->course)->get_section_info(1);
        $this->expectException(\required_capability_exception::class);
        day_actions::set_visible($this->course, $section->id, false);
    }

    public function test_general_section_cannot_be_hidden(): void {
        $this->setAdminUser();
        $section = get_fast_modinfo($this->course)->get_section_info(0);
        $this->expectException(\moodle_exception::class);
        day_actions::set_visible($this->course, $section->id, false);
    }

    public function test_teacher_adds_a_named_day(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $record = day_actions::add_day($this->course);
        $this->course = get_course($this->course->id);
        $section = get_fast_modinfo($this->course)->get_section_info_by_id($record->id);
        $this->assertSame(4, (int) $section->section);
        $this->assertSame('Day 4', $section->name);
        $this->assertCount(4, course_detail::syllabus($this->course));
    }

    public function test_student_cannot_add_a_day(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->assertFalse(day_actions::can_add(\context_course::instance($this->course->id)));
        $this->expectException(\required_capability_exception::class);
        day_actions::add_day($this->course);
    }

    /**
     * An item that is available but not shown on the course page (stealth) stays off the public outline;
     * editors still see it.
     */
    public function test_stealth_item_not_listed_for_visitors(): void {
        set_config('allowstealth', 1);
        $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id, 'section' => 1, 'name' => 'Stealth page', 'visibleoncoursepage' => 0,
        ]);
        $this->course = get_course($this->course->id);

        $this->setUser(0);
        $this->assertArrayNotHasKey('Stealth page', $this->items());
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->assertArrayNotHasKey('Stealth page', $this->items());
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->assertArrayHasKey('Stealth page', $this->items());
    }
}
