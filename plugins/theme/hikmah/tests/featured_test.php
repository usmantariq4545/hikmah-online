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

    public function test_dates_and_times(): void {
        $dec1 = gmmktime(15, 0, 0, 12, 1, 2026);
        $dec3 = gmmktime(15, 0, 0, 12, 3, 2026);
        $this->assertSame("1\u{2013}3 Dec 2026", featured::date_range($dec1, $dec3));
        $this->assertSame('1 Dec 2026', featured::date_range($dec1, $dec1));
        $this->assertSame(
            "30 Nov\u{2013}2 Dec 2026",
            featured::date_range(gmmktime(15, 0, 0, 11, 30, 2026), gmmktime(15, 0, 0, 12, 2, 2026))
        );
        // 8:00 to 9:30 PM in Pakistan is 10:00 to 11:30 AM in New York (winter).
        $end = $dec1 + 5400;
        $this->assertSame("8:00\u{2013}9:30 PM", featured::time_range($dec1, $end, 'Asia/Karachi'));
        $this->assertSame("10:00\u{2013}11:30 AM", featured::time_range($dec1, $end, 'America/New_York'));
        $this->assertSame("11:00 AM\u{2013}12:30 PM", featured::time_range($dec1 - 14400, $end - 14400, 'UTC'));
    }

    public function test_pinned_course_wins_if_eligible(): void {
        $courses = [$this->course(1, self::NOW + 10, 1), $this->course(2, self::NOW - 10, 1)];
        $this->assertSame(2, featured::pick($courses, self::NOW, 2));
        // A pinned course that is not open for enrolment (not a candidate) is ignored.
        $this->assertSame(1, featured::pick($courses, self::NOW, 99));
    }

    /**
     * The home box drops Length and Access and labels the start "Starting from".
     *
     * @covers ::box_facts
     */
    public function test_box_facts(): void {
        $facts = [];
        foreach (['fact_mode', 'fact_starts', 'fact_classtime', 'fact_length', 'fact_access'] as $key) {
            $facts[] = ['key' => $key, 'label' => $key, 'value' => 'x', 'istime' => false];
        }
        $box = featured::box_facts($facts);
        $this->assertSame(['fact_mode', 'fact_starts', 'fact_classtime'], array_column($box, 'key'));
        $this->assertSame(get_string('home2_fact_startingfrom', 'theme_hikmah'), $box[1]['label']);
    }
}
