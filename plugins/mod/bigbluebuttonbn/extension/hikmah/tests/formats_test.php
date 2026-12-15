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

use bbbext_hikmah\local\formats;

/**
 * Tests for the recording formats learners see.
 *
 * @package    bbbext_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \bbbext_hikmah\local\formats
 */
final class formats_test extends \advanced_testcase {
    public function test_parse_and_encode(): void {
        $this->assertSame([], formats::parse(null));
        $this->assertSame([], formats::parse(''));
        $this->assertSame(['podcast', 'quiz'], formats::parse('quiz, Podcast,bogus,quiz'));
        $this->assertSame('podcast,quiz', formats::encode(['quiz', 'podcast', 'video']));
        $this->assertSame('', formats::encode([]));
    }

    public function test_learner_may(): void {
        $this->assertTrue(formats::learner_may('video', []));
        $this->assertTrue(formats::learner_may('presentation', []));
        $this->assertFalse(formats::learner_may('podcast', []));
        $this->assertFalse(formats::learner_may('notes', ['podcast']));
        $this->assertTrue(formats::learner_may('podcast', ['podcast']));
        $this->assertFalse(formats::learner_may('quiz', ['podcast']));
    }

    public function test_hidden_for_learners(): void {
        $this->assertSame(['podcast', 'summary', 'quiz'], formats::hidden_for_learners([]));
        $this->assertSame(['podcast', 'quiz'], formats::hidden_for_learners(['summary']));
        $this->assertSame([], formats::hidden_for_learners(['quiz', 'summary', 'podcast']));
    }

    public function test_save_and_read_back(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $room = $this->getDataGenerator()->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $this->assertSame([], formats::enabled((int) $room->id));
        formats::save((int) $room->id, ['summary']);
        $this->assertSame(['summary'], formats::enabled((int) $room->id));
        formats::save((int) $room->id, []);
        $this->assertSame([], formats::enabled((int) $room->id));
    }
}
