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

namespace bbbext_hikmah\privacy;

use bbbext_hikmah\local\watch;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy API: how much of each class recording a learner has watched.
 *
 * @package    bbbext_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * What is stored.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        return $collection->add_database_table(watch::TABLE, [
            'userid' => 'privacy:metadata:watch:userid',
            'recordingid' => 'privacy:metadata:watch:recordingid',
            'segments' => 'privacy:metadata:watch:segments',
            'position' => 'privacy:metadata:watch:position',
            'timewatched' => 'privacy:metadata:watch:timewatched',
            'timemodified' => 'privacy:metadata:watch:timemodified',
        ], 'privacy:metadata:watch');
    }

    /**
     * Live classes whose recordings the user watched.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql("SELECT x.id
              FROM {context} x
              JOIN {course_modules} cm ON cm.id = x.instanceid AND x.contextlevel = :level
              JOIN {modules} m ON m.id = cm.module AND m.name = 'bigbluebuttonbn'
              JOIN {bbbext_hikmah_watch} w ON w.bigbluebuttonbnid = cm.instance
             WHERE w.userid = :userid", ['level' => CONTEXT_MODULE, 'userid' => $userid]);
        return $list;
    }

    /**
     * Users who watched recordings of a live class.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        if ($bbbid = self::bbbid($userlist->get_context())) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {bbbext_hikmah_watch} WHERE bigbluebuttonbnid = ?',
                [$bbbid]
            );
        }
    }

    /**
     * Export.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            $rows = $DB->get_records(watch::TABLE, ['bigbluebuttonbnid' => self::bbbid($context),
                'userid' => $contextlist->get_user()->id]);
            if ($rows) {
                writer::with_context($context)->export_data(
                    [get_string('recformats', 'bbbext_hikmah')],
                    (object) ['recordings' => array_map(static fn($row) => (object) [
                        'recordingid' => $row->recordingid,
                        'segments' => $row->segments,
                        'position' => $row->position,
                        'timewatched' => $row->timewatched ? transform::datetime($row->timewatched) : null,
                        'timemodified' => transform::datetime($row->timemodified),
                    ], array_values($rows))]
                );
            }
        }
    }

    /**
     * Delete everyone's data in a live class.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($bbbid = self::bbbid($context)) {
            $DB->delete_records(watch::TABLE, ['bigbluebuttonbnid' => $bbbid]);
        }
    }

    /**
     * Delete one user's data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            $DB->delete_records(watch::TABLE, ['bigbluebuttonbnid' => self::bbbid($context),
                'userid' => $contextlist->get_user()->id]);
        }
    }

    /**
     * Delete several users' data in a live class.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        foreach ($userlist->get_userids() as $userid) {
            $DB->delete_records(watch::TABLE, ['bigbluebuttonbnid' => self::bbbid($userlist->get_context()),
                'userid' => $userid]);
        }
    }

    /**
     * The live class behind a context, 0 for any other context.
     *
     * @param \context $context
     * @return int
     */
    private static function bbbid(\context $context): int {
        $cm = $context instanceof \context_module ? get_coursemodule_from_id('bigbluebuttonbn', $context->instanceid) : null;
        return $cm ? (int) $cm->instance : 0;
    }
}
