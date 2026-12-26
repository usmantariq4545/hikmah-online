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

namespace paygw_hikmahtransfer;

/**
 * Free places in a paid course: join free, pay later in the same course, one enrolment at the end.
 *
 * @package    paygw_hikmahtransfer
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_hikmahtransfer\freeplace
 */
final class freeplace_test extends \advanced_testcase {
    /** @var \stdClass Paid course with free places. */
    private $course;
    /** @var int Fee enrolment instance id. */
    private $feeid;
    /** @var \stdClass Full-course group. */
    private $group;
    /** @var \stdClass Learner on a free place. */
    private $learner;

    /**
     * A course with a fee, open self enrolment, the full-course group and one learner on a free place.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();

        $account = \core_payment\helper::save_payment_account((object) ['name' => 'Hikmah', 'idnumber' => '',
            'contextid' => \context_system::instance()->id]);
        \core_payment\helper::save_payment_gateway((object) ['accountid' => $account->get('id'),
            'gateway' => 'hikmahtransfer', 'enabled' => 1,
            'config' => json_encode(['banktitle' => 'Hikmah', 'bankiban' => 'PK00TEST'])]);
        set_config('enrol_plugins_enabled', 'manual,self,fee');

        $this->course = $gen->create_course();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $this->feeid = (int) enrol_get_plugin('fee')->add_instance($this->course, ['status' => ENROL_INSTANCE_ENABLED,
            'cost' => 4000, 'currency' => 'PKR', 'customint1' => $account->get('id'), 'roleid' => $roleid]);
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $this->course->id, 'enrol' => 'self']);
        $this->group = $gen->create_group(['courseid' => $this->course->id, 'idnumber' => freeplace::GROUP]);

        $this->learner = $gen->create_user();
        $gen->enrol_user($this->learner->id, $this->course->id, 'student', 'self');
    }

    /**
     * The enrolment methods a user has in the course.
     *
     * @param int $userid
     * @return string[]
     */
    private function methods(int $userid): array {
        global $DB;
        return array_values($DB->get_fieldset_sql(
            'SELECT e.enrol FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = ? AND ue.userid = ? ORDER BY e.enrol',
            [$this->course->id, $userid]
        ));
    }

    /**
     * A learner on a free place may pay; without the full-course group a self-enrolled learner may not.
     */
    public function test_free_place_may_pay(): void {
        $courseid = (int) $this->course->id;
        $userid = (int) $this->learner->id;
        $this->assertTrue(freeplace::has($courseid, $userid));
        $this->assertFalse(request::already_enrolled('enrol_fee', 'fee', $this->feeid, $userid));

        groups_delete_group($this->group->id);
        $this->assertFalse(freeplace::has($courseid, $userid));
        $this->assertTrue(request::already_enrolled('enrol_fee', 'fee', $this->feeid, $userid));
    }

    /**
     * Paying gives the full course and replaces the free place, so there is one enrolment with the student role.
     */
    public function test_paying_unlocks_the_full_course(): void {
        global $DB;
        $userid = (int) $this->learner->id;
        $this->setAdminUser();
        $request = request::get_or_create_draft('enrol_fee', 'fee', $this->feeid, $userid);
        $DB->set_field(request::TABLE, 'status', request::STATUS_PENDING, ['id' => $request->id]);

        $this->assertTrue(request::approve((int) $request->id, (int) get_admin()->id));

        $this->assertTrue(groups_is_member($this->group->id, $userid));
        $this->assertSame(['fee'], $this->methods($userid));
        $context = \context_course::instance($this->course->id);
        $this->assertTrue(is_enrolled($context, $userid, '', true));
        $this->assertCount(1, get_user_roles($context, $userid, false));
        $this->assertFalse(freeplace::has((int) $this->course->id, $userid));
        $this->assertTrue(request::already_enrolled('enrol_fee', 'fee', $this->feeid, $userid));
    }

    /**
     * Staff can give the full course by hand: by enrolling the learner, or by adding them to the group.
     */
    public function test_staff_can_give_the_full_course(): void {
        $gen = $this->getDataGenerator();
        $gen->enrol_user($this->learner->id, $this->course->id, 'student', 'manual');
        $this->assertTrue(groups_is_member($this->group->id, $this->learner->id));
        $this->assertSame(['manual'], $this->methods((int) $this->learner->id));

        $other = $gen->create_user();
        $gen->enrol_user($other->id, $this->course->id, 'student', 'self');
        $gen->create_group_member(['groupid' => $this->group->id, 'userid' => $other->id]);
        $this->assertFalse(freeplace::has((int) $this->course->id, (int) $other->id));
        $this->assertSame(['self'], $this->methods((int) $other->id));
    }

    /**
     * A suspended full enrolment closes the paid classes again; an active one opens them.
     */
    public function test_suspended_enrolment_leaves_the_group(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->assertTrue(groups_is_member($this->group->id, $user->id));
        $instance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($instance, $user->id, ENROL_USER_SUSPENDED);
        $this->assertFalse(groups_is_member($this->group->id, $user->id));
        enrol_get_plugin('manual')->update_user_enrol($instance, $user->id, ENROL_USER_ACTIVE);
        $this->assertTrue(groups_is_member($this->group->id, $user->id));
    }

    /**
     * A course without the group is left alone.
     */
    public function test_other_courses_are_unchanged(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $user = $gen->create_and_enrol($course, 'student');
        $this->assertNull(freeplace::group((int) $course->id));
        $this->assertFalse(freeplace::has((int) $course->id, (int) $user->id));
        $this->assertTrue(is_enrolled(\context_course::instance($course->id), $user, '', true));
    }
}
