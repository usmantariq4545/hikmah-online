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

/**
 * Which recording formats learners see for a live class. Learners always get Video (the main one) and
 * Presentation (a small "Slides" link); Podcast, Summary and Quiz stay hidden unless a teacher turns them on for
 * that class (table bbbext_hikmah, column extraformats, a comma list such as "podcast,quiz"). People who can edit
 * the class always see everything.
 *
 * @package    bbbext_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formats {
    /** @var string[] Formats a teacher can switch on for learners. */
    public const EXTRA = ['podcast', 'summary', 'quiz'];

    /** @var string[] Formats learners always get. */
    public const ALWAYS = ['video', 'presentation'];

    /**
     * Turns the stored comma list into the valid extra formats (unknown words dropped, no repeats).
     *
     * @param string|null $stored
     * @return string[]
     */
    public static function parse(?string $stored): array {
        $words = array_map('trim', explode(',', strtolower((string) $stored)));
        return array_values(array_intersect(self::EXTRA, $words));
    }

    /**
     * The stored comma list for the chosen extra formats.
     *
     * @param string[] $chosen
     * @return string
     */
    public static function encode(array $chosen): string {
        return implode(',', array_intersect(self::EXTRA, $chosen));
    }

    /**
     * Whether a learner may open this recording format when the teacher enabled $enabled.
     * Anything not named here (a format this plugin does not know) is not offered to learners.
     *
     * @param string $rtype
     * @param string[] $enabled extra formats the teacher turned on
     * @return bool
     */
    public static function learner_may(string $rtype, array $enabled): bool {
        return in_array($rtype, self::ALWAYS, true) || in_array($rtype, $enabled, true);
    }

    /**
     * The formats to hide from learners.
     *
     * @param string[] $enabled extra formats the teacher turned on
     * @return string[]
     */
    public static function hidden_for_learners(array $enabled): array {
        return array_values(array_diff(self::EXTRA, $enabled));
    }

    /**
     * Extra formats the teacher turned on for a live class.
     *
     * @param int $bbbid bigbluebuttonbn instance id
     * @return string[]
     */
    public static function enabled(int $bbbid): array {
        global $DB;
        return self::parse($DB->get_field('bbbext_hikmah', 'extraformats', ['bigbluebuttonbnid' => $bbbid]) ?: '');
    }

    /**
     * Saves the extra formats for a live class.
     *
     * @param int $bbbid
     * @param string[] $chosen
     */
    public static function save(int $bbbid, array $chosen): void {
        global $DB;
        $value = self::encode($chosen);
        $row = $DB->get_record('bbbext_hikmah', ['bigbluebuttonbnid' => $bbbid]);
        if ($row) {
            $DB->set_field('bbbext_hikmah', 'extraformats', $value, ['id' => $row->id]);
        } else {
            $DB->insert_record('bbbext_hikmah', ['bigbluebuttonbnid' => $bbbid, 'extraformats' => $value]);
        }
    }
}
