<?php
// Fixes live-class data on every bigbluebuttonbn activity. Idempotent; DRY RUN by default (writes nothing).
//   1. opening time set but closing time missing or not after it: closing = opening + 90 minutes.
//   2. removes ONLY the exact sentence "The recording appears here a few hours after the class." from the intro.
//      Any other text (typed days and times, teacher words) is left alone.
//
// The Hikmah image does not contain scripts/, so feed the file on stdin (inside the moodle container, as www-data):
//   HIKMAH_ENV=prod scripts/dc.sh exec -T -u www-data -w /var/www/moodle moodle php - [--apply] \
//       < scripts/courses/fix-live-classes.php
// Without --apply it only prints what it would change.

define('CLI_SCRIPT', true);
require('/var/www/moodle/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options] = cli_get_params(['apply' => false], []);
$apply = !empty($options['apply']);
const HK_STALE = 'The recording appears here a few hours after the class.';
const HK_LENGTH = 90 * MINSECS;

cli_writeln($apply ? 'APPLY mode: writing changes.' : 'DRY RUN: nothing is written (use --apply to write).');
$courses = [];
$count = 0;
foreach ($DB->get_records('bigbluebuttonbn', null, 'id', 'id, course, name, intro, openingtime, closingtime') as $room) {
    $update = [];
    $notes = [];
    $opening = (int) $room->openingtime;
    if ($opening > 0 && (int) $room->closingtime <= $opening) {
        $update['closingtime'] = $opening + HK_LENGTH;
        $notes[] = 'closingtime ' . (int) $room->closingtime . ' -> ' . $update['closingtime'];
    }
    if (strpos((string) $room->intro, HK_STALE) !== false) {
        $intro = trim(preg_replace('/\s{2,}/', ' ', str_replace(HK_STALE, '', $room->intro)));
        // Drop a paragraph left empty by the removal.
        $intro = trim(preg_replace('#<p>\s*</p>#', '', $intro));
        $update['intro'] = $intro;
        $notes[] = 'stale recording sentence removed' . ($intro === '' ? ' (intro now empty)' : '');
    }
    if (!$update) {
        continue;
    }
    $count++;
    cli_writeln("  bbb {$room->id} (course {$room->course}, {$room->name}): " . implode('; ', $notes));
    if ($apply) {
        $DB->update_record('bigbluebuttonbn', (object) (['id' => $room->id, 'timemodified' => time()] + $update));
        $courses[$room->course] = true;
    }
}
foreach (array_keys($courses) as $courseid) {
    rebuild_course_cache($courseid, true);
}
cli_writeln("$count activit" . ($count === 1 ? 'y' : 'ies') . ($apply ? ' changed.' : ' would change.'));
