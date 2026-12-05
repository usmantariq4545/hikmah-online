<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace theme_hikmah;

use theme_hikmah\local\course_detail;
use theme_hikmah\local\featured;

/**
 * Tests for the live-class timetable shown on the home page card and the course detail page.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\featured::rooms
 * @covers     \theme_hikmah\local\course_detail::export
 */
final class rooms_test extends \advanced_testcase {
    public function test_timetable_uses_class_start(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        // Rooms open 5 minutes early when bbbext_hikmah is installed; the timetable still shows the class start.
        set_config('earlyopen', 300, 'bbbext_hikmah');

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['numsections' => 2]);
        $day1 = gmmktime(15, 0, 0, 12, 7, 2026); // 8:00 PM Pakistan time.
        $day2 = gmmktime(15, 0, 0, 12, 8, 2026);
        foreach ([[2, $day2], [1, $day1]] as [$section, $start]) {
            $gen->create_module('bigbluebuttonbn', ['course' => $course->id, 'section' => $section, 'type' => 0,
                'name' => 'Live class', 'openingtime' => $start, 'closingtime' => $start + 5400]);
        }
        if (class_exists('\bbbext_hikmah\local\schedule')) {
            $opening = (int) $DB->get_field_select('bigbluebuttonbn', 'MIN(openingtime)', 'course = ?', [$course->id]);
            $this->assertSame($day1 - 300, $opening);
        }

        $rooms = featured::rooms($course);
        $this->assertCount(2, $rooms);
        $this->assertSame($day1, $rooms[0]['start']);
        $this->assertSame($day2, $rooms[1]['start']);

        // Visitors (not enrolled, cannot open the rooms) still see the timetable.
        $this->setGuestUser();
        $this->assertCount(2, featured::rooms(get_course($course->id)));
        $this->setUser();
        $this->assertCount(2, featured::rooms(get_course($course->id)));

        $page = course_detail::export(get_course($course->id));
        $this->assertTrue($page['hasschedule']);
        $this->assertSame('Mon 7 Dec 2026', $page['sessions'][0]['date']);
        $this->assertSame("8:00\u{2013}9:30 PM", $page['sessions'][0]['time']);
        $this->assertSame($day1, $page['sessions'][0]['start']);
        $times = array_values(array_filter($page['facts'], fn($f) => $f['istime']));
        $this->assertCount(1, $times);
        $this->assertSame("8:00\u{2013}9:30 PM (Pakistan time)", $times[0]['value']);
        $this->assertArrayNotHasKey('times', $page);
    }

    public function test_no_live_classes_means_no_table(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        $page = course_detail::export(get_course($course->id));
        $this->assertFalse($page['hassessions']);
        $this->assertFalse($page['hasschedule']);
    }
}
