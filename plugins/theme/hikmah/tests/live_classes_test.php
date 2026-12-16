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

    public function test_choose_after_prefers_longest(): void {
        // Newest first: a 6-minute re-join after class must not beat the class itself.
        $recs = [$this->rec(20, 2), $this->rec(19, 2)];
        $this->assertSame(19, live_classes::choose(1000, 2000, $recs, 5000, 0, [20 => 360, 19 => 6180])['rid']);
        // No lengths known: newest playable.
        $this->assertSame(20, live_classes::choose(1000, 2000, $recs, 5000)['rid']);
        // A longer recording that cannot be played yet is not picked.
        $recs = [$this->rec(20, 2), $this->rec(19, 1)];
        $this->assertSame(20, live_classes::choose(1000, 2000, $recs, 5000, 0, [20 => 360, 19 => 6180])['rid']);
    }

    public function test_choose_after_not_ready(): void {
        $this->assertSame(['state' => 'preparing', 'rid' => 0], live_classes::choose(1000, 2000, [$this->rec(1, 1)], 5000));
        $this->assertSame(['state' => 'none', 'rid' => 0], live_classes::choose(1000, 2000, [], 5000));
    }

    public function test_choose_grace_window_for_missing_recording(): void {
        $this->assertSame('preparing', live_classes::choose(1000, 2000, [], 2100, 3600)['state']);
        $this->assertSame('none', live_classes::choose(1000, 2000, [], 2000 + 3600, 3600)['state']);
    }

    public function test_window_and_in_window(): void {
        $this->assertNull(live_classes::window(0, 0));
        $this->assertSame([10000 - 3600, 20000 + 10800], live_classes::window(10000, 20000));
        // No closing time: the window ends WINDOW_OPEN_ENDED after opening.
        $this->assertSame([10000 - 3600, 10000 + 43200 + 10800], live_classes::window(10000, 0));

        $rec = fn(int $id, int $created) => (object) ['id' => $id, 'status' => 2, 'timecreated' => $created];
        $recs = [
            3 => $rec(3, 20000 + 86400),
            2 => $rec(2, 20000 + 10800),
            1 => $rec(1, 10000 - 3600),
            0 => $rec(9, 10000 - 3601),
        ];
        // Same-day class and the day-after reuse of the room: only the class's own recordings stay, keys kept.
        $this->assertSame([2, 1], array_keys(live_classes::in_window($recs, 10000, 20000)));
        // Not scheduled: nothing is filtered.
        $this->assertCount(4, live_classes::in_window($recs, 0, 0));
    }

    public function test_watch_choice_ignores_other_days(): void {
        $rec = fn(int $id, int $status, int $created) => (object) ['id' => $id, 'status' => $status, 'timecreated' => $created];
        // Newest first: a playable recording from the next day must not beat the class's own recording.
        $recs = [$rec(16, 2, 20000 + 86400), $rec(13, 2, 10500), $rec(12, 2, 1000)];
        $inside = live_classes::in_window($recs, 10000, 20000);
        $this->assertSame(['state' => 'ready', 'rid' => 13], live_classes::choose(10000, 20000, $inside, 30000));
        // Only other days have recordings: nothing to watch for this class.
        $none = live_classes::in_window([$rec(16, 2, 20000 + 86400)], 10000, 20000);
        $this->assertSame('none', live_classes::choose(10000, 20000, $none, 30000)['state']);
    }

    public function test_table_script_allow_list(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $start = time() - 200000;
        $mod = $gen->create_module('bigbluebuttonbn', ['course' => $course->id, 'type' => 0,
            'openingtime' => $start, 'closingtime' => $start + 3600]);
        $cm = get_coursemodule_from_instance('bigbluebuttonbn', $mod->id);
        $own = $DB->insert_record('bigbluebuttonbn_recordings', (object) ['courseid' => $course->id,
            'bigbluebuttonbnid' => $mod->id, 'recordingid' => 'a', 'timecreated' => $start + 60]);
        $other = $DB->insert_record('bigbluebuttonbn_recordings', (object) ['courseid' => $course->id,
            'bigbluebuttonbnid' => $mod->id, 'recordingid' => 'b', 'timecreated' => $start + 86400]);
        $PAGE->set_cm($cm, $course);
        $student = $gen->create_and_enrol($course);
        $this->setUser($student);
        $script = live_classes::table_script($PAGE);
        $this->assertStringContainsString('"allow":[' . $own . ']', $script);
        $this->assertStringContainsString('"teacher":false', $script);
        $this->assertStringNotContainsString((string) $other . ']', $script);
        $this->setAdminUser();
        $this->assertStringContainsString('"teacher":true', live_classes::table_script($PAGE));
        // No page: no filtering.
        $this->assertStringContainsString('"allow":null', live_classes::table_script());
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
        // Teachers keep core's table renamed; learners get their own list, so the script leaves the rows alone.
        $this->assertStringContainsString('"rows":true', live_classes::view_script($PAGE));
        // Still running: nothing changes.
        $this->assertSame('', live_classes::view_script($PAGE, $start + 60));
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $this->assertStringContainsString('"rows":false', live_classes::view_script($PAGE));
    }

    public function test_page_scripts_and_schedule_line(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $start = gmmktime(15, 0, 0, 12, 14, 2026);
        $mod = $gen->create_module('bigbluebuttonbn', ['course' => $course->id, 'type' => 0,
            'openingtime' => $start, 'closingtime' => $start + 4800]);
        $cm = get_coursemodule_from_instance('bigbluebuttonbn', $mod->id);
        $PAGE->set_cm($cm, $course);
        $this->setTimezone('UTC');
        set_config('earlyopen', 0, 'bbbext_hikmah');
        $room = (object) ['openingtime' => $start, 'closingtime' => $start + 4800];
        $this->assertSame('Mon 14 Dec 2026 · 3:00 PM–4:20 PM', live_classes::schedule_line($room));
        $room->closingtime = 0;
        $this->assertSame('Mon 14 Dec 2026 · 3:00 PM', live_classes::schedule_line($room));
        $intro = live_classes::intro_script();
        $this->assertStringContainsString('The recording appears here a few hours after the class.', $intro);
        $this->assertStringContainsString('live here on', $intro);
        // Teachers: no learner list (core's table stays).
        $this->assertSame('', live_classes::learner_list($PAGE));
    }

    public function test_session_numbers(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $other = $gen->create_course();
        $make = function ($c, int $open) use ($gen) {
            $mod = $gen->create_module('bigbluebuttonbn', ['course' => $c->id, 'type' => 0, 'openingtime' => $open,
                'closingtime' => $open > 0 ? $open + 3600 : 0]);
            return (int) $mod->cmid;
        };
        $late = $make($course, 3000000);
        $early = $make($course, 1000000);
        $tie1 = $make($course, 2000000);
        $tie2 = $make($course, 2000000);
        $none = $make($course, 0);
        $elsewhere = $make($other, 9000000);
        $this->assertSame([$early => 1, $tie1 => 2, $tie2 => 3, $late => 4], live_classes::session_numbers($course->id));
        $this->assertSame(1, live_classes::session_number($course->id, $early));
        $this->assertNull(live_classes::session_number($course->id, $none));
        $this->assertSame(1, live_classes::session_number($other->id, $elsewhere));
        $this->assertSame('Session 2', live_classes::session_label(2));
        $this->assertSame('Session 2 · Class recording', live_classes::session_label(2, 'Class recording'));
        $this->assertSame(
            'Session 3 – Mon 14 Dec 2026',
            live_classes::recording_name('Live class', gmmktime(9, 0, 0, 12, 14, 2026), 3)
        );
    }
}
