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


namespace local_hikmahaccess;

/**
 * Tests for the Hikmah profile questions asked at first enrolment, and the confirmation-link redirect.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_hikmahaccess\profilegate
 * @covers     \local_hikmahaccess\hook_callbacks::confirm_redirect_url
 */
final class profilegate_test extends \advanced_testcase {
    /**
     * Creates the seven Hikmah profile fields (not required, as config/settings/040-profile.php leaves them).
     */
    private function create_fields(): void {
        $gen = $this->getDataGenerator();
        foreach (profilegate::FIELDS as $shortname) {
            $datatype = $shortname === 'hkdob' ? 'datetime' : ($shortname === 'hkgender' ? 'menu' : 'text');
            $extra = $datatype === 'menu' ? ['param1' => "Male\nFemale"] : [];
            $gen->create_custom_profile_field(['shortname' => $shortname, 'name' => $shortname, 'datatype' => $datatype,
                'required' => 0] + $extra);
        }
    }

    /**
     * Gives a user answers for the named fields.
     *
     * @param int $userid
     * @param string[] $shortnames
     */
    private function answer(int $userid, array $shortnames): void {
        global $DB;
        foreach ($shortnames as $shortname) {
            $fieldid = $DB->get_field('user_info_field', 'id', ['shortname' => $shortname], MUST_EXIST);
            $data = $shortname === 'hkdob' ? (string) mktime(0, 0, 0, 1, 1, 1990) : ($shortname === 'hkgender' ? 'Male' : 'x');
            $DB->insert_record('user_info_data', ['userid' => $userid, 'fieldid' => $fieldid, 'data' => $data,
                'dataformat' => 0]);
        }
    }

    public function test_missing_fields(): void {
        $this->resetAfterTest();
        $this->create_fields();
        $user = $this->getDataGenerator()->create_user();
        $this->assertSame(profilegate::FIELDS, profilegate::missing_fields((int) $user->id));

        $this->answer((int) $user->id, ['hkgender', 'hkdob', 'hkphone']);
        $this->assertSame(
            ['hkprofession', 'hkorganization', 'hkqualification', 'hkinstitute'],
            profilegate::missing_fields((int) $user->id)
        );

        // A blank text answer and an unset date (0) still count as missing.
        global $DB;
        $DB->set_field('user_info_data', 'data', ' ', ['userid' => $user->id,
            'fieldid' => $DB->get_field('user_info_field', 'id', ['shortname' => 'hkphone'])]);
        $DB->set_field('user_info_data', 'data', '0', ['userid' => $user->id,
            'fieldid' => $DB->get_field('user_info_field', 'id', ['shortname' => 'hkdob'])]);
        $this->assertSame(
            ['hkdob', 'hkphone', 'hkprofession', 'hkorganization', 'hkqualification', 'hkinstitute'],
            profilegate::missing_fields((int) $user->id)
        );

        $this->answer((int) $user->id, ['hkprofession', 'hkorganization', 'hkqualification', 'hkinstitute']);
        $DB->set_field('user_info_data', 'data', 'x', ['userid' => $user->id,
            'fieldid' => $DB->get_field('user_info_field', 'id', ['shortname' => 'hkphone'])]);
        $DB->set_field('user_info_data', 'data', '631152000', ['userid' => $user->id,
            'fieldid' => $DB->get_field('user_info_field', 'id', ['shortname' => 'hkdob'])]);
        $this->assertSame([], profilegate::missing_fields((int) $user->id));
    }

    public function test_guard_decision(): void {
        $this->resetAfterTest();
        $this->create_fields();

        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        $this->assertTrue(profilegate::needs_profile(), 'missing answers: redirect');

        $this->answer((int) $student->id, profilegate::FIELDS);
        $this->assertFalse(profilegate::needs_profile(), 'complete: no redirect');

        $other = $this->getDataGenerator()->create_user();
        $this->setUser($other);
        $this->assertTrue(profilegate::needs_profile());

        $this->setAdminUser();
        $this->assertFalse(profilegate::needs_profile(), 'site admin is never held up');

        $this->setGuestUser();
        $this->assertFalse(profilegate::needs_profile(), 'guest is never held up');

        $this->setUser(0);
        $this->assertFalse(profilegate::needs_profile(), 'not signed in');
    }

    public function test_redirect_if_needed(): void {
        $this->resetAfterTest();
        $this->create_fields();
        $this->setUser($this->getDataGenerator()->create_user());
        try {
            profilegate::redirect_if_needed(new \moodle_url('/enrol/index.php', ['id' => 5]));
            $this->fail('A student with missing answers must be redirected');
        } catch (\moodle_exception $e) {
            // The test harness turns redirect() into an exception that names the target.
            $this->assertStringContainsString('/local/hikmahaccess/completeprofile.php', $e->getMessage() . $e->link);
        }

        $this->setAdminUser();
        profilegate::redirect_if_needed('/enrol/index.php?id=5');
        $this->assertTrue(true, 'an administrator passes straight through');
    }

    public function test_confirm_redirect_url(): void {
        global $CFG;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['username' => 'ayesha@example.com']);
        $dashboard = $CFG->wwwroot . '/my/';
        $this->assertSame($dashboard, hook_callbacks::confirm_redirect_url('secret/ayesha@example.com'));
        $this->assertSame($dashboard, hook_callbacks::confirm_redirect_url('secret/nobody@example.com'));
        $this->assertSame($dashboard, hook_callbacks::confirm_redirect_url('garbage'));

        set_user_preference('auth_email_wantsurl', $CFG->wwwroot . '/enrol/index.php?id=7', $user);
        $this->assertSame(
            $CFG->wwwroot . '/enrol/index.php?id=7',
            hook_callbacks::confirm_redirect_url('secret/ayesha@example.com')
        );
        set_user_preference('auth_email_wantsurl', 'https://evil.example/x', $user);
        $this->assertSame($dashboard, hook_callbacks::confirm_redirect_url('secret/ayesha@example.com'));
    }
}
