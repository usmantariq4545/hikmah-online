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
 * Hook callbacks.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /** @var string[] Pages with a profile form that has the date of birth (blank values are dropped, see below). */
    const DOB_SCRIPTS = ['/user/edit.php', '/user/editadvanced.php', '/local/hikmahaccess/completeprofile.php'];

    /** @var string[] Enrolment entry points: the Hikmah profile questions come first (profilegate). */
    const ENROL_SCRIPTS = ['/enrol/index.php', '/payment/gateway/hikmahtransfer/pay.php'];

    /**
     * Sign-up opens straight on the form: agreement to the site policies is one required checkbox on it
     * (lib.php), so the policy tool's separate reading and consent pages are skipped. The tool still
     * records a versioned acceptance of every compulsory policy when the account is created.
     *
     * @param \core\hook\after_config $hook
     */
    public static function after_config(\core\hook\after_config $hook): void {
        global $CFG, $SCRIPT;
        // Date of birth left on "Day / Month / Year" (theme_hikmah blankdates): drop it, so the profile form's
        // own "Required" check rejects it instead of saving a made-up date.
        $dob = $_POST['profile_field_hkdob'] ?? null;
        if (
            is_array($dob) && in_array($SCRIPT ?? '', self::DOB_SCRIPTS, true)
                && in_array('', [$dob['day'] ?? '', $dob['month'] ?? '', $dob['year'] ?? ''], true)
        ) {
            unset($_POST['profile_field_hkdob']);
        }
        // First enrolment (owner, 2026-12-09): a student who has not answered the Hikmah profile questions yet answers
        // them first, then comes back to the enrolment page (also reached from the catalog and course pages, which
        // link here).
        if (!CLI_SCRIPT && in_array($SCRIPT ?? '', self::ENROL_SCRIPTS, true) && isloggedin()) {
            $keep = [];
            foreach (['id', 'component', 'paymentarea', 'itemid'] as $name) {
                if (isset($_GET[$name]) && is_string($_GET[$name])) {
                    $keep[$name] = clean_param($_GET[$name], PARAM_ALPHANUMEXT);
                }
            }
            profilegate::redirect_if_needed(new \moodle_url($SCRIPT, $keep));
        }
        // After the email link confirms the account the person is signed in: straight to where they were going (or
        // the dashboard), without Moodle's "Thanks, registration confirmed" page and its button.
        if (
            !CLI_SCRIPT && ($SCRIPT ?? '') === '/login/confirm.php' && is_string($_GET['data'] ?? null)
                && empty($_GET['redirect']) && empty($_POST['redirect'])
        ) {
            $_GET['redirect'] = self::confirm_redirect_url($_GET['data']);
        }
        // The sign-up form asks for the email once and has no username box (lib.php): fill both from the email.
        if (!CLI_SCRIPT && ($SCRIPT ?? '') === '/login/signup.php' && is_string($_POST['email'] ?? null)) {
            $_POST['email2'] = trim($_POST['email']);
            $_POST['username'] = self::signup_username($_POST['email2']);
        }
        if (
            during_initial_install() || CLI_SCRIPT || ($SCRIPT ?? '') !== '/login/signup.php' || isloggedin()
                || ($CFG->sitepolicyhandler ?? '') !== 'tool_policy'
        ) {
            return;
        }
        try {
            \cache::make('core', 'presignup')->set('tool_policy_userpolicyagreed', 1);
        } catch (\Throwable $e) {
            // Never break a page over this: the policy tool then simply shows its own pages first.
            debugging('Hikmah sign-up: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Where the confirmation link (login/confirm.php?data=secret/username) sends the person once they are confirmed
     * and signed in: the page they were heading to when they signed up (auth_email keeps it), else the dashboard.
     *
     * @param string $data the link's "data" parameter, secret/username
     * @return string a local URL
     */
    public static function confirm_redirect_url(string $data): string {
        global $CFG, $DB;
        $parts = explode('/', $data, 2);
        if (count($parts) === 2) {
            $userid = $DB->get_field('user', 'id', [
                'username' => $parts[1], 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0,
            ]);
            $wants = $userid ? (string) get_user_preferences('auth_email_wantsurl', '', $userid) : '';
            $wants = clean_param($wants, PARAM_LOCALURL);
            if ($wants !== '') {
                return $wants;
            }
        }
        return $CFG->wwwroot . '/my/';
    }

    /**
     * A free username made from an email address: lower case, only the characters Moodle allows, and "-2", "-3" ...
     * added when it is taken. People sign in with their email address, so they never need to know it.
     *
     * @param string $email
     * @return string
     */
    public static function signup_username(string $email): string {
        global $CFG, $DB;
        $base = \core_user::clean_field(\core_text::strtolower(trim($email)), 'username');
        $username = $base;
        $suffix = 2;
        while ($base !== '' && $DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id])) {
            $username = $base . '-' . $suffix++;
        }
        return $username;
    }
}
