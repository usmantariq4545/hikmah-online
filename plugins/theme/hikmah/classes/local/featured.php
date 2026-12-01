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

        $rooms = self::rooms(get_course($id));
        $sessions = [];
        foreach (array_slice($rooms, 0, 4) as $room) {
            $sessions[] = ['title' => $room['title'], 'when' => self::zone_time($room['start'], 'Asia/Karachi', 'D j M')];
        }
        $dates = $rooms ? self::date_range($rooms[0]['start'], end($rooms)['start']) : '';
        $times = $rooms ? self::class_times($rooms[0]['start'], $rooms[0]['end']) : [];

        return [
            'title' => $card['fullname'],
            'titlestart' => implode(' ', array_slice($words, 0, $split)),
            'titlemark' => implode(' ', array_slice($words, $split)),
            'announce' => $card['startdate'] ? get_string('home2_featured_announce', 'theme_hikmah', $a) : $card['fullname'],
            'summary' => $card['summary'],
            'startdate' => $card['startdate'],
            'dates' => $dates,
            'sessions' => $sessions,
            'hassessions' => !empty($sessions),
            'times' => $times,
            'hastimes' => !empty($times),
            'scheduletext' => $times ? '' : (string) ($fields['schedule'] ?? ''),
            'teacher' => self::teacher($course, (string) ($fields['credentials'] ?? '')),
            'mode' => $card['mode'],
            'islive' => $card['islive'],
            'length' => $card['length'],
            'isfree' => $card['isfree'],
            'pricelabel' => $card['pricelabel'],
            'pricecurrency' => $card['pricecurrency'],
            'priceamount' => $card['priceamount'],
            'enrolurl' => $actionurl,
            'detailurl' => $detailurl,
        ];
    }

    /**
     * Live sessions of a course (BigBlueButton activities with opening and closing times), earliest first.
     * The start is the class start, not the early room opening (bbbext_hikmah opens rooms a few minutes early).
     * Every visible class counts, not only those the viewer can open: visitors and not-yet-enrolled students
     * see the timetable before they enrol (uservisible is false for them).
     *
     * @param \stdClass $course
     * @return array list of [title, start, end]
     */
    public static function rooms(\stdClass $course): array {
        global $DB;

        $cms = array_filter(
            get_fast_modinfo($course, -1)->get_instances_of('bigbluebuttonbn'),
            fn($cm) => $cm->visible && !$cm->deletioninprogress
        );
        if (!$cms) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_map(fn($cm) => $cm->instance, $cms));
        $records = $DB->get_records_select(
            'bigbluebuttonbn',
            "id $insql AND openingtime > 0 AND closingtime > 0",
            $params,
            'openingtime ASC',
            'id, openingtime, closingtime'
        );
        $byinstance = [];
        foreach ($cms as $cm) {
            $byinstance[$cm->instance] = $cm;
        }
        $rooms = [];
        foreach ($records as $record) {
            $cm = $byinstance[$record->id];
            $section = $cm->get_section_info();
            $name = $section && trim((string) $section->name) !== '' ? $section->name : $cm->name;
            $rooms[] = [
                'title' => format_string($name),
                'start' => class_exists('\bbbext_hikmah\local\schedule')
                    ? \bbbext_hikmah\local\schedule::start((int) $record->openingtime) : (int) $record->openingtime,
                'end' => (int) $record->closingtime,
            ];
        }
        return $rooms;
    }

    /**
     * A timestamp formatted in a time zone.
     *
     * @param int $time
     * @param string $zone PHP time zone name
     * @param string $format DateTime format
     * @return string
     */
    public static function zone_time(int $time, string $zone, string $format): string {
        return (new \DateTimeImmutable('@' . $time))->setTimezone(new \DateTimeZone($zone))->format($format);
    }

    /**
     * Dates as "7–9 Dec 2026" (Pakistan time), "30 Nov–2 Dec 2026" or "7 Dec 2026".
     *
     * @param int $first
     * @param int $last
     * @return string
     */
    public static function date_range(int $first, int $last): string {
        $z = 'Asia/Karachi';
        $d1 = self::zone_time($first, $z, 'j');
        $d2 = self::zone_time($last, $z, 'j');
        $m1 = self::zone_time($first, $z, 'M');
        $m2 = self::zone_time($last, $z, 'M');
        $y1 = self::zone_time($first, $z, 'Y');
        $y2 = self::zone_time($last, $z, 'Y');
        if ($y1 . $m1 . $d1 === $y2 . $m2 . $d2) {
            return "$d1 $m1 $y1";
        }
        if ($y1 . $m1 === $y2 . $m2) {
            return "$d1\u{2013}$d2 $m1 $y1";
        }
        return $y1 === $y2 ? "$d1 $m1\u{2013}$d2 $m2 $y1" : "$d1 $m1 $y1\u{2013}$d2 $m2 $y2";
    }

    /**
     * A class time as "8:00–9:30 PM" (or "11:00 AM–12:30 PM" when it crosses noon or midnight).
     *
     * @param int $start
     * @param int $end
     * @param string $zone PHP time zone name
     * @return string
     */
    public static function time_range(int $start, int $end, string $zone): string {
        $from = self::zone_time($start, $zone, 'g:i A');
        $to = self::zone_time($end, $zone, 'g:i A');
        if (substr($from, -2) === substr($to, -2)) {
            $from = substr($from, 0, -3);
        }
        return $from . "\u{2013}" . $to;
    }

    /**
     * The first session's time in Pakistan and the other zones students join from.
     *
     * @param int $start
     * @param int $end
     * @return array list of [title, zone, text]
     */
    public static function class_times(int $start, int $end): array {
        $zones = [
            ['pakistan', 'Asia/Karachi', 'PKT', 5],
            ['saudi', 'Asia/Riyadh', 'AST', 3],
            ['uae', 'Asia/Dubai', 'GST', 4],
            ['usa', 'America/New_York', '', 0],
        ];
        $times = [];
        foreach ($zones as [$key, $tz, $code, $offset]) {
            if ($key === 'usa') {
                $dt = (new \DateTimeImmutable('@' . $start))->setTimezone(new \DateTimeZone($tz));
                $code = $dt->format('I') ? 'EDT' : 'EST';
                $offset = $dt->getOffset() / 3600;
            }
            $gmt = 'GMT' . ($offset < 0 ? "\u{2212}" : '+') . abs($offset);
            $times[] = [
                'title' => get_string("home2_zone_{$key}", 'theme_hikmah'),
                'zone' => "$code \u{00b7} $gmt",
                'text' => self::time_range($start, $end, $tz),
            ];
        }
        return $times;
    }

    /**
     * The first teacher of the course: name, picture (or initials) and credentials. Credentials come from the
     * teacher's "Credentials" profile field (hkcredentials), else from the course's "credentials" field.
     *
     * @param \core_course_list_element $course
     * @param string $credentials text of the optional "credentials" course custom field
     * @return array|null
     */
    private static function teacher(\core_course_list_element $course, string $credentials): ?array {
        global $DB, $PAGE;

        foreach ($course->get_course_contacts() as $contact) {
            $user = \core_user::get_user((int) $contact['user']->id);
            if (!$user || $user->deleted) {
                continue;
            }
            $picture = $user->picture ? (new \user_picture($user))->get_url($PAGE)->out(false) : '';
            $own = $DB->get_field_sql('SELECT d.data
                                         FROM {user_info_data} d
                                         JOIN {user_info_field} f ON f.id = d.fieldid
                                        WHERE f.shortname = ? AND d.userid = ?', ['hkcredentials', $user->id]);
            if (trim(strip_tags((string) $own)) !== '') {
                $credentials = (string) $own;
            }
            return [
                'name' => fullname($user),
                'picture' => $picture,
                'initials' => \core_text::strtoupper(
                    \core_text::substr($user->firstname, 0, 1) . \core_text::substr($user->lastname, 0, 1)
                ),
                'credentials' => trim(strip_tags($credentials)),
            ];
        }
        return null;
    }
}
