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
 * The Hikmah profile questions, asked at a student's first enrolment (owner's decision, 2026-12-09), not at first
 * sign-in. They are not "required" in Moodle's sense (config/settings/040-profile.php), so Moodle never blocks other
 * pages; the enrolment entry points send a student with missing answers to completeprofile.php first.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class profilegate {
    /** @var string[] Profile field shortnames that must be answered before a first enrolment. */
    const FIELDS = ['hkgender', 'hkdob', 'hkphone', 'hkprofession', 'hkorganization', 'hkqualification', 'hkinstitute'];

    /**
     * The Hikmah fields this user has not answered yet (an unset date of birth counts as blank), in form order.
     *
     * @param int $userid
     * @return string[] shortnames
     */
    public static function missing_fields(int $userid): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::FIELDS, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT f.shortname, f.datatype, f.sortorder, d.data
               FROM {user_info_field} f
          LEFT JOIN {user_info_data} d ON d.fieldid = f.id AND d.userid = :userid
              WHERE f.shortname $insql
           ORDER BY f.sortorder",
            ['userid' => $userid] + $params
        );
        $missing = [];
        foreach ($rows as $row) {
            $value = trim((string) $row->data);
            if ($value === '' || ($row->datatype === 'datetime' && $value === '0')) {
                $missing[] = $row->shortname;
            }
        }
        return $missing;
    }

    /**
     * Whether this person must answer the profile questions before enrolling. Guests, site administrators and
     * administrators logged in as someone else are never held up.
     *
     * @param \stdClass|null $user defaults to the current user
     * @return bool
     */
    public static function needs_profile(?\stdClass $user = null): bool {
        global $USER;
        $user = $user ?? $USER;
        if (empty($user->id) || isguestuser($user) || is_siteadmin($user->id)) {
            return false;
        }
        if (\core\session\manager::is_loggedinas() && (int) $user->id === (int) $USER->id) {
            return false;
        }
        return self::missing_fields((int) $user->id) !== [];
    }

    /**
     * The page that asks for the missing answers, coming back to $returnurl afterwards.
     *
     * @param \moodle_url|string $returnurl
     * @return \moodle_url
     */
    public static function page_url($returnurl): \moodle_url {
        return new \moodle_url('/local/hikmahaccess/completeprofile.php', ['returnurl' => (string) $returnurl]);
    }

    /**
     * Sends a student with missing answers to the profile page (and ends the request); does nothing otherwise.
     *
     * @param \moodle_url|string $returnurl where to continue afterwards
     */
    public static function redirect_if_needed($returnurl): void {
        if (self::needs_profile()) {
            redirect(self::page_url($returnurl));
        }
    }
}
