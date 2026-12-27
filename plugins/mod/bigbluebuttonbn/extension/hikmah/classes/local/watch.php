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

namespace bbbext_hikmah\local;

use stdClass;

/**
 * What a learner has really watched of a live class's recordings, and whether the class counts for them: attended live,
 * or at least 90% of its recording watched (owner, 2026-12-27). A class counts through a completion rule on the live
 * class, switched on per class by local_hikmahcompletion\rules.
 *
 * @package    bbbext_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class watch {
    /** @var string Completion rule, and the column of bbbext_hikmah that switches it on (core reads it by this name). */
    public const RULE = 'completionhikmahclass';
    /** @var string One row per learner and recording. */
    public const TABLE = 'bbbext_hikmah_watch';
    /** @var int Percent of the class's recordings to watch. */
    public const NEEDED = 90;
    /** @var int Fastest playback that is credited in full. */
    public const MAXSPEED = 2;
    /** @var int Seconds of tolerance for rounding and slow requests. */
    private const SLACK = 20;

    /**
     * Whether this live class uses the rule.
     *
     * @param int $bbbid bigbluebuttonbn instance id
     * @return bool
     */
    public static function enabled(int $bbbid): bool {
        global $DB;
        return (bool) $DB->get_field('bbbext_hikmah', self::RULE, ['bigbluebuttonbnid' => $bbbid]);
    }

    /**
     * Switch the rule on or off for a live class. The caller rebuilds the course cache.
     *
     * @param int $bbbid
     * @param bool $on
     */
    public static function set_enabled(int $bbbid, bool $on): void {
        global $DB;
        if ($id = $DB->get_field('bbbext_hikmah', 'id', ['bigbluebuttonbnid' => $bbbid])) {
            $DB->set_field('bbbext_hikmah', self::RULE, (int) $on, ['id' => $id]);
        } else {
            $DB->insert_record('bbbext_hikmah', ['bigbluebuttonbnid' => $bbbid, self::RULE => (int) $on]);
        }
    }

    /**
     * Sorted, non-overlapping [from, to] seconds inside the recording. Joins pieces up to a second apart.
     *
     * @param array $segments
     * @param int $length recording length in seconds
     * @return array
     */
    public static function merge(array $segments, int $length): array {
        $clean = [];
        foreach ($segments as [$from, $to]) {
            $from = max(0, (int) floor($from));
            $to = min($length, (int) ceil($to));
            if ($to > $from) {
                $clean[] = [$from, $to];
            }
        }
        sort($clean);
        $merged = [];
        foreach ($clean as [$from, $to]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $from <= $merged[$last][1] + 1) {
                $merged[$last][1] = max($merged[$last][1], $to);
            } else {
                $merged[] = [$from, $to];
            }
        }
        return $merged;
    }

    /**
     * Seconds covered by merged segments.
     *
     * @param array $segments
     * @return int
     */
    public static function seconds(array $segments): int {
        return array_sum(array_map(static fn(array $s): int => $s[1] - $s[0], $segments));
    }

    /**
     * A learner opens a recording: start (or carry on) their record. The lengths come from the BigBlueButton server.
     *
     * @param int $bbbid
     * @param int $userid
     * @param int $recordingid
     * @param int $length this recording, seconds
     * @param int $classlength all recordings of the class together, seconds
     * @return stdClass the row
     */
    public static function open(int $bbbid, int $userid, int $recordingid, int $length, int $classlength): stdClass {
        global $DB;
        $now = time();
        $row = $DB->get_record(self::TABLE, ['recordingid' => $recordingid, 'userid' => $userid]);
        if (!$row) {
            $row = (object) ['bigbluebuttonbnid' => $bbbid, 'userid' => $userid, 'recordingid' => $recordingid,
                'segments' => '[]', 'position' => 0, 'timewatched' => 0, 'timecreated' => $now];
        }
        $row->reclength = $length;
        $row->classlength = $classlength;
        $row->timeopened = $now;
        $row->openseconds = self::seconds(json_decode($row->segments, true));
        $row->timemodified = $now;
        if (empty($row->id)) {
            $row->id = $DB->insert_record(self::TABLE, $row);
        } else {
            $DB->update_record(self::TABLE, $row);
        }
        return $row;
    }

    /**
     * Store what was played since the recording was opened. More than could have been played in that time is ignored.
     *
     * @param int $bbbid
     * @param int $userid
     * @param int $recordingid
     * @param array $segments every [from, to] played since the page opened, seconds
     * @param int $position where to carry on next time
     * @return array{percent: int, watched: bool} for the whole class
     */
    public static function save(int $bbbid, int $userid, int $recordingid, array $segments, int $position): array {
        global $DB;
        $row = $DB->get_record(
            self::TABLE,
            ['bigbluebuttonbnid' => $bbbid, 'recordingid' => $recordingid, 'userid' => $userid],
            '*',
            MUST_EXIST
        );
        $now = time();
        $merged = self::merge(array_merge(json_decode($row->segments, true), $segments), (int) $row->reclength);
        $possible = ($now - (int) $row->timeopened) * self::MAXSPEED + self::SLACK;
        if (self::seconds($merged) - (int) $row->openseconds <= $possible) {
            $row->segments = json_encode($merged);
        }
        $row->position = max(0, min((int) $row->reclength, $position));
        $row->timemodified = $now;
        $DB->update_record(self::TABLE, $row);

        $percent = self::percent($bbbid, $userid);
        $watched = self::watched($bbbid, $userid);
        if (!$watched && $percent >= self::NEEDED) {
            $DB->set_field(self::TABLE, 'timewatched', $now, ['id' => $row->id]);
            $watched = true;
            self::recalculate($bbbid, [$userid]);
        }
        return ['percent' => $percent, 'watched' => $watched];
    }

    /**
     * Percent of the class's recordings this learner has watched (a class can have more than one recording).
     *
     * @param int $bbbid
     * @param int $userid
     * @return int
     */
    public static function percent(int $bbbid, int $userid): int {
        global $DB;
        $seconds = 0;
        $length = 0;
        foreach ($DB->get_records(self::TABLE, ['bigbluebuttonbnid' => $bbbid, 'userid' => $userid]) as $row) {
            $seconds += self::seconds(json_decode($row->segments, true));
            $length = max($length, (int) $row->classlength);
        }
        return $length > 0 ? min(100, (int) floor($seconds * 100 / $length)) : 0;
    }

    /**
     * Whether the learner has watched enough. Stays true once reached.
     *
     * @param int $bbbid
     * @param int $userid
     * @return bool
     */
    public static function watched(int $bbbid, int $userid): bool {
        global $DB;
        return $DB->record_exists_select(
            self::TABLE,
            'bigbluebuttonbnid = ? AND userid = ? AND timewatched > 0',
            [$bbbid, $userid]
        );
    }

    /**
     * Whether the class counts for the learner: recording watched, or attended live according to the register.
     *
     * @param int $bbbid
     * @param int $userid
     * @return bool
     */
    public static function counts(int $bbbid, int $userid): bool {
        return self::watched($bbbid, $userid) || (class_exists('\local_hikmahattendance\manager')
            && \local_hikmahattendance\manager::class_attended($bbbid, $userid));
    }

    /**
     * Work out the live class's completion again, after a mark or a recording changed.
     *
     * @param int $bbbid
     * @param int[]|null $userids null = every learner of the course
     */
    public static function recalculate(int $bbbid, ?array $userids = null): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $cm = get_coursemodule_from_instance('bigbluebuttonbn', $bbbid);
        if (!$cm || (int) $cm->completion !== COMPLETION_TRACKING_AUTOMATIC) {
            return;
        }
        $completion = new \completion_info(get_course($cm->course));
        $cminfo = get_fast_modinfo($cm->course)->get_cm($cm->id);
        foreach ($userids ?? array_keys($completion->get_tracked_users()) as $userid) {
            $completion->update_state($cminfo, COMPLETION_UNKNOWN, $userid);
        }
    }
}
