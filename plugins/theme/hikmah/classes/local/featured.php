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

namespace theme_hikmah\local;

/**
 * The course featured in the home page banner and spotlight: picked from the live catalog, so every new
 * course that is open for enrolment becomes the featured one without a code change.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class featured {
    /**
     * Pick the course to feature from candidates that are already open for enrolment.
     *
     * An upcoming course (start date in the future) wins, the one starting soonest first; otherwise the most
     * recently created. A course id pinned with the theme_hikmah "featuredcourseid" config wins over both.
     *
     * @param array $candidates list of [id, startdate, timecreated]
     * @param int $now current time
     * @param int $pinned pinned course id, 0 for none
     * @return int|null course id, or null when there are no candidates
     */
    public static function pick(array $candidates, int $now, int $pinned = 0): ?int {
        if (!$candidates) {
            return null;
        }
        foreach ($candidates as $candidate) {
            if ($pinned && (int) $candidate['id'] === $pinned) {
                return $pinned;
            }
        }
        usort($candidates, static function (array $a, array $b) use ($now): int {
            $aup = (int) $a['startdate'] > $now;
            $bup = (int) $b['startdate'] > $now;
            if ($aup !== $bup) {
                return $aup ? -1 : 1;
            }
            if ($aup) {
                return [(int) $a['startdate'], (int) $a['id']] <=> [(int) $b['startdate'], (int) $b['id']];
            }
            return [(int) $b['timecreated'], (int) $b['id']] <=> [(int) $a['timecreated'], (int) $a['id']];
        });
        return (int) $candidates[0]['id'];
    }

    /**
     * Template context for the featured course, or null when none is open for enrolment.
     *
     * @return array|null
     */
    public static function export(): ?array {
        global $USER;

        $courses = catalog::get_visible_courses();
        if (!$courses) {
            return null;
        }
        $ids = array_keys($courses);
        $enrol = catalog::get_enrol_info($ids);
        $candidates = [];
        foreach ($courses as $id => $course) {
            $info = $enrol[$id] ?? null;
            if ($info && $info->type !== 'closed' && $info->state === 'open') {
                $candidates[] = [
                    'id' => (int) $id,
                    'startdate' => (int) $course->startdate,
                    'timecreated' => (int) $course->timecreated,
                ];
            }
        }
        $id = self::pick($candidates, time(), (int) get_config('theme_hikmah', 'featuredcourseid'));
        if ($id === null) {
            return null;
        }

        $course = $courses[$id];
        $fields = catalog::get_custom_fields([$id])[$id] ?? [];
        $card = catalog::build_card($course, $fields, $enrol[$id]);
        $detailurl = $card['url'];
        $action = course_detail::action(get_course($id), $enrol[$id], (int) $USER->id);
        $actionurl = !empty($action['url']) && empty($action['disabled']) ? $action['url'] : $detailurl;

        // The last two words of a longer title get the accent colour, as in the design.
        $words = preg_split('/\s+/', trim($card['fullname']));
        $split = count($words) >= 4 ? count($words) - 2 : count($words);
        $a = (object) [
            'title' => $card['fullname'],
            'when' => $card['startdate'],
        ];

        return [
            'title' => $card['fullname'],
            'titlestart' => implode(' ', array_slice($words, 0, $split)),
            'titlemark' => implode(' ', array_slice($words, $split)),
            'announce' => $card['startdate'] ? get_string('home2_featured_announce', 'theme_hikmah', $a) : $card['fullname'],
            'summary' => $card['summary'],
            'startdate' => $card['startdate'],
            'mode' => $card['mode'],
            'islive' => $card['islive'],
            'length' => $card['length'],
            'teachers' => $card['teachers'],
            'hasteachers' => $card['hasteachers'],
            'isfree' => $card['isfree'],
            'pricelabel' => $card['pricelabel'],
            'pricecurrency' => $card['pricecurrency'],
            'priceamount' => $card['priceamount'],
            'enrolurl' => $actionurl,
            'detailurl' => $detailurl,
        ];
    }
}
