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

/**
 * The enrol buttons of a paid course that also has free places (a free masterclass).
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\course_detail::action
 */
final class freeplace_action_test extends \advanced_testcase {
    /**
     * Enrolment information as catalog::get_enrol_info() gives it.
     *
     * @param string $free state of the free places, '' for a course without them
     * @return \stdClass
     */
    private function enrol(string $free): \stdClass {
        return (object) ['type' => 'paid', 'instance' => (object) ['id' => 1], 'cost' => 4000.0, 'currency' => 'PKR',
            'state' => 'open', 'opens' => 0, 'closes' => 0,
            'free' => $free === '' ? null : (object) ['type' => 'free', 'state' => $free]];
    }

    public function test_visitor_chooses_between_free_and_full(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $action = course_detail::action($course, $this->enrol('open'), 0);
        $this->assertSame('login', $action['kind']);
        $this->assertFalse($action['post']);
        $this->assertSame(get_string('cta_joinfree', 'theme_hikmah'), $action['label']);
        $this->assertSame(get_string('cta_fullcourse', 'theme_hikmah'), $action['second']['label']);
    }

    public function test_learner_joins_free_with_one_click_or_pays(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $action = course_detail::action($course, $this->enrol('open'), (int) $user->id);
        $this->assertSame('free', $action['kind']);
        $this->assertTrue($action['post']);
        $this->assertSame('pay', $action['second']['kind']);
        $this->assertFalse($action['second']['post']);

        // The masterclass is over: only the full course is left. A course without free places never had a choice.
        foreach (['ended', ''] as $state) {
            $action = course_detail::action($course, $this->enrol($state), (int) $user->id);
            $this->assertSame('pay', $action['kind']);
            $this->assertFalse($action['second']);
        }
    }
}
