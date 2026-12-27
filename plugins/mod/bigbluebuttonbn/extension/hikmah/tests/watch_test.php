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

namespace bbbext_hikmah;

use bbbext_hikmah\local\watch;
use bbbext_hikmah\privacy\provider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

/**
 * Tests for what a learner has watched, and the completion rule built on it.
 *
 * @package    bbbext_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \bbbext_hikmah\local\watch
 * @covers     \bbbext_hikmah\bigbluebuttonbn\custom_completion_addons
 * @covers     \bbbext_hikmah\privacy\provider
 */
final class watch_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \stdClass Live class with the rule on. */
    private $room;
    /** @var \stdClass */
    private $learner;

    /**
     * A course with one live class that uses the rule, and a learner.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['enablecompletion' => 1]);
        $this->room = $generator->create_module('bigbluebuttonbn', ['course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC]);
        $this->learner = $generator->create_and_enrol($this->course, 'student');
        watch::set_enabled((int) $this->room->id, true);
        rebuild_course_cache($this->course->id, true);
    }

    /**
     * Pretend the recording was opened this many seconds ago.
     *
     * @param int $seconds
     */
    private function opened_ago(int $seconds): void {
        global $DB;
        $DB->set_field(watch::TABLE, 'timeopened', time() - $seconds, ['userid' => $this->learner->id]);
    }

    /**
     * The learner's completion state of the live class.
     *
     * @return int
     */
    private function state(): int {
        $cm = get_fast_modinfo($this->course)->get_cm($this->room->cmid);
        return (int) (new \completion_info($this->course))->get_data($cm, false, $this->learner->id)->completionstate;
    }

    public function test_merge(): void {
        $this->assertSame([[0, 20], [40, 60]], watch::merge([[40, 55.2], [0, 10], [10.4, 20], [50, 99]], 60));
        $this->assertSame([], watch::merge([[30, 30], [50, 40], [200, 300]], 60));
        $this->assertSame(40, watch::seconds([[0, 20], [40, 60]]));
    }

    public function test_watching_completes_the_class(): void {
        $bbbid = (int) $this->room->id;
        $userid = (int) $this->learner->id;
        watch::open($bbbid, $userid, 7, 1000, 1000);
        $this->opened_ago(600);
        $this->assertSame(['percent' => 50, 'watched' => false], watch::save($bbbid, $userid, 7, [[0, 500]], 500));
        $this->assertSame(COMPLETION_INCOMPLETE, $this->state());

        // Another day: carries on, and what was watched before is kept.
        $row = watch::open($bbbid, $userid, 7, 1000, 1000);
        $this->assertSame(500, (int) $row->position);
        $this->opened_ago(300);
        $this->assertSame(['percent' => 90, 'watched' => true], watch::save($bbbid, $userid, 7, [[500, 900]], 900));
        $this->assertSame(COMPLETION_COMPLETE, $this->state());
    }

    public function test_more_than_the_time_allows_is_ignored(): void {
        $bbbid = (int) $this->room->id;
        $userid = (int) $this->learner->id;
        watch::open($bbbid, $userid, 7, 1000, 1000);
        $this->opened_ago(60);
        $this->assertSame(['percent' => 0, 'watched' => false], watch::save($bbbid, $userid, 7, [[0, 1000]], 1000));
        $this->assertSame(['percent' => 12, 'watched' => false], watch::save($bbbid, $userid, 7, [[0, 120]], 120));
        $this->assertSame(COMPLETION_INCOMPLETE, $this->state());
    }

    public function test_a_class_in_two_recordings_needs_both(): void {
        $bbbid = (int) $this->room->id;
        $userid = (int) $this->learner->id;
        watch::open($bbbid, $userid, 7, 500, 1000);
        $this->opened_ago(500);
        $this->assertSame(['percent' => 50, 'watched' => false], watch::save($bbbid, $userid, 7, [[0, 500]], 0));
        watch::open($bbbid, $userid, 8, 500, 1000);
        $this->opened_ago(500);
        $this->assertSame(['percent' => 100, 'watched' => true], watch::save($bbbid, $userid, 8, [[0, 500]], 0));
    }

    public function test_saving_needs_an_opened_recording(): void {
        $this->expectException(\dml_missing_record_exception::class);
        watch::save((int) $this->room->id, (int) $this->learner->id, 7, [[0, 10]], 10);
    }

    public function test_privacy_and_deletion(): void {
        global $DB;
        $bbbid = (int) $this->room->id;
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        watch::open($bbbid, (int) $this->learner->id, 7, 1000, 1000);
        watch::open($bbbid, (int) $other->id, 7, 1000, 1000);

        $context = \context_module::instance($this->room->cmid);
        $contexts = provider::get_contexts_for_userid((int) $this->learner->id);
        $this->assertEquals([$context->id], $contexts->get_contextids());
        provider::delete_data_for_user(new \core_privacy\local\request\approved_contextlist(
            $this->learner,
            'bbbext_hikmah',
            [$context->id]
        ));
        $this->assertSame([(int) $other->id], array_map('intval', $DB->get_fieldset(watch::TABLE, 'userid', [])));

        course_delete_module($this->room->cmid);
        $this->assertSame(0, $DB->count_records(watch::TABLE));
    }
}
