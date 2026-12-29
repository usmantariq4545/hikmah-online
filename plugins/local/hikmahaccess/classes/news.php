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

use moodle_url;

/**
 * Newsletter list from the site footer (owner's decision, 2026-11-28: a separate list, not tied to accounts).
 * Double opt-in: an address joins the list only after its owner clicks the link in the confirmation email; every
 * address has its own unsubscribe link, which deletes the row. Admins see the list, plus the accounts that ticked
 * the news box at sign-up (profile field hkconsentcomms), on news.php.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class news {
    /** @var string Table name. */
    public const TABLE = 'local_hikmahaccess_news';

    /** @var string Profile field with an account's answer: 1 yes, 0 no, no value when never asked. */
    public const FIELD = 'hkconsentcomms';

    /** @var int At most this many confirmation emails an hour for the whole site, so bots cannot mail in bulk. */
    public const HOURLY_LIMIT = 50;

    /** @var int Unconfirmed sign-ups older than this many days are deleted by the purge task. */
    public const UNCONFIRMED_DAYS = 7;

    /**
     * Adds an address (unconfirmed) and sends the confirmation email. An address that is already confirmed, or was
     * sent a confirmation in the last 24 hours, gets no new email, so the form cannot be used to flood an inbox.
     *
     * @param string $email
     * @return bool false if the address is not valid
     */
    public static function subscribe(string $email): bool {
        global $DB;
        $email = \core_text::strtolower(trim($email));
        if ($email === '' || \core_text::strlen($email) > 254 || !validate_email($email)) {
            return false;
        }
        $row = $DB->get_record(self::TABLE, ['email' => $email]);
        if ($row && ($row->confirmed || $row->timecreated > time() - DAYSECS)) {
            return true;
        }
        if (self::hourly_limit_reached()) {
            // Same answer as success, so a bot cannot tell; no row and no email.
            return true;
        }
        if (!$row) {
            $row = (object) ['email' => $email, 'confirmed' => 0, 'timeconfirmed' => 0];
        }
        $row->token = random_string(32);
        $row->timecreated = time();
        if (empty($row->id)) {
            $row->id = $DB->insert_record(self::TABLE, $row);
        } else {
            $DB->update_record(self::TABLE, $row);
        }
        self::send_confirmation($row);
        return true;
    }

    /**
     * Whether the site has already sent HOURLY_LIMIT confirmation emails in the last hour.
     *
     * @return bool
     */
    public static function hourly_limit_reached(): bool {
        global $DB;
        $sent = $DB->count_records_select(
            self::TABLE,
            'confirmed = 0 AND timecreated > :since',
            ['since' => time() - HOURSECS]
        );
        return $sent >= self::HOURLY_LIMIT;
    }

    /**
     * Deletes sign-ups that were never confirmed within UNCONFIRMED_DAYS.
     *
     * @return int number of rows deleted
     */
    public static function purge_unconfirmed(): int {
        global $DB;
        $select = 'confirmed = 0 AND timecreated < :before';
        $params = ['before' => time() - self::UNCONFIRMED_DAYS * DAYSECS];
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        if ($count) {
            $DB->delete_records_select(self::TABLE, $select, $params);
        }
        return $count;
    }

    /**
     * Confirms the address that owns the token.
     *
     * @param string $token
     * @return bool false if the token is unknown
     */
    public static function confirm(string $token): bool {
        global $DB;
        $row = $token === '' ? false : $DB->get_record(self::TABLE, ['token' => $token]);
        if (!$row) {
            return false;
        }
        if (!$row->confirmed) {
            $DB->update_record(self::TABLE, (object) ['id' => $row->id, 'confirmed' => 1, 'timeconfirmed' => time()]);
            self::set_choice_by_email($row->email, true);
        }
        return true;
    }

    /**
     * Removes the address that owns the token from the list.
     *
     * @param string $token
     * @return bool false if the token is unknown (already removed)
     */
    public static function unsubscribe(string $token): bool {
        global $DB;
        $row = $token === '' ? false : $DB->get_record(self::TABLE, ['token' => $token]);
        if (!$row) {
            return false;
        }
        self::set_choice_by_email($row->email, false);
        return $DB->delete_records(self::TABLE, ['id' => $row->id]);
    }

    /**
     * Link to confirm or unsubscribe.
     *
     * @param string $action confirm or unsubscribe
     * @param string $token
     * @return moodle_url
     */
    public static function url(string $action, string $token): moodle_url {
        return new moodle_url('/local/hikmahaccess/news_' . $action . '.php', ['token' => $token]);
    }

    /**
     * What an account answered to the news question.
     *
     * @param int $userid
     * @return bool|null null when it was never answered
     */
    public static function choice(int $userid): ?bool {
        global $DB;
        $data = $DB->get_field_sql(
            "SELECT d.data FROM {user_info_data} d JOIN {user_info_field} f ON f.id = d.fieldid
              WHERE f.shortname = :field AND d.userid = :userid",
            ['field' => self::FIELD, 'userid' => $userid]
        );
        return in_array($data, ['0', '1'], true) ? $data === '1' : null;
    }

    /**
     * Stores an account's answer to the news question (the same profile field as on the profile page).
     *
     * @param int $userid
     * @param bool $yes
     */
    public static function set_choice(int $userid, bool $yes): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        profile_save_custom_fields($userid, [self::FIELD => $yes ? '1' : '0']);
    }

    /**
     * Whether the dashboard should ask the current person: signed in as themselves, not an administrator, never answered.
     *
     * @return bool
     */
    public static function should_ask(): bool {
        global $DB, $USER;
        return isloggedin() && !isguestuser() && !is_siteadmin() && !\core\session\manager::is_loggedinas()
            && $DB->record_exists('user_info_field', ['shortname' => self::FIELD])
            && self::choice((int) $USER->id) === null;
    }

    /**
     * Gives the account with this address, if there is one, the answer given through a link in an email.
     *
     * @param string $email lower case
     * @param bool $yes
     */
    private static function set_choice_by_email(string $email, bool $yes): void {
        global $DB;
        $ids = $DB->get_fieldset_select('user', 'id', 'LOWER(email) = :email AND deleted = 0', ['email' => $email]);
        foreach ($ids as $userid) {
            self::set_choice((int) $userid, $yes);
        }
    }

    /**
     * Every address the site knows, each with a label: "yes" (wants news and offers), "no" (said no) or "unanswered".
     * Only "yes" may get news and offers; the others may only get emails about their own account and courses.
     * Confirmed footer addresses and active accounts; not demo accounts, nor footer addresses that were never confirmed.
     * An account's own "no" counts for more than the same address on the footer list.
     *
     * @return array of objects with email, firstname, label, source, time and unsubscribeurl (empty for accounts)
     */
    public static function contacts(): array {
        global $CFG, $DB;
        $people = [];
        foreach ($DB->get_records(self::TABLE, ['confirmed' => 1], 'timeconfirmed DESC') as $row) {
            $people[$row->email] = (object) ['email' => $row->email, 'firstname' => '', 'label' => 'yes', 'source' => 'list',
                'time' => $row->timeconfirmed, 'unsubscribeurl' => self::url('unsubscribe', $row->token)->out(false)];
        }
        $sql = "SELECT u.id, u.email, u.firstname, u.timecreated, d.data
                  FROM {user} u
             LEFT JOIN {user_info_field} f ON f.shortname = :field
             LEFT JOIN {user_info_data} d ON d.userid = u.id AND d.fieldid = f.id
                 WHERE u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1 AND u.id <> :guest
                       AND " . $DB->sql_like('u.username', ':demo', true, true, true) . "
              ORDER BY u.timecreated DESC";
        $params = ['field' => self::FIELD, 'guest' => $CFG->siteguest, 'demo' => 'demo.%'];
        foreach ($DB->get_records_sql($sql, $params) as $user) {
            $email = \core_text::strtolower($user->email);
            $label = ['1' => 'yes', '0' => 'no'][(string) $user->data] ?? 'unanswered';
            if (isset($people[$email])) {
                $people[$email]->firstname = $user->firstname;
                $people[$email]->label = $label === 'no' ? 'no' : $people[$email]->label;
                continue;
            }
            $people[$email] = (object) ['email' => $email, 'firstname' => $user->firstname, 'label' => $label,
                'source' => 'account', 'time' => $user->timecreated, 'unsubscribeurl' => ''];
        }
        return array_values($people);
    }

    /**
     * Everyone who wants the news.
     *
     * @return array the contacts() labelled "yes"
     */
    public static function audience(): array {
        return array_values(array_filter(self::contacts(), fn($p) => $p->label === 'yes'));
    }

    /**
     * Sends the "confirm your subscription" email.
     *
     * @param \stdClass $row
     */
    private static function send_confirmation(\stdClass $row): void {
        global $SITE;
        $to = \core_user::get_noreply_user();
        $to->email = $row->email;
        $to->auth = 'manual';
        $to->emailstop = 0;
        $to->mailformat = 1;
        $a = (object) [
            'site' => format_string($SITE->fullname),
            'confirm' => self::url('confirm', $row->token)->out(false),
            'unsubscribe' => self::url('unsubscribe', $row->token)->out(false),
        ];
        email_to_user(
            $to,
            \core_user::get_noreply_user(),
            get_string('news_email_subject', 'local_hikmahaccess', $a),
            get_string('news_email_text', 'local_hikmahaccess', $a),
            text_to_html(get_string('news_email_text', 'local_hikmahaccess', $a), false, false, true)
        );
    }
}
