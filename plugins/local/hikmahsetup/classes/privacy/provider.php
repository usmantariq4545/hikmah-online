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

namespace local_hikmahsetup\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;
use local_hikmahsetup\landing;

/**
 * Privacy API: one short-lived user preference (the course just created, cleared on the first visit).
 *
 * @package    local_hikmahsetup
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * The stored preference.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_user_preference(landing::PREFERENCE, 'privacy:metadata:preference:landing');
        return $collection;
    }

    /**
     * Exports the pending course id, if any.
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid) {
        $value = get_user_preferences(landing::PREFERENCE, null, $userid);
        if ($value !== null) {
            writer::export_user_preference(
                'local_hikmahsetup',
                landing::PREFERENCE,
                $value,
                get_string('privacy:metadata:preference:landing', 'local_hikmahsetup')
            );
        }
    }
}
