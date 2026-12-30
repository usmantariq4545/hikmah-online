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
 * Tests for the username made from the email address at sign-up.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_hikmahaccess\hook_callbacks::signup_username
 */
final class signup_test extends \advanced_testcase {
    public function test_signup_username(): void {
        $this->resetAfterTest();
        $this->assertSame('ayesha.k@example.com', hook_callbacks::signup_username(' Ayesha.K@Example.com '));
        $this->assertSame('ali1@example.com', hook_callbacks::signup_username('ali+1@example.com'));

        $this->getDataGenerator()->create_user(['username' => 'sana@example.com']);
        $this->getDataGenerator()->create_user(['username' => 'sana@example.com-2']);
        $this->assertSame('sana@example.com-3', hook_callbacks::signup_username('sana@example.com'));
        $this->assertSame('', hook_callbacks::signup_username(''));
    }

    /**
     * Google sign-up after ticking the agreement box records the acceptances; without the cookie it does not.
     *
     * @covers \local_hikmahaccess\observer::user_created
     */
    public function test_google_signup_records_policy_acceptance(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->sitepolicyhandler = 'tool_policy';
        $policy = \tool_policy\api::form_policydoc_add((object) [
            'name' => 'Terms', 'type' => \tool_policy\policy_version::TYPE_SITE,
            'audience' => \tool_policy\policy_version::AUDIENCE_ALL, 'archived' => 0, 'revision' => '1',
            'summary_editor' => ['text' => 's', 'format' => FORMAT_HTML],
            'content_editor' => ['text' => 'c', 'format' => FORMAT_HTML],
            'agreementstyle' => \tool_policy\policy_version::AGREEMENTSTYLE_CONSENTPAGE,
            'optional' => \tool_policy\policy_version::AGREEMENT_COMPULSORY,
        ]);
        \tool_policy\api::make_current($policy->get('id'));
        $this->setUser();

        $without = $this->getDataGenerator()->create_user(['auth' => 'oauth2']);
        $this->assertSame(0, $DB->count_records('tool_policy_acceptances', ['userid' => $without->id]));

        // A forged or left-over browser cookie no longer counts.
        $_COOKIE['hk_agreed'] = '1';
        $cookie = $this->getDataGenerator()->create_user(['auth' => 'oauth2']);
        $this->assertSame(0, $DB->count_records('tool_policy_acceptances', ['userid' => $cookie->id]));
        unset($_COOKIE['hk_agreed']);

        observer::remember_agreement();
        $with = $this->getDataGenerator()->create_user(['auth' => 'oauth2']);
        $this->assertSame(1, $DB->count_records('tool_policy_acceptances', ['userid' => $with->id, 'status' => 1]));

        // One account per tick: the next account in the same session must agree for itself.
        $second = $this->getDataGenerator()->create_user(['auth' => 'oauth2']);
        $this->assertSame(0, $DB->count_records('tool_policy_acceptances', ['userid' => $second->id]));

        // A tick older than ten minutes has expired.
        global $SESSION;
        $SESSION->local_hikmahaccess_agreed = time() - observer::AGREEMENT_TTL - 1;
        $late = $this->getDataGenerator()->create_user(['auth' => 'oauth2']);
        $this->assertSame(0, $DB->count_records('tool_policy_acceptances', ['userid' => $late->id]));

        // A manual (email) account is never accepted on its behalf.
        observer::remember_agreement();
        $manual = $this->getDataGenerator()->create_user(['auth' => 'manual']);
        $this->assertSame(0, $DB->count_records('tool_policy_acceptances', ['userid' => $manual->id]));
    }

    /**
     * The news answer given before Continue with Google goes to that one account; no answer stays open.
     *
     * @covers \local_hikmahaccess\observer::user_created
     */
    public function test_google_signup_keeps_news_answer(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $gen->create_custom_profile_field(['shortname' => news::FIELD, 'name' => 'News', 'datatype' => 'checkbox']);
        foreach ([true, false, null] as $answer) {
            observer::remember_agreement($answer);
            $user = $gen->create_user(['auth' => 'oauth2']);
            $this->assertSame($answer, news::choice((int) $user->id));
            $next = $gen->create_user(['auth' => 'oauth2']);
            $this->assertNull(news::choice((int) $next->id));
        }
    }

    /**
     * The sign-up form needs a Yes or a No to the news question; both are fine.
     *
     * @covers ::local_hikmahaccess_validate_extend_signup_form
     */
    public function test_signup_needs_news_answer(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/hikmahaccess/lib.php');
        $this->resetAfterTest();
        $data = ['hkagree' => 1, 'password' => 'a', 'hkpassword2' => 'a'];
        $this->assertSame([], local_hikmahaccess_validate_extend_signup_form($data));
        $this->getDataGenerator()->create_custom_profile_field(
            ['shortname' => news::FIELD, 'name' => 'News', 'datatype' => 'checkbox']
        );
        $this->assertSame(['hknews'], array_keys(local_hikmahaccess_validate_extend_signup_form($data)));
        foreach ([0, 1] as $answer) {
            $sent = $data + ['profile_field_' . news::FIELD => $answer];
            $this->assertSame([], local_hikmahaccess_validate_extend_signup_form($sent));
        }
    }

    /**
     * Neither Yes nor No is chosen before the visitor chooses.
     *
     * @covers ::local_hikmahaccess_extend_signup_form
     */
    public function test_signup_news_starts_open(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/login/signup_form.php');
        $this->resetAfterTest();
        $CFG->registerauth = 'email';
        $PAGE->set_url('/login/signup.php');
        $this->getDataGenerator()->create_custom_profile_field(
            ['shortname' => news::FIELD, 'name' => 'News', 'datatype' => 'checkbox']
        );
        $html = (new \login_signup_form(null, null, 'post', '', ['autocomplete' => 'on']))->render();
        preg_match_all('/<input type="radio"[^>]*name="profile_field_' . news::FIELD . '"[^>]*>/', $html, $radios);
        $this->assertCount(2, $radios[0]);
        $this->assertStringNotContainsString('checked', implode('', $radios[0]));
    }
}
