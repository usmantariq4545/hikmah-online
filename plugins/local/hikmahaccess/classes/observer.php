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
 * Event observers.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Someone was given a role: if it is the student role, apply the classmates rule at once, so a
     * new student is covered before the daily sync runs.
     *
     * @param \core\event\role_assigned $event
     */
    public static function role_assigned(\core\event\role_assigned $event): void {
        peers::apply_to_user((int) $event->relateduserid);
    }

    /** @var int How long a ticked agreement box counts for the Google sign-up that follows, in seconds. */
    const AGREEMENT_TTL = 600;

    /**
     * Remembers, in this visitor's own session, that they ticked the agreement box and chose Continue with Google
     * (agree.php). Kept on the server so it cannot be forged and does not carry over to another person.
     *
     * @param bool|null $news the answer to the news question; null when it was left open
     */
    public static function remember_agreement(?bool $news = null): void {
        global $SESSION;
        $SESSION->local_hikmahaccess_agreed = time();
        $SESSION->local_hikmahaccess_news = $news;
    }

    /**
     * A person who ticked the agreement box on the sign-up form and then chose Continue with Google (agree.php put it
     * in their session) has agreed once: record the policy tool's acceptances now, so it does not ask a second time.
     * Anyone else, and anyone with a newly published policy version later, still gets the policy tool's own pages.
     *
     * @param \core\event\user_created $event
     */
    public static function user_created(\core\event\user_created $event): void {
        global $CFG, $DB, $SESSION;
        $agreed = (int) ($SESSION->local_hikmahaccess_agreed ?? 0);
        if (!$agreed || $agreed < time() - self::AGREEMENT_TTL) {
            return;
        }
        if ($DB->record_exists('user', ['id' => $event->objectid, 'auth' => 'oauth2'])) {
            if (($CFG->sitepolicyhandler ?? '') === 'tool_policy') {
                self::accept_compulsory_policies((int) $event->objectid);
            }
            if (isset($SESSION->local_hikmahaccess_news)) {
                news::set_choice((int) $event->objectid, $SESSION->local_hikmahaccess_news);
            }
            // One account per tick: a second account made in this session must agree for itself.
            unset($SESSION->local_hikmahaccess_agreed, $SESSION->local_hikmahaccess_news);
        }
    }

    /**
     * Records acceptance of the current version of every compulsory policy for a user.
     *
     * @param int $userid
     */
    public static function accept_compulsory_policies(int $userid): void {
        global $DB;
        // Written directly: the policy tool's accept_policies() refuses when nobody is logged in yet, as here.
        $now = time();
        foreach (\tool_policy\api::list_current_versions() as $version) {
            if (
                (int) $version->optional !== \tool_policy\policy_version::AGREEMENT_COMPULSORY
                    || $DB->record_exists('tool_policy_acceptances', ['userid' => $userid, 'policyversionid' => $version->id])
            ) {
                continue;
            }
            $record = ['policyversionid' => $version->id, 'userid' => $userid, 'status' => 1, 'lang' => current_language(),
                'usermodified' => $userid, 'note' => null, 'timecreated' => $now, 'timemodified' => $now];
            $record['id'] = $DB->insert_record('tool_policy_acceptances', $record);
            \tool_policy\event\acceptance_created::create_from_record((object) $record)->trigger();
        }
        \tool_policy\api::update_policyagreed($userid);
    }

    /**
     * One enrollment per learner per course: when staff enrol by hand someone who already has active
     * access another way (paid, self, approval), the new, redundant manual enrollment is removed.
     * Only manual: cohort sync would re-add its own, and paid ones are refused before payment. A free place in a
     * paid course does not count: enrolling that learner by hand gives them the full course.
     *
     * @param \core\event\user_enrolment_created $event
     */
    public static function user_enrolment_created(\core\event\user_enrolment_created $event): void {
        global $DB;
        if (($event->other['enrol'] ?? '') !== 'manual') {
            return;
        }
        $ue = $DB->get_record('user_enrolments', ['id' => $event->objectid]);
        if (!$ue) {
            return;
        }
        $freeplaces = class_exists('\paygw_hikmahtransfer\freeplace')
            && \paygw_hikmahtransfer\freeplace::group((int) $event->courseid);
        $others = $DB->record_exists_sql(
            "SELECT 1
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = :courseid AND ue.userid = :userid AND ue.id <> :ueid
                AND ue.status = :active AND e.status = :enabled"
                . ($freeplaces ? " AND e.enrol <> 'self'" : ''),
            [
                'courseid' => $event->courseid,
                'userid' => $ue->userid,
                'ueid' => $ue->id,
                'active' => ENROL_USER_ACTIVE,
                'enabled' => ENROL_INSTANCE_ENABLED,
            ]
        );
        if ($others) {
            $instance = $DB->get_record('enrol', ['id' => $ue->enrolid], '*', MUST_EXIST);
            enrol_get_plugin('manual')->unenrol_user($instance, (int) $ue->userid);
        }
    }
}
