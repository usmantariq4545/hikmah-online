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

namespace factor_hikmahemail\local;

/**
 * Emailed sign-in codes: issue, rate-limit, verify and clear.
 *
 * One row per user in factor_hikmahemail. A new code replaces the old one, so only the latest code works.
 * Codes are stored as a keyed hash, compared in constant time, and consumed when they verify.
 *
 * Sending is limited per user (not per session, so signing in again does not reset it): after the first code,
 * the next can be requested after 60 s, then 60 s, then 2 min, then 5 min; at most 5 codes in 30 min.
 * Passing two-step sign-in clears the row and with it the counters.
 *
 * @package    factor_hikmahemail
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class codes {
    /** @var int Seconds a code stays valid. */
    const VALIDITY = 10 * MINSECS;

    /** @var int[] Wait before the next code, indexed by how many codes were sent in the window minus one. */
    const COOLDOWNS = [60, 60, 120, 300];

    /** @var int Most codes sent in one window. */
    const MAXSENDS = 5;

    /** @var int Length of the sending window, counted from its first code. */
    const WINDOW = 30 * MINSECS;

    /** @var string Table name. */
    const TABLE = 'factor_hikmahemail';

    /**
     * The user's row, or null.
     *
     * @param int $userid
     * @return \stdClass|null
     */
    public static function get(int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['userid' => $userid]) ?: null;
    }

    /**
     * Seconds until the user may be sent another code; 0 when allowed now.
     *
     * @param int $userid
     * @param int|null $now
     * @return int
     */
    public static function wait_seconds(int $userid, ?int $now = null): int {
        $now = $now ?? time();
        $row = self::get($userid);
        if (!$row || $row->sendcount < 1 || $row->windowstart + self::WINDOW <= $now) {
            return 0;
        }
        if ($row->sendcount >= self::MAXSENDS) {
            return (int) ($row->windowstart + self::WINDOW - $now);
        }
        $cooldown = self::COOLDOWNS[min($row->sendcount - 1, count(self::COOLDOWNS) - 1)];
        return (int) max(0, $row->timeissued + $cooldown - $now);
    }

    /**
     * Whether the send limit for the window is reached (as opposed to a short cooldown).
     *
     * @param int $userid
     * @param int|null $now
     * @return bool
     */
    public static function at_cap(int $userid, ?int $now = null): bool {
        $now = $now ?? time();
        $row = self::get($userid);
        return $row && $row->sendcount >= self::MAXSENDS && $row->windowstart + self::WINDOW > $now;
    }

    /**
     * Whether the user holds a code that can still be used.
     *
     * @param int $userid
     * @param int|null $now
     * @return bool
     */
    public static function has_live_code(int $userid, ?int $now = null): bool {
        $now = $now ?? time();
        $row = self::get($userid);
        return $row && !empty($row->codehash) && $row->timeissued + self::VALIDITY > $now;
    }

    /**
     * Make a new code, replacing any old one, if the rate limit allows.
     *
     * @param int $userid
     * @param int|null $now
     * @return string|null The plain code to email, or null when the limit says wait.
     */
    public static function issue(int $userid, ?int $now = null): ?string {
        global $DB;
        $now = $now ?? time();
        if (self::wait_seconds($userid, $now) > 0) {
            return null;
        }
        $code = sprintf('%06d', random_int(0, 999999));
        $row = self::get($userid);
        if (!$row) {
            $DB->insert_record(self::TABLE, (object) [
                'userid' => $userid,
                'codehash' => self::hash($userid, $code),
                'timeissued' => $now,
                'sendcount' => 1,
                'windowstart' => $now,
            ]);
            return $code;
        }
        $newwindow = $row->windowstart + self::WINDOW <= $now;
        $DB->update_record(self::TABLE, (object) [
            'id' => $row->id,
            'codehash' => self::hash($userid, $code),
            'timeissued' => $now,
            'sendcount' => $newwindow ? 1 : $row->sendcount + 1,
            'windowstart' => $newwindow ? $now : $row->windowstart,
        ]);
        return $code;
    }

    /**
     * Check a code. A correct, unexpired code is consumed, so it works once.
     *
     * @param int $userid
     * @param string $code
     * @param int|null $now
     * @return bool
     */
    public static function verify(int $userid, string $code, ?int $now = null): bool {
        global $DB;
        $now = $now ?? time();
        $row = self::get($userid);
        if (!$row || empty($row->codehash)) {
            return false;
        }
        if (!hash_equals($row->codehash, self::hash($userid, trim($code))) || $row->timeissued + self::VALIDITY <= $now) {
            return false;
        }
        // Consume it: a used code never works again.
        $DB->set_field(self::TABLE, 'codehash', '', ['id' => $row->id]);
        return true;
    }

    /**
     * Forget the user's code and counters (after passing, or when the user is deleted).
     *
     * @param int $userid
     */
    public static function clear(int $userid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['userid' => $userid]);
    }

    /**
     * Keyed hash of a code. Six digits are easy to brute-force offline, so this mainly keeps codes out of plain sight
     * in the database and backups; the real defences are the short validity and the lockout.
     *
     * @param int $userid
     * @param string $code
     * @return string
     */
    private static function hash(int $userid, string $code): string {
        return hash_hmac('sha256', $userid . ':' . $code, get_site_identifier());
    }
}
