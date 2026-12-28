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

namespace local_hikmahnews;

/**
 * Who may be emailed, and in which groups. Only people who asked for news: the box in their account, or the footer
 * form confirmed by email. Never demo, suspended, unconfirmed or staff accounts, nor learners known to be under 18.
 *
 * @package    local_hikmahnews
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audience {
    /** @var string[] Archetypes of roles that make an account staff, wherever the role is held. */
    private const STAFF_ARCHETYPES = ['manager', 'coursecreator', 'editingteacher', 'teacher'];

    /** @var string[] Our own staff roles, which have no archetype (config/settings/050-roles.php). */
    private const STAFF_ROLES = ['financereviewer', 'support'];

    /**
     * Everyone who said yes, by address, whether or not they may be emailed for other reasons.
     *
     * @return array email => ['userid' => int, 'source' => 'account'|'footer', 'time' => int (0 = not known)]
     */
    public static function consents(): array {
        global $DB;
        $people = [];
        foreach ($DB->get_records(\local_hikmahaccess\news::TABLE, ['confirmed' => 1], 'id', 'id, email, timeconfirmed') as $row) {
            $people[$row->email] = ['userid' => 0, 'source' => 'footer', 'time' => (int) $row->timeconfirmed];
        }
        $sql = "SELECT u.id, u.email
                  FROM {user} u
                  JOIN {user_info_data} d ON d.userid = u.id
                  JOIN {user_info_field} f ON f.id = d.fieldid AND f.shortname = :field
                 WHERE d.data = :yes AND u.deleted = 0";
        foreach ($DB->get_records_sql($sql, ['field' => 'hkconsentcomms', 'yes' => '1']) as $user) {
            $email = \core_text::strtolower($user->email);
            $people[$email] ??= ['userid' => 0, 'source' => 'account', 'time' => 0];
            $people[$email]['userid'] = (int) $user->id;
        }
        return $people;
    }

    /**
     * The people to copy to the email tool.
     *
     * @param array $consents from consents()
     * @return array email => ['userid', 'source', 'time', 'firstname', 'name', 'country', 'groups' => [key => name]]
     */
    public static function people(array $consents): array {
        global $CFG;
        $users = self::users();
        $staff = self::staff();
        $courses = self::courses();
        $paid = self::paid();
        $young = self::under18();
        $countries = get_string_manager()->get_list_of_countries(true, 'en');

        $people = [];
        foreach ($consents as $email => $consent) {
            $email = (string) $email;
            if (!validate_email($email) || !self::allowed_here($email)) {
                continue;
            }
            $groups = ['hk-all' => 'Everyone who asked for news'];
            $user = $users[$email] ?? null;
            if (!$user) {
                $people[$email] = $consent + ['firstname' => '', 'name' => '', 'country' => '',
                    'groups' => $groups + ['hk-visitors' => 'Newsletter only (no account)']];
                continue;
            }
            // An address on the footer list that belongs to an account follows the account's rules too.
            if (
                $user->suspended || !$user->confirmed || $user->emailstop || $user->auth === 'nologin'
                    || str_starts_with($user->username, 'demo.') || isset($staff[$user->id]) || isset($young[$user->id])
            ) {
                continue;
            }
            $groups['hk-learners'] = 'Learners: all';
            $mine = $courses[$user->id] ?? [];
            if (!$mine) {
                $groups['hk-nocourse'] = 'Learners: no course yet';
            } else if (isset($paid[$user->id])) {
                $groups['hk-paid'] = 'Learners: paid for a course';
            } else {
                $groups['hk-free'] = 'Learners: free courses only';
            }
            foreach ($mine as $courseid => $coursename) {
                $groups['hk-course-' . $courseid] = 'Course: ' . $coursename;
            }
            if ($user->country !== '' && isset($countries[$user->country])) {
                $groups['hk-country-' . strtolower($user->country)] = 'Country: ' . $countries[$user->country];
            }
            $consent['userid'] = (int) $user->id;
            $people[$email] = $consent + ['firstname' => trim($user->firstname),
                'name' => trim($user->firstname . ' ' . $user->lastname), 'country' => $user->country, 'groups' => $groups];
        }
        return $people;
    }

    /**
     * On staging only the allow-listed addresses, as for Moodle's own email: listmonk does not go through Moodle.
     *
     * @param string $email
     * @return bool
     */
    private static function allowed_here(string $email): bool {
        global $CFG;
        if (empty($CFG->divertallemailsto)) {
            return true;
        }
        foreach (array_filter(array_map('trim', explode(',', $CFG->divertallemailsexcept ?? ''))) as $pattern) {
            if (preg_match("/{$pattern}/i", $email)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Every account by address. Should two share one, a blocked account counts, so nobody gets in through the other.
     *
     * @return \stdClass[]
     */
    private static function users(): array {
        global $CFG, $DB;
        $users = [];
        $records = $DB->get_records_select(
            'user',
            'deleted = 0 AND id <> :guest',
            ['guest' => $CFG->siteguest],
            'suspended, id',
            'id, username, email, firstname, lastname, country, suspended, confirmed, emailstop, auth'
        );
        foreach ($records as $user) {
            $users[\core_text::strtolower($user->email)] = $user;
        }
        return $users;
    }

    /**
     * Accounts holding a staff role anywhere, and site administrators.
     *
     * @return array user id => true
     */
    private static function staff(): array {
        global $DB;
        [$archetypes, $params] = $DB->get_in_or_equal(self::STAFF_ARCHETYPES, SQL_PARAMS_NAMED, 'a');
        [$roles, $params2] = $DB->get_in_or_equal(self::STAFF_ROLES, SQL_PARAMS_NAMED, 'r');
        $ids = $DB->get_fieldset_sql("SELECT DISTINCT ra.userid
                                        FROM {role_assignments} ra
                                        JOIN {role} r ON r.id = ra.roleid
                                       WHERE r.archetype $archetypes OR r.shortname $roles", $params + $params2);
        return array_fill_keys(array_merge($ids, array_keys(get_admins())), true);
    }

    /**
     * Courses each learner is enrolled in (active enrolments, also in finished courses).
     *
     * @return array user id => [course id => name]
     */
    private static function courses(): array {
        global $DB;
        $rows = $DB->get_recordset_sql("SELECT DISTINCT ue.userid, c.id, c.fullname
                                          FROM {user_enrolments} ue
                                          JOIN {enrol} e ON e.id = ue.enrolid AND e.status = :enabled
                                          JOIN {course} c ON c.id = e.courseid
                                         WHERE ue.status = :active AND c.id <> :site
                                      ORDER BY c.id", ['enabled' => 0, 'active' => 0, 'site' => SITEID]);
        $courses = [];
        foreach ($rows as $row) {
            $courses[$row->userid][$row->id] = trim(html_entity_decode(
                strip_tags(format_string($row->fullname, true, ['context' => \context_system::instance()])),
                ENT_QUOTES
            ));
        }
        $rows->close();
        return $courses;
    }

    /**
     * Accounts with an approved payment (Moodle records one only when the reviewer approves the transfer).
     *
     * @return array user id => true
     */
    private static function paid(): array {
        global $DB;
        // Moodle keeps the amount as text.
        $amount = $DB->sql_cast_char2real('amount');
        return array_fill_keys($DB->get_fieldset_sql("SELECT DISTINCT userid FROM {payments} WHERE $amount > 0"), true);
    }

    /**
     * Accounts whose date of birth says under 18. Without a date of birth nothing is known, and they stay in.
     *
     * @return array user id => true
     */
    private static function under18(): array {
        global $DB;
        $sql = "SELECT d.id, d.userid, d.data
                  FROM {user_info_data} d
                  JOIN {user_info_field} f ON f.id = d.fieldid AND f.shortname = :field";
        $limit = strtotime('-18 years');
        $young = [];
        foreach ($DB->get_records_sql($sql, ['field' => 'hkdob']) as $row) {
            if (is_numeric($row->data) && (int) $row->data !== 0 && (int) $row->data > $limit) {
                $young[$row->userid] = true;
            }
        }
        return $young;
    }
}
