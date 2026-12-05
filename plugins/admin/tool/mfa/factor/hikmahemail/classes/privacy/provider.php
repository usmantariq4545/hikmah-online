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

namespace factor_hikmahemail\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy API: the current code row per user (code hashed, send counters).
 *
 * @package    factor_hikmahemail
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the data stored.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('factor_hikmahemail', [
            'userid' => 'privacy:metadata:factor_hikmahemail:userid',
            'timeissued' => 'privacy:metadata:factor_hikmahemail:timeissued',
            'sendcount' => 'privacy:metadata:factor_hikmahemail:sendcount',
            'windowstart' => 'privacy:metadata:factor_hikmahemail:windowstart',
        ], 'privacy:metadata:factor_hikmahemail');
        return $collection;
    }

    /**
     * Contexts with data for a user: their user context.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {factor_hikmahemail} f
                  JOIN {context} ctx ON ctx.instanceid = f.userid AND ctx.contextlevel = :level
                 WHERE f.userid = :userid";
        $contextlist->add_from_sql($sql, ['level' => CONTEXT_USER, 'userid' => $userid]);
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_user) {
            $sql = 'SELECT userid FROM {factor_hikmahemail} WHERE userid = :userid';
            $userlist->add_from_sql('userid', $sql, ['userid' => $context->instanceid]);
        }
    }

    /**
     * Export: times and counts only, never the code hash.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_user || (int) $context->instanceid !== (int) $userid) {
                continue;
            }
            if ($row = $DB->get_record('factor_hikmahemail', ['userid' => $userid])) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'factor_hikmahemail')],
                    (object) [
                        'timeissued' => \core_privacy\local\request\transform::datetime($row->timeissued),
                        'sendcount' => $row->sendcount,
                        'windowstart' => \core_privacy\local\request\transform::datetime($row->windowstart),
                    ]
                );
            }
        }
    }

    /**
     * Delete for everyone in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_user) {
            $DB->delete_records('factor_hikmahemail', ['userid' => $context->instanceid]);
        }
    }

    /**
     * Delete for one user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_user && (int) $context->instanceid === (int) $contextlist->get_user()->id) {
                $DB->delete_records('factor_hikmahemail', ['userid' => $context->instanceid]);
            }
        }
    }

    /**
     * Delete for users in a context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if ($context instanceof \context_user && in_array($context->instanceid, $userlist->get_userids())) {
            $DB->delete_records('factor_hikmahemail', ['userid' => $context->instanceid]);
        }
    }
}
