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

use theme_hikmah\local\featured;

/**
 * Tests for the course picked for the home page banner.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\featured
 */
final class featured_test extends \basic_testcase {
    /** @var int Fixed "now" for the tests. */
    private const NOW = 1000000;

    /**
     * Build a candidate.
     *
     * @param int $id
     * @param int $start
     * @param int $created
     * @return array
     */
    private function course(int $id, int $start, int $created): array {
        return ['id' => $id, 'startdate' => $start, 'timecreated' => $created];
    }

    public function test_nothing_to_feature(): void {
        $this->assertNull(featured::pick([], self::NOW));
    }

    public function test_soonest_upcoming_course_wins(): void {
        $picked = featured::pick([
            $this->course(1, self::NOW + 9000, 500),
            $this->course(2, self::NOW + 100, 100),
            $this->course(3, self::NOW - 100, 900),
        ], self::NOW);
        $this->assertSame(2, $picked);
    }

    public function test_latest_created_when_none_upcoming(): void {
        $picked = featured::pick([
            $this->course(1, self::NOW - 9000, 100),
            $this->course(2, self::NOW - 100, 300),
            $this->course(3, 0, 200),
        ], self::NOW);
        $this->assertSame(2, $picked);
    }

    public function test_pinned_course_wins_if_eligible(): void {
        $courses = [$this->course(1, self::NOW + 10, 1), $this->course(2, self::NOW - 10, 1)];
        $this->assertSame(2, featured::pick($courses, self::NOW, 2));
        // A pinned course that is not open for enrolment (not a candidate) is ignored.
        $this->assertSame(1, featured::pick($courses, self::NOW, 99));
    }
}
