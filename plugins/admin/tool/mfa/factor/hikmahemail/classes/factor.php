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
use stdClass;
use tool_mfa\local\factor\object_factor_base;
use tool_mfa\plugininfo\factor as factorinfo;

/**
 * Emailed sign-in code with "Resend code", replacing core factor_email.
 *
 * Differences from core factor_email: codes last 10 minutes and work once; a new code replaces the old one;
 * sending is rate-limited per user (see local\codes); codes are stored hashed and compared in constant time;
 * the email carries no links with the code in them. Wrong guesses use tool_mfa's own lock counter (setting
 * tool_mfa | lockout), so this factor locks after that many wrong codes until two-step sign-in is passed or reset.
 *
 * @package    factor_hikmahemail
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class factor extends object_factor_base {
    /** @var string Factor icon */
    protected $icon = 'fa-envelope';

    /** Result of send_code(): a code was emailed. */
    const SENT = 'sent';
    /** Result of send_code(): too soon after the last code. */
    const WAIT = 'wait';
    /** Result of send_code(): the limit for the window is reached. */
    const LIMIT = 'limit';

    /**
     * Code field plus the "Resend code" button. The first code is sent when the page is first shown.
     *
     * @param \MoodleQuickForm $mform
     * @return \MoodleQuickForm
     */
    public function login_form_definition(\MoodleQuickForm $mform): \MoodleQuickForm {
        global $USER, $PAGE;

        // First visit (or the last code has expired): send a code, within the same rate limit as "Resend code".
        if (!codes::has_live_code($USER->id)) {
            $result = $this->send_code(false);
            if ($result !== self::SENT) {
                \core\notification::warning($this->limit_message($result));
            }
        }

        $mform->addElement(new \tool_mfa\local\form\verification_field());
        $mform->setType('verificationcode', PARAM_ALPHANUM);

        // Resend posts this same form (and its sesskey) to resend.php; the typed code is ignored there.
        $wait = codes::wait_seconds($USER->id);
        $attrs = [
            'type' => 'submit',
            'name' => 'resendcode',
            'value' => 1,
            'class' => 'btn btn-link p-0',
            'id' => 'factor_hikmahemail_resend',
            'formaction' => (new \moodle_url('/admin/tool/mfa/factor/hikmahemail/resend.php'))->out(false),
            'formnovalidate' => 'formnovalidate',
            'data-wait' => $wait,
        ];
        if ($wait > 0) {
            $attrs['disabled'] = 'disabled';
        }
        $button = \html_writer::tag('button', get_string('resend', 'factor_hikmahemail'), $attrs);
        $notetext = $wait > 0 ? $this->wait_text($wait) : '';
        $noteattrs = ['id' => 'factor_hikmahemail_wait', 'aria-live' => 'polite'];
        $note = \html_writer::span($notetext, 'factor_hikmahemail-wait text-muted ms-2', $noteattrs);
        $mform->addElement('html', \html_writer::div($button . $note, 'factor_hikmahemail-resend mb-3'));

        if ($wait > 0 && !codes::at_cap($USER->id)) {
            // Count down and enable the button when the wait is over. Without JavaScript the button stays disabled
            // until the page is reloaded, and resend.php checks the wait again anyway.
            $PAGE->requires->js_amd_inline("
                require(['core/str'], function(Str) {
                    var b = document.getElementById('factor_hikmahemail_resend');
                    var n = document.getElementById('factor_hikmahemail_wait');
                    var left = parseInt(b.dataset.wait, 10);
                    var tick = function() {
                        left--;
                        if (left <= 0) {
                            b.disabled = false;
                            n.textContent = '';
                            return;
                        }
                        Str.get_string('resendwait', 'factor_hikmahemail', left).then(function(s) {
                            n.textContent = s;
                            return s;
                        }).catch(function() {
                            return null;
                        });
                        setTimeout(tick, 1000);
                    };
                    setTimeout(tick, 1000);
                });
            ");
        }
        return $mform;
    }

    /**
     * Check the typed code.
     *
     * @param array $data
     * @return array
     */
    public function login_form_validation(array $data): array {
        global $USER;
        if (codes::verify($USER->id, (string) ($data['verificationcode'] ?? ''))) {
            return [];
        }
        event\code_rejected::create(['context' => \context_user::instance($USER->id), 'userid' => $USER->id])->trigger();
        return ['verificationcode' => get_string('error:wrongcode', 'factor_hikmahemail')];
    }

    /**
     * Send a new code, replacing the old one, if the rate limit allows.
     *
     * @param bool $resend True when the person asked for it ("Resend code").
     * @return string self::SENT, self::WAIT or self::LIMIT
     */
    public function send_code(bool $resend): string {
        global $USER;
        $code = codes::issue($USER->id);
        if ($code === null) {
            return codes::at_cap($USER->id) ? self::LIMIT : self::WAIT;
        }
        $this->email_code($code);
        event\code_sent::create([
            'context' => \context_user::instance($USER->id),
            'userid' => $USER->id,
            'other' => ['resend' => $resend],
        ])->trigger();
        return self::SENT;
    }

    /**
     * The message for a refused send.
     *
     * @param string $result self::WAIT or self::LIMIT
     * @return string
     */
    public function limit_message(string $result): string {
        global $USER;
        $wait = codes::wait_seconds($USER->id);
        if ($result === self::LIMIT) {
            return get_string('error:limit', 'factor_hikmahemail', format_time(max($wait, MINSECS)));
        }
        return $this->wait_text($wait);
    }

    /**
     * "You can ask for a new code in N seconds."
     *
     * @param int $wait
     * @return string
     */
    private function wait_text(int $wait): string {
        global $USER;
        if (codes::at_cap($USER->id)) {
            return get_string('error:limit', 'factor_hikmahemail', format_time(max($wait, MINSECS)));
        }
        return get_string('resendwait', 'factor_hikmahemail', $wait);
    }

    /**
     * Email the code. Only the code, how long it lasts and what to do if it was not you: no links carrying the
     * code, no IP address or browser details.
     *
     * @param string $code
     */
    private function email_code(string $code): void {
        global $USER, $SITE;
        $a = (object) [
            'name' => $USER->firstname,
            'sitename' => format_string($SITE->fullname),
            'code' => $code,
            'validity' => format_time(codes::VALIDITY),
            'changepassword' => (new \moodle_url('/login/change_password.php'))->out(false),
        ];
        $subject = get_string('email:subject', 'factor_hikmahemail', $a);
        $text = get_string('email:body', 'factor_hikmahemail', $a);
        $html = text_to_html(s($text), false, false, true);
        email_to_user($USER, \core_user::get_noreply_user(), $subject, $text, $html);
    }

    /**
     * Count a wrong code (tool_mfa's lock counter) and log the lockout when it happens.
     */
    public function increment_lock_counter(): void {
        global $USER;
        $before = $this->get_state();
        parent::increment_lock_counter();
        if ($before !== factorinfo::STATE_LOCKED && $this->get_state() === factorinfo::STATE_LOCKED) {
            event\factor_locked::create(['context' => \context_user::instance($USER->id), 'userid' => $USER->id])->trigger();
        }
    }

    /**
     * The base record tool_mfa needs (its lock counter lives there). Created on first use.
     *
     * @param stdClass $user
     * @return array
     */
    public function get_all_user_factors(stdClass $user): array {
        global $DB;
        $records = $DB->get_records('tool_mfa', ['userid' => $user->id, 'factor' => $this->name]);
        if ($records) {
            return $records;
        }
        $record = (object) [
            'userid' => $user->id,
            'factor' => $this->name,
            'label' => $user->email,
            'createdfromip' => $user->lastip ?? '',
            'timecreated' => time(),
            'revoked' => 0,
        ];
        $record->id = $DB->insert_record('tool_mfa', $record);
        return [$record];
    }

    /**
     * The person types a code.
     *
     * @return bool
     */
    public function has_input(): bool {
        return self::is_ready();
    }

    /**
     * Neutral when the user cannot receive email.
     *
     * @return string
     */
    public function get_state(): string {
        if (!self::is_ready()) {
            return factorinfo::STATE_NEUTRAL;
        }
        return parent::get_state();
    }

    /**
     * Whether the user can be sent a code (valid, not bouncing email; factor not revoked).
     *
     * @return bool
     */
    private static function is_ready(): bool {
        global $DB, $USER;
        if (empty($USER->id) || empty($USER->email) || !validate_email($USER->email) || over_bounce_threshold($USER)) {
            return false;
        }
        return !$DB->record_exists('tool_mfa', ['userid' => $USER->id, 'factor' => 'hikmahemail', 'revoked' => 1]);
    }

    /**
     * Passed: forget the code and the send counters.
     */
    public function post_pass_state(): void {
        global $USER;
        codes::clear($USER->id);
        parent::post_pass_state();
    }

    /**
     * Remove this factor's data for a user.
     *
     * @param stdClass $user
     */
    public function delete_factor_for_user(stdClass $user): void {
        codes::clear($user->id);
        parent::delete_factor_for_user($user);
    }

    /**
     * resend.php must be reachable before two-step sign-in is passed.
     *
     * @return array
     */
    public function get_no_redirect_urls(): array {
        return [new \moodle_url('/admin/tool/mfa/factor/hikmahemail/resend.php')];
    }

    /**
     * All states are possible.
     *
     * @param stdClass $user
     * @return array
     */
    public function possible_states(stdClass $user): array {
        return [factorinfo::STATE_FAIL, factorinfo::STATE_PASS, factorinfo::STATE_NEUTRAL, factorinfo::STATE_UNKNOWN];
    }

    /**
     * "We sent a code to ..." with the middle of the address hidden, as core does.
     *
     * @return string
     */
    public function get_login_desc(): string {
        global $USER;
        [$local, $domain] = array_pad(explode('@', $USER->email, 2), 2, '');
        $len = \core_text::strlen($local);
        if ($len > 2) {
            $local = \core_text::substr($local, 0, 1) . str_repeat("\u{00B7}", $len - 2) . \core_text::substr($local, -1);
        }
        return get_string('logindesc', 'factor_hikmahemail', s($local . '@' . $domain));
    }
}
