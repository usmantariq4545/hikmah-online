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

namespace local_hikmahnews\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_hikmahnews\client;
use local_hikmahnews\sync;

/**
 * Privacy API: the permission record, and the copy of the person in the email tool. The "do not email" list holds only
 * hashes and is kept on purpose, so a deleted person is not emailed again.
 *
 * @package    local_hikmahnews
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
        $collection->add_database_table(sync::CONSENT, [
            'email' => 'privacy:metadata:consent:email',
            'userid' => 'privacy:metadata:consent:userid',
            'source' => 'privacy:metadata:consent:source',
            'timeconsent' => 'privacy:metadata:consent:timeconsent',
        ], 'privacy:metadata:consent');
        $collection->add_database_table(sync::SUPPRESS, [
            'emailhash' => 'privacy:metadata:suppress:emailhash',
            'reason' => 'privacy:metadata:suppress:reason',
            'timecreated' => 'privacy:metadata:suppress:timecreated',
        ], 'privacy:metadata:suppress');
        $collection->add_external_location_link('listmonk', [
            'email' => 'privacy:metadata:listmonk:email',
            'name' => 'privacy:metadata:listmonk:name',
            'country' => 'privacy:metadata:listmonk:country',
            'groups' => 'privacy:metadata:listmonk:groups',
        ], 'privacy:metadata:listmonk');
        return $collection;
    }

    /**
     * The system context, when the user has a permission record.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        if ($DB->record_exists(sync::CONSENT, ['userid' => $userid])) {
            $list->add_system_context();
        }
        return $list;
    }

    /**
     * Users with a permission record.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        if ($userlist->get_context() instanceof \context_system) {
            $userlist->add_from_sql('userid', 'SELECT userid FROM {' . sync::CONSENT . '} WHERE userid <> 0', []);
        }
    }

    /**
     * Exports the permission record and what was copied to the email tool.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        if (!in_array(SYSCONTEXTID, $contextlist->get_contextids())) {
            return;
        }
        $rows = $DB->get_records(sync::CONSENT, ['userid' => $contextlist->get_user()->id]);
        foreach ($rows as $row) {
            $copy = client::enabled() ? (new client())->subscriber($row->email) : null;
            writer::with_context(\context_system::instance())->export_data(
                [get_string('pluginname', 'local_hikmahnews')],
                (object) [
                    'email' => $row->email,
                    'source' => get_string('source_' . $row->source, 'local_hikmahnews'),
                    'timeconsent' => transform::datetime($row->timeconsent),
                    'name' => $copy['name'] ?? '-',
                    'country' => $copy['attribs']['country'] ?? '-',
                    'groups' => implode(', ', array_column($copy['lists'] ?? [], 'name')),
                ]
            );
        }
    }

    /**
     * Deletes everybody's records.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof \context_system) {
            self::delete_users($DB->get_fieldset_select(sync::CONSENT, 'userid', 'userid <> 0'));
        }
    }

    /**
     * Deletes one user's records.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        if (in_array(SYSCONTEXTID, $contextlist->get_contextids())) {
            self::delete_users([$contextlist->get_user()->id]);
        }
    }

    /**
     * Deletes the records of the given users.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        if ($userlist->get_context() instanceof \context_system) {
            self::delete_users($userlist->get_userids());
        }
    }

    /**
     * Stops all news for these users and deletes their record and their copy in the email tool.
     *
     * @param int[] $userids
     */
    private static function delete_users(array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        $rows = $DB->get_records_list(sync::CONSENT, 'userid', $userids);
        $remote = $rows && client::enabled() ? (new client())->subscribers() : [];
        foreach ($rows as $row) {
            \local_hikmahaccess\news::withdraw($row->email);
            if (isset($remote[$row->email])) {
                (new client())->delete_subscriber($remote[$row->email]['id']);
            }
            $DB->delete_records(sync::CONSENT, ['id' => $row->id]);
        }
    }
}
