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

use theme_hikmah\local\live_classes;

/**
 * Tests for the live-class stage choice, recording names and durations.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\live_classes
 */
final class live_classes_test extends \advanced_testcase {
    /**
     * A recording row as the database gives it.
     *
     * @param int $id
     * @param int $status
     * @return \stdClass
     */
    private function rec(int $id, int $status): \stdClass {
        return (object) ['id' => $id, 'status' => $status];
    }

    public function test_choose_before_and_during(): void {
        $this->assertSame(['state' => 'upcoming', 'rid' => 0], live_classes::choose(1000, 2000, [], 999));
        $this->assertSame(['state' => 'live', 'rid' => 0], live_classes::choose(1000, 2000, [], 1000));
        $this->assertSame(['state' => 'live', 'rid' => 0], live_classes::choose(1000, 2000, [$this->rec(1, 2)], 2000));
    }

    public function test_choose_after_picks_newest_playable(): void {
        // Newest first: id 5 is still processing (status 1), so the newest playable one is id 4.
        $recs = [$this->rec(5, 1), $this->rec(4, 3), $this->rec(3, 2)];
        $this->assertSame(['state' => 'ready', 'rid' => 4], live_classes::choose(1000, 2000, $recs, 2001));
    }

    public function test_choose_after_not_ready(): void {
        $this->assertSame(['state' => 'preparing', 'rid' => 0], live_classes::choose(1000, 2000, [$this->rec(1, 1)], 5000));
        $this->assertSame(['state' => 'none', 'rid' => 0], live_classes::choose(1000, 2000, [], 5000));
    }

    public function test_choose_grace_window_for_missing_recording(): void {
        $this->assertSame('preparing', live_classes::choose(1000, 2000, [], 2100, 3600)['state']);
        $this->assertSame('none', live_classes::choose(1000, 2000, [], 2000 + 3600, 3600)['state']);
    }

    public function test_duration_label(): void {
        $this->assertSame('1h 49m', live_classes::duration_label(109));
        $this->assertSame('2h', live_classes::duration_label(120));
        $this->assertSame('45m', live_classes::duration_label(45));
        $this->assertSame('0m', live_classes::duration_label(0));
        $this->assertSame('1h 1m', live_classes::duration_label(61));
    }

    public function test_recording_name_uses_user_timezone(): void {
        $this->resetAfterTest();
        $start = gmmktime(15, 0, 0, 12, 14, 2026);
        $this->setTimezone('Asia/Karachi');
        $this->assertSame(
            'The World Behind an Islamic Ruling – Mon 14 Dec 2026',
            live_classes::recording_name('The World Behind an Islamic Ruling', $start)
        );
        // 15:00 UTC on the 14th is already the 15th in Pacific/Auckland.
        $this->setTimezone('Pacific/Auckland');
        $this->assertStringEndsWith('Tue 15 Dec 2026', live_classes::recording_name('Class', $start));
    }

    /**
     * The recordings table script carries lang strings, not hardcoded English.
     */
    public function test_table_script_uses_lang_strings(): void {
        $this->resetAfterTest();
        $script = live_classes::table_script();
        $this->assertStringContainsString('"empty":"No recordings yet."', $script);
        $this->assertStringContainsString('"h":"{h}h"', $script);
        $this->assertStringContainsString('"hm":"{h}h {m}m"', $script);
        // The page language drives the date, and nothing English is appended by the script.
        $this->assertStringContainsString('Intl.DateTimeFormat(lang()', $script);
        $this->assertStringContainsString('yui3-datatable-message-content', $script);
        $this->assertStringNotContainsString(' min"', $script);
    }

    public function test_view_script_targets_live_markup(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('embedclassroom', 1, 'theme_hikmah');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $start = time() - 7200;
        $mod = $gen->create_module('bigbluebuttonbn', ['course' => $course->id, 'type' => 0, 'name' => 'Live class',
            'openingtime' => $start, 'closingtime' => $start + 3600]);
        $cm = get_coursemodule_from_instance('bigbluebuttonbn', $mod->id);
        $PAGE->set_cm($cm, $course);
        $script = live_classes::view_script($PAGE);
        $this->assertStringContainsString('yui3-datatable-col-recording', $script);
        $this->assertStringContainsString('bigbluebuttonbn-room-view-action-buttons', $script);
        // Ended, no recording row yet, inside the 6 hour grace: "being prepared", not Watch now.
        $this->assertStringContainsString('Recording is being prepared', $script);
        // Teachers and admins: nothing hidden.
        $this->setAdminUser();
        $this->assertStringContainsString('"fmt":null', live_classes::view_script($PAGE));
        // Still running: nothing changes.
        $this->assertSame('', live_classes::view_script($PAGE, $start + 60));
        // The learner formats need the bbbext_hikmah plugin, which is not installed in every site.
        if (!class_exists(\bbbext_hikmah\local\formats::class)) {
            return;
        }
        // A learner gets the Video-first recordings config with every extra format hidden by default.
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $learner = live_classes::view_script($PAGE);
        $this->assertStringContainsString('"hide":["podcast","summary","quiz"]', $learner);
        $this->assertStringContainsString('Watch recording', $learner);
        $this->assertStringContainsString('rtype=video', $learner);
        \bbbext_hikmah\local\formats::save((int) $mod->id, ['quiz']);
        $this->assertStringContainsString('"hide":["podcast","summary"]', live_classes::view_script($PAGE));
    }
}
