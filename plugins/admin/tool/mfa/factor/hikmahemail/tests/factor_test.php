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

namespace factor_hikmahemail;

use factor_hikmahemail\local\codes;
use tool_mfa\plugininfo\factor as factorinfo;

/**
 * Tests for the emailed code factor.
 *
 * @package    factor_hikmahemail
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \factor_hikmahemail\factor
 */
final class factor_test extends \advanced_testcase {
    /** @var \stdClass The signed-in user. */
    private $user;

    /**
     * Enable MFA and the factor, and sign in a user.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enabled', 1, 'tool_mfa');
        set_config('enabled', 1, 'factor_hikmahemail');
        set_config('lockout', 3, 'tool_mfa');
        $this->user = $this->getDataGenerator()->create_user();
        $this->setUser($this->user);
    }

    /**
     * The factor object.
     *
     * @return factor
     */
    private function get_factor(): factor {
        return factorinfo::get_factor('hikmahemail');
    }

    /**
     * Pick the code out of a sent email.
     *
     * @param \stdClass $message
     * @return string
     */
    private function code_from(\stdClass $message): string {
        $this->assertSame(1, preg_match('/\b\d{6}\b/', $message->body, $matches));
        return $matches[0];
    }

    /**
     * Sending emails one code with no link or secret and logs a clean event.
     */
    public function test_send_code(): void {
        $sink = $this->redirectEmails();
        $eventsink = $this->redirectEvents();
        $factor = $this->get_factor();

        $this->assertSame(factor::SENT, $factor->send_code(false));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $code = $this->code_from($messages[0]);
        $this->assertStringNotContainsString('secret=', $messages[0]->body);
        preg_match_all('~https?://\S+~', $messages[0]->body, $urls);
        foreach ($urls[0] as $url) {
            $this->assertStringNotContainsString($code, $url);
        }

        $events = array_values(array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof event\code_sent;
        }));
        $this->assertCount(1, $events);
        $json = json_encode($events[0]->get_data());
        $this->assertStringNotContainsString($code, $json);
        $this->assertStringNotContainsString($this->user->email, $json);
        $this->assertFalse($events[0]->other['resend']);

        // An immediate resend is too soon and sends nothing.
        $sink->clear();
        $this->assertSame(factor::WAIT, $factor->send_code(true));
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * Wrong and right codes in the login form.
     */
    public function test_login_form_validation(): void {
        $sink = $this->redirectEmails();
        $factor = $this->get_factor();
        $factor->send_code(false);
        $code = $this->code_from($sink->get_messages()[0]);
        $wrong = $code === '000000' ? '000001' : '000000';

        $eventsink = $this->redirectEvents();
        $errors = $factor->login_form_validation(['verificationcode' => $wrong]);
        $this->assertArrayHasKey('verificationcode', $errors);
        $rejected = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof event\code_rejected;
        });
        $this->assertCount(1, $rejected);

        $this->assertSame([], $factor->login_form_validation(['verificationcode' => $code]));
    }

    /**
     * Wrong codes lock the factor, and the lock is logged once.
     */
    public function test_lockout(): void {
        $factor = $this->get_factor();
        $factor->get_all_user_factors($this->user);
        $eventsink = $this->redirectEvents();
        for ($i = 0; $i < 3; $i++) {
            $factor->increment_lock_counter();
        }
        $this->assertSame(factorinfo::STATE_LOCKED, $factor->get_state());
        $locked = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof event\factor_locked;
        });
        $this->assertCount(1, $locked);
    }

    /**
     * Removing the factor for a user clears the code row.
     */
    public function test_delete_factor_for_user_clears_codes(): void {
        $this->redirectEmails();
        $factor = $this->get_factor();
        $factor->send_code(false);
        $this->assertNotNull(codes::get($this->user->id));
        $factor->delete_factor_for_user($this->user);
        $this->assertNull(codes::get($this->user->id));
    }
}
