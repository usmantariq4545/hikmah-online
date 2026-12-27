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

use theme_hikmah\local\course_items;
use theme_hikmah\local\dashboard;
use theme_hikmah\local\footer;

/**
 * What students read on the class list, the dashboard and the footer.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\course_items
 * @covers     \theme_hikmah\local\dashboard
 * @covers     \theme_hikmah\local\footer
 */
final class student_pages_test extends \advanced_testcase {
    /**
     * An open class has its number in its title only; a locked class keeps the line, its title is just "Live class".
     * The dashboard names the class instead of Moodle's "Live class is scheduled for".
     */
    public function test_session_label(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enableavailability', 1);
        $PAGE->set_url('/my/');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $class = fn(int $days, array $extra = []): int => (int) $gen->create_module('bigbluebuttonbn', $extra + [
            'course' => $course->id, 'type' => 0, 'name' => 'Live class',
            'openingtime' => time() + $days * DAYSECS, 'closingtime' => time() + $days * DAYSECS + HOURSECS,
        ])->cmid;
        $open = $class(1);
        $locked = $class(2, ['availability' => json_encode(['op' => '&', 'showc' => [true],
            'c' => [['type' => 'date', 'd' => '>=', 't' => time() + YEARSECS]]])]);

        $this->setUser($student);
        $items = course_items::export($course)['items'];
        $this->assertArrayNotHasKey($open, $items);
        $this->assertSame('Session 2', $items[$locked]);
        $this->assertSame(['Session 1'], array_column(dashboard::export()['events'], 'name'));
    }

    /**
     * The footer offers "Log In" to visitors only.
     */
    public function test_footer_login_link(): void {
        $this->resetAfterTest();
        $labels = static fn(): array => array_merge(...array_map(
            static fn(array $group): array => array_column($group['links'], 'label'),
            footer::links()
        ));
        $this->assertContains('Log In', $labels());
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertNotContains('Log In', $labels());
        $this->assertContains('Contact Us', $labels());
    }
}
