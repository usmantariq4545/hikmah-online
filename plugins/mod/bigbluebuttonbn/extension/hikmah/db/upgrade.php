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

/**
 * Upgrade steps.
 *
 * @package    bbbext_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_bbbext_hikmah_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026112800) {
        // Live classes open 5 minutes early: every class that has an opening time (its start until now) opens
        // that much earlier. Runs once; the setting records that it ran.
        if (!get_config('bbbext_hikmah', 'earlyopen')) {
            $early = \bbbext_hikmah\local\schedule::EARLY;
            $DB->execute('UPDATE {bigbluebuttonbn} SET openingtime = openingtime - ? WHERE openingtime > 0', [$early]);
            set_config('earlyopen', $early, 'bbbext_hikmah');
        }
        upgrade_plugin_savepoint(true, 2026112800, 'bbbext', 'hikmah');
    }

    if ($oldversion < 2026121500) {
        // Per class choice of the extra recording formats learners see (Podcast, Summary, Quiz): default none.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('bbbext_hikmah');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('bigbluebuttonbnid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('extraformats', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('bigbluebuttonbnid', XMLDB_KEY_FOREIGN_UNIQUE, ['bigbluebuttonbnid'], 'bigbluebuttonbn', ['id']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121500, 'bbbext', 'hikmah');
    }

    if ($oldversion < 2026121700) {
        // Rooms open 15 minutes early instead of 5 (owner, 2026-12-17): open every class earlier by the difference so
        // its start stays the same. Skipped where the setting already holds the new value.
        $old = (int) get_config('bbbext_hikmah', 'earlyopen');
        $new = \bbbext_hikmah\local\schedule::EARLY;
        if ($old && $old !== $new) {
            $DB->execute('UPDATE {bigbluebuttonbn} SET openingtime = openingtime - ? WHERE openingtime > 0', [$new - $old]);
            set_config('earlyopen', $new, 'bbbext_hikmah');
        }
        upgrade_plugin_savepoint(true, 2026121700, 'bbbext', 'hikmah');
    }

    if ($oldversion < 2026122700) {
        // A class counts when attended live or when 90% of its recording was watched: the per class switch and what
        // each learner has watched.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('bbbext_hikmah');
        $field = new xmldb_field('completionhikmahclass', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'extraformats');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('bbbext_hikmah_watch');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            foreach (['bigbluebuttonbnid', 'userid', 'recordingid'] as $name) {
                $table->add_field($name, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            }
            $table->add_field('segments', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $numbers = ['position', 'reclength', 'classlength', 'timeopened', 'openseconds', 'timewatched', 'timecreated',
                'timemodified'];
            foreach ($numbers as $name) {
                $table->add_field($name, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            }
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_index('recordinguser', XMLDB_INDEX_UNIQUE, ['recordingid', 'userid']);
            $table->add_index('classuser', XMLDB_INDEX_NOTUNIQUE, ['bigbluebuttonbnid', 'userid']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122700, 'bbbext', 'hikmah');
    }

    return true;
}
