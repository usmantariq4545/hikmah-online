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

/**
 * Behat steps for factor_hikmahemail.
 *
 * @package    factor_hikmahemail
 * @category   test
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: Behat does not use namespaces. Path: public/admin/tool/mfa/factor/hikmahemail/tests/behat -> public/lib/behat.
require_once(__DIR__ . '/../../../../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps that set up and check emailed sign-in codes directly in the database.
 *
 * @package    factor_hikmahemail
 * @category   test
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_factor_hikmahemail extends behat_base {
    /**
     * Keyed hash of a code, as the plugin stores it.
     *
     * @param int $userid
     * @param string $code
     * @return string
     */
    private function code_hash(int $userid, string $code): string {
        return hash_hmac('sha256', $userid . ':' . $code, get_site_identifier());
    }

    /**
     * Set the stored code for a user.
     *
     * @Given /^the emailed sign-in code for "(?P<username_string>(?:[^"]|\\")*)" is "(?P<code_string>(?:[^"]|\\")*)"$/
     * @param string $username
     * @param string $code
     */
    public function the_emailed_sign_in_code_for_is(string $username, string $code): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $hash = $this->code_hash($userid, $code);
        $row = $DB->get_record('factor_hikmahemail', ['userid' => $userid]);
        if ($row) {
            $DB->update_record('factor_hikmahemail', (object) [
                'id' => $row->id,
                'codehash' => $hash,
                'timeissued' => time(),
            ]);
        } else {
            $DB->insert_record('factor_hikmahemail', (object) [
                'userid' => $userid,
                'codehash' => $hash,
                'timeissued' => time(),
                'sendcount' => 1,
                'windowstart' => time(),
            ]);
        }
    }

    /**
     * Make the resend wait over, keeping the send count.
     *
     * @Given /^the resend wait for "(?P<username_string>(?:[^"]|\\")*)" has passed$/
     * @param string $username
     */
    public function the_resend_wait_for_has_passed(string $username): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $DB->set_field('factor_hikmahemail', 'timeissued', time() - 301, ['userid' => $userid]);
    }

    /**
     * The stored code is a different, non-empty one.
     *
     * @Then /^the emailed sign-in code for "(?P<username_string>(?:[^"]|\\")*)" is no longer "(?P<code_string>(?:[^"]|\\")*)"$/
     * @param string $username
     * @param string $code
     */
    public function the_emailed_sign_in_code_for_is_no_longer(string $username, string $code): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $stored = $DB->get_field('factor_hikmahemail', 'codehash', ['userid' => $userid]);
        if (empty($stored) || hash_equals($stored, $this->code_hash($userid, $code))) {
            throw new ExpectationException("The stored code for $username is still $code (or empty).", $this->getSession());
        }
    }
}
