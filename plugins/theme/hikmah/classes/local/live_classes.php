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

use core_text;
use moodle_url;
use stdClass;

/**
 * The call to action under each scheduled live class on a course page: "Join class" before it,
 * "Join now" while it runs, "Watch recording" after it. Only live classes with an opening and
 * closing time count as scheduled; an open-ended room keeps Moodle's own link.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class live_classes {
    /** @var int[] Recording statuses that can be played (processed, notified). */
    private const PLAYABLE = [2, 3];

    /** @var int A recording belongs to a class if it started this long before the room opens (seconds). */
    public const WINDOW_BEFORE = HOURSECS;

    /** @var int ... and up to this long after the room closes (seconds). */
    public const WINDOW_AFTER = 3 * HOURSECS;

    /** @var int Room with an opening time but no closing time: the window ends this long after opening (seconds). */
    public const WINDOW_OPEN_ENDED = 12 * HOURSECS;

    /**
     * Each live class of a course numbered by its opening time: course module id => 1, 2, 3...
     *
     * Rooms without an opening time get no number. A tie goes to the lower course module id. The numbers
     * follow the dates, so moving a class renumbers the course. One query: lists call this once.
     *
     * @param int $courseid
     * @return array<int, int> cm id => session number
     */
    public static function session_numbers(int $courseid): array {
        global $DB;
        $rows = $DB->get_records_sql(
            'SELECT cm.id AS cmid, b.openingtime
               FROM {bigbluebuttonbn} b
               JOIN {course_modules} cm ON cm.instance = b.id
               JOIN {modules} m ON m.id = cm.module AND m.name = :mod
              WHERE b.course = :course AND b.openingtime > 0 AND cm.deletioninprogress = 0
           ORDER BY b.openingtime ASC, cm.id ASC',
            ['mod' => 'bigbluebuttonbn', 'course' => $courseid]
        );
        $numbers = [];
        foreach (array_keys($rows) as $cmid) {
            $numbers[(int) $cmid] = count($numbers) + 1;
        }
        return $numbers;
    }

    /**
     * The number of one live class in its course (1 = earliest), or null when it has no opening time.
     *
     * @param int $courseid
     * @param int $cmid
     * @return int|null
     */
    public static function session_number(int $courseid, int $cmid): ?int {
        return self::session_numbers($courseid)[$cmid] ?? null;
    }

    /**
     * "Session 2", or "Session 2 · $suffix" when a suffix is given.
     *
     * @param int $number
     * @param string $suffix
     * @return string
     */
    public static function session_label(int $number, string $suffix = ''): string {
        $label = get_string('live_session', 'theme_hikmah', $number);
        return $suffix === '' ? $label : $label . ' · ' . $suffix;
    }

    /**
     * Button HTML per course module id, for the live classes the user can see.
     *
     * @param stdClass $course
     * @param int|null $now for tests
     * @return array<int, array{state: string, dates: string, html: string, title?: string}>
     */
    public static function for_course(stdClass $course, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $cms = array_filter(get_fast_modinfo($course)->get_instances_of('bigbluebuttonbn'), fn($cm) => $cm->uservisible);
        if (!$cms) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($cms));
        $rooms = $DB->get_records_select(
            'bigbluebuttonbn',
            "id $insql AND openingtime > 0",
            $params,
            '',
            'id, openingtime, closingtime'
        );
        foreach ($rooms as $room) {
            // A class with no end time counts as open-ended, so every path agrees with the class page.
            $room->closingtime = self::end((int) $room->openingtime, (int) $room->closingtime);
        }
        if (!$rooms) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($rooms));
        $recordings = [];
        foreach (
            $DB->get_records_select(
                'bigbluebuttonbn_recordings',
                "bigbluebuttonbnid $insql",
                $params,
                'timecreated DESC',
                'id, bigbluebuttonbnid, status, timecreated'
            ) as $recording
        ) {
            $recordings[$recording->bigbluebuttonbnid][] = $recording;
        }
        $embed = (bool) get_config('theme_hikmah', 'embedclassroom');
        $numbers = self::session_numbers((int) $course->id);

        $out = [];
        foreach ($rooms as $room) {
            $cm = $cms[$room->id];
            $session = $numbers[$cm->id] ?? null;
            $named = $session ? ['title' => self::session_label($session)] : [];
            $joinurl = $embed ? new moodle_url('/theme/hikmah/classroom.php', ['id' => $cm->id])
                : new moodle_url('/mod/bigbluebuttonbn/view.php', ['id' => $cm->id]);
            $dates = self::dates($room, $now);
            if ($now < $room->openingtime) {
                $out[$cm->id] = $named + ['state' => 'upcoming', 'dates' => $dates,
                    'html' => self::chip('upcoming', get_string('live_upcoming', 'theme_hikmah'))
                        . self::button($joinurl, get_string('live_join', 'theme_hikmah'), 'hk-btn--ghost')];
                continue;
            }
            if ($now <= $room->closingtime) {
                $out[$cm->id] = $named + ['state' => 'live', 'dates' => $dates,
                    'html' => self::chip('live', get_string('dash_livenow', 'theme_hikmah'))
                        . self::button($joinurl, get_string('live_joinnow', 'theme_hikmah'), 'hk-btn--sun')];
                continue;
            }
            $inside = self::in_window($recordings[$room->id] ?? [], (int) $room->openingtime, (int) $room->closingtime);
            $choice = self::choose(
                $room->openingtime,
                $room->closingtime,
                $inside,
                $now,
                0,
                self::lengths((int) $cm->id, $inside)
            );
            if ($choice['state'] === 'ready') {
                $playurl = $embed
                    ? new moodle_url(
                        '/theme/hikmah/classroom.php',
                        ['id' => $cm->id, 'rid' => $choice['rid'], 'rtype' => 'video']
                    )
                    : new moodle_url('/mod/bigbluebuttonbn/view.php', ['id' => $cm->id]);
                $html = self::button($playurl, get_string('live_watch', 'theme_hikmah'), '');
            } else {
                $html = '<span class="hk-livecta__note">' . get_string(
                    $choice['state'] === 'none' ? 'live_norecording' : 'live_processing',
                    'theme_hikmah'
                ) . '</span>';
            }
            $out[$cm->id] = ['state' => 'done', 'dates' => $dates,
                'title' => $session ? self::session_label($session, get_string('live_recordingtitle', 'theme_hikmah'))
                    : get_string('live_recordingtitle', 'theme_hikmah'),
                'html' => self::chip('done', get_string('live_held', 'theme_hikmah')) . $html];
        }
        return $out;
    }

    /**
     * "Starts: Sat 21 Nov, 6:00 PM · Duration: 1 hour" (or "Started: …") in place of Moodle's Opens/Closes.
     *
     * @param stdClass $room with openingtime and closingtime
     * @param int|null $now for tests
     * @return string HTML
     */
    public static function dates(stdClass $room, ?int $now = null): string {
        $now = $now ?? time();
        $start = self::start($room);
        return '<span>' . get_string(
            $now > $room->closingtime ? 'live_started' : 'live_starts',
            'theme_hikmah',
            userdate($start, get_string('live_dateformat', 'theme_hikmah'))
        ) . '</span> · <span>'
            . get_string('live_duration', 'theme_hikmah', format_time($room->closingtime - $start)) . '</span>';
    }

    /**
     * Seconds a live room opens before its class starts (bbbext_hikmah \local\schedule; 0 without it).
     *
     * @return int
     */
    public static function early(): int {
        return (int) get_config('bbbext_hikmah', 'earlyopen');
    }

    /**
     * When the class starts: the room's opening time plus early(). Joining is open from the opening time.
     *
     * @param stdClass $room with openingtime
     * @return int
     */
    public static function start(stdClass $room): int {
        return (int) $room->openingtime > 0 ? (int) $room->openingtime + self::early() : 0;
    }

    /**
     * When a class ends: its closing time, or WINDOW_OPEN_ENDED after it opens when none is set.
     *
     * @param int $opening room opening time
     * @param int $closing room closing time (0 = none set)
     * @return int
     */
    public static function end(int $opening, int $closing): int {
        return $closing > $opening ? $closing : $opening + self::WINDOW_OPEN_ENDED;
    }

    /**
     * The window in which a recording belongs to a class, or null without a schedule.
     *
     * @param int $opening
     * @param int $closing
     * @return array|null [from, to]
     */
    public static function window(int $opening, int $closing): ?array {
        if ($opening <= 0) {
            return null;
        }
        $end = $closing > $opening ? $closing : $opening + self::WINDOW_OPEN_ENDED;
        return [$opening - self::WINDOW_BEFORE, $end + self::WINDOW_AFTER];
    }

    /**
     * Only the recordings that started inside the class's window (a room is reused on other days).
     * Everything is kept when the room has no schedule.
     *
     * @param stdClass[] $recordings rows with id and timecreated
     * @param int $opening room opening time
     * @param int $closing room closing time
     * @return stdClass[] same order, same keys
     */
    public static function in_window(array $recordings, int $opening, int $closing): array {
        $window = self::window($opening, $closing);
        if ($window === null) {
            return $recordings;
        }
        return array_filter(
            $recordings,
            fn($r) => (int) $r->timecreated >= $window[0] && (int) $r->timecreated <= $window[1]
        );
    }

    /**
     * Lengths of a room's recordings from BigBlueButton's metadata. Asked for only when there is more than one
     * playable recording to choose between.
     *
     * @param int $cmid the live class
     * @param stdClass[] $recordings recording rows of the class, each with status
     * @return int[] recording id => seconds; empty when not needed or the server does not answer
     */
    private static function lengths(int $cmid, array $recordings): array {
        $playable = array_filter($recordings, fn($r) => in_array((int) $r->status, self::PLAYABLE, true));
        if (count($playable) < 2) {
            return [];
        }
        $lengths = [];
        try {
            $instance = \mod_bigbluebuttonbn\instance::get_from_cmid($cmid);
            foreach (\mod_bigbluebuttonbn\recording::get_recordings_for_instance($instance) as $recording) {
                // Both times are in milliseconds.
                $seconds = intdiv((int) $recording->get('endtime') - (int) $recording->get('starttime'), 1000);
                if ($seconds > 0) {
                    $lengths[(int) $recording->get('id')] = $seconds;
                }
            }
        } catch (\Throwable $e) {
            debugging('Hikmah recording lengths failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $lengths;
    }

    /**
     * The video files of a class's own recordings (inside the class window, published, longer than 0 minutes), for our
     * own player.
     *
     * @param \mod_bigbluebuttonbn\instance $instance
     * @return array recording id => [url, seconds]; empty when the server does not answer
     */
    public static function videos(\mod_bigbluebuttonbn\instance $instance): array {
        global $DB;
        $room = $DB->get_record('bigbluebuttonbn', ['id' => $instance->get_instance_id()], 'openingtime, closingtime', MUST_EXIST);
        $videos = [];
        try {
            $recordings = \mod_bigbluebuttonbn\recording::get_recordings_for_instance($instance);
            $rows = array_map(static fn($r) => (object) ['id' => (int) $r->get('id'),
                'timecreated' => (int) $r->get('timecreated')], $recordings);
            $inside = self::in_window($rows, (int) $room->openingtime, (int) $room->closingtime);
            foreach (array_intersect_key($recordings, $inside) as $r) {
                $minutes = 0;
                foreach ((array) $r->get('playbacks') as $key => $playback) {
                    $minutes = ($playback['type'] ?? $key) === 'video' ? (int) ($playback['length'] ?? 0) : $minutes;
                }
                $page = $minutes > 0 && $r->get('published') ? (string) $r->get_remote_playback_url('video') : '';
                // BigBlueButton's video format is a page with this file beside it.
                if (preg_match('~^https://[^?#]+$~', $page)) {
                    $videos[(int) $r->get('id')] = ['url' => rtrim($page, '/') . '/video-0.m4v', 'seconds' => $minutes * MINSECS];
                }
            }
        } catch (\Throwable $e) {
            debugging('Hikmah recording videos failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $videos;
    }

    /**
     * Where a recording's video file really is, and whether our player may read its picture (to hide the empty bars).
     *
     * The recording server answers with a redirect that carries no permission; the file behind it does. When the check
     * fails, the address stays as it was and the video plays with its bars.
     *
     * @param string $url
     * @return array{url: string, readable: bool}
     */
    public static function video_source(string $url): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->head($url, [], ['CURLOPT_TIMEOUT' => 4, 'CURLOPT_CONNECTTIMEOUT' => 2]);
        $info = $curl->get_info();
        $final = (string) ($info['url'] ?? '');
        $headers = array_change_key_case((array) $curl->getResponse());
        $readable = !$curl->get_errno() && (int) ($info['http_code'] ?? 0) === 200 && str_starts_with($final, 'https://')
            && ($headers['access-control-allow-origin'] ?? '') === '*';
        return ['url' => $readable ? $final : $url, 'readable' => $readable];
    }

    /**
     * Which stage a scheduled class is in, and which recording to open once it is over.
     *
     * "upcoming" and "live" keep the Join button. After the class: "ready" (rid = longest playable
     * recording, so a short re-join after class does not beat the class itself; the newest one when no
     * length is known), "preparing" (recordings exist but none can be played yet) or "none" (no recording).
     * With $grace seconds, a class that ended less than that long ago and has no recording yet is
     * "preparing" rather than "none", because BigBlueButton adds the recording some time after the end.
     *
     * @param int $opening room opening time
     * @param int $closing room closing time
     * @param stdClass[] $recordings recordings of the room, newest first, each with id and status
     * @param int $now current time
     * @param int $grace seconds after the end during which a missing recording still counts as being prepared
     * @param int[] $lengths recording id => length in seconds, where known
     * @return array{state: string, rid: int}
     */
    public static function choose(
        int $opening,
        int $closing,
        array $recordings,
        int $now,
        int $grace = 0,
        array $lengths = []
    ): array {
        if ($now < $opening) {
            return ['state' => 'upcoming', 'rid' => 0];
        }
        if ($now <= $closing) {
            return ['state' => 'live', 'rid' => 0];
        }
        $rid = 0;
        $best = -1;
        foreach ($recordings as $recording) {
            if (!in_array((int) $recording->status, self::PLAYABLE, true)) {
                continue;
            }
            $length = $lengths[(int) $recording->id] ?? 0;
            if ($length > $best) {
                [$rid, $best] = [(int) $recording->id, $length];
            }
        }
        if ($rid) {
            return ['state' => 'ready', 'rid' => $rid];
        }
        $preparing = $recordings || $now - $closing < $grace;
        return ['state' => $preparing ? 'preparing' : 'none', 'rid' => 0];
    }

    /**
     * A recording's length the way learners read it: "1h 49m", "2h", "45m".
     *
     * @param int $minutes
     * @return string
     */
    public static function duration_label(int $minutes): string {
        $minutes = max(0, $minutes);
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        if ($h === 0) {
            return get_string('live_dur_m', 'theme_hikmah', $m);
        }
        return $m === 0 ? get_string('live_dur_h', 'theme_hikmah', $h)
            : get_string('live_dur_hm', 'theme_hikmah', ['h' => $h, 'm' => $m]);
    }

    /**
     * A recording's readable name: "The World Behind an Islamic Ruling – Mon 14 Dec 2026".
     *
     * @param string $classname the class title
     * @param int $start when the class started
     * @param int|null $session the class's session number: "Session 1 – Mon 14 Dec 2026"
     * @return string
     */
    public static function recording_name(string $classname, int $start, ?int $session = null): string {
        return get_string('live_recname', 'theme_hikmah', [
            'name' => $session ? self::session_label($session) : $classname,
            'date' => userdate($start, get_string('live_recdateformat', 'theme_hikmah')),
        ]);
    }

    /**
     * The one-line schedule for a class's own page: "Mon 14 Dec 2026 · 07:55 PM–09:00 PM" in the viewer's time zone.
     *
     * @param stdClass $room with openingtime and closingtime
     * @return string
     */
    public static function schedule_line(stdClass $room): string {
        $start = self::start($room);
        $time = get_string('strftimetime', 'langconfig');
        $date = userdate($start, get_string('live_recdateformat', 'theme_hikmah'));
        if ((int) $room->closingtime <= (int) $room->openingtime) {
            // No end time saved: say when it started and nothing more.
            return $date . ' · ' . userdate($start, $time);
        }
        return get_string('live_schedule', 'theme_hikmah', [
            'date' => $date,
            'from' => userdate($start, $time),
            'to' => userdate((int) $room->closingtime, $time),
        ]);
    }

    /**
     * Script that tidies a class's description: it drops the stale "The recording appears here a few hours after
     * the class." and any typed "... is live here on <date> ..." sentence (the schedule line says it). Display only,
     * nothing is saved; works on text nodes, once.
     *
     * @return string A script element.
     */
    public static function intro_script(): string {
        $cfg = ['stale' => get_string('live_staleintro', 'theme_hikmah')];
        $js = <<<'JS'
(function(d,c){
var e=d.querySelector('#intro,.activity-description');
if(!e||e.hasAttribute('data-hk-intro')){return;}e.setAttribute('data-hk-intro','1');
var live=/\s*[^.!?]*\blive here on\b[^.!?]*[.!?]?/i;
var w=d.createTreeWalker(e,NodeFilter.SHOW_TEXT),n,list=[];
while((n=w.nextNode())){list.push(n);}
list.forEach(function(t){var v=t.nodeValue;if(v.indexOf(c.stale)>-1){v=v.split(c.stale).join('');}
v=v.replace(live,'');if(v!==t.nodeValue){t.nodeValue=v;}});
if(!e.textContent.trim()&&!e.querySelector('img,video,iframe,audio')){e.style.display='none';}})(document,
JS;
        return '<script>' . $js . json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');</script>';
    }

    /**
     * The recordings list learners see on a class's page, built here instead of patching core's table:
     * one row per playable recording of this class (inside the class window, longer than 0 minutes) with
     * "Session N – date" linking to the video, a small Slides link, the date and the length.
     *
     * Returns '' for people who can edit the activity, and when the list cannot be built (core's table then stays).
     * A script puts the list in front of core's table and hides that table.
     *
     * @param \moodle_page $page the class page
     * @return string HTML with a small script, or ''
     */
    public static function learner_list(\moodle_page $page): string {
        global $DB;
        if (!$page->cm || has_capability('mod/bigbluebuttonbn:addinstance', $page->context)) {
            return '';
        }
        try {
            $room = $DB->get_record('bigbluebuttonbn', ['id' => $page->cm->instance], 'id, name, openingtime, closingtime');
            if (!$room || $room->openingtime <= 0) {
                return '';
            }
            $rows = $DB->get_records(
                'bigbluebuttonbn_recordings',
                ['bigbluebuttonbnid' => $room->id],
                '',
                'id, status, timecreated'
            );
            $inside = self::in_window($rows, (int) $room->openingtime, (int) $room->closingtime);
            $instance = \mod_bigbluebuttonbn\instance::get_from_cmid((int) $page->cm->id);
            $recordings = \mod_bigbluebuttonbn\recording::get_recordings_for_instance($instance);
            if (!$recordings && $inside) {
                // The server did not answer (or lists nothing) although the site knows of recordings: core's table decides.
                return '';
            }
            $items = self::list_items($recordings, $inside, $page, $room);
        } catch (\Throwable $e) {
            debugging('Hikmah recordings list failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return '';
        }
        $html = self::list_html($items);
        $js = '(function(d,h){if(d.querySelector("[data-hk-reclist]")){return;}var t=d.createElement("template");'
            . 't.innerHTML=h;var el=t.content.firstElementChild;var o=d.querySelector(".mod_bigbluebuttonbn_recordings_table");'
            . 'var m=d.querySelector("#region-main [role=main]")||d.getElementById("region-main");'
            . 'if(o&&o.parentNode){o.parentNode.insertBefore(el,o);}else if(m){m.appendChild(el);}else{return;}'
            . 'd.body.classList.add("hk-reclist-on");})(document,';
        return '<script>' . $js . json_encode($html, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');</script>';
    }

    /**
     * The rows of the learner list, newest class first.
     *
     * @param \mod_bigbluebuttonbn\recording[] $recordings core's recordings of the room
     * @param array $inside recording rows inside the class window (by id)
     * @param \moodle_page $page
     * @param stdClass $room
     * @return array list of [title, date, length, video, slides] (urls as strings, '' when none)
     */
    private static function list_items(array $recordings, array $inside, \moodle_page $page, stdClass $room): array {
        $embed = (bool) get_config('theme_hikmah', 'embedclassroom');
        $hidden = class_exists(\bbbext_hikmah\local\formats::class)
            ? \bbbext_hikmah\local\formats::hidden_for_learners(\bbbext_hikmah\local\formats::enabled((int) $room->id)) : [];
        $session = self::session_number((int) $page->course->id, (int) $page->cm->id);
        $items = [];
        foreach ($recordings as $recording) {
            $id = (int) $recording->get('id');
            if (
                !isset($inside[$id]) || !in_array((int) $inside[$id]->status, self::PLAYABLE, true)
                    || !$recording->get('published')
            ) {
                continue;
            }
            $urls = [];
            $minutes = 0;
            foreach ((array) $recording->get('playbacks') as $key => $playback) {
                $type = (string) ($playback['type'] ?? $key);
                $url = $playback['url'] ?? '';
                $urls[$type] = $url instanceof moodle_url ? $url->out(false) : (string) $url;
                $minutes = max($minutes, (int) ($playback['length'] ?? 0));
            }
            if ($minutes <= 0) {
                continue;
            }
            $link = static function (string $type) use ($embed, $page, $id, $urls, $hidden): string {
                if (!isset($urls[$type]) || in_array($type, $hidden, true)) {
                    return '';
                }
                return $embed
                    ? (new moodle_url('/theme/hikmah/classroom.php', ['id' => $page->cm->id, 'rid' => $id, 'rtype' => $type]))
                        ->out(false)
                    : $urls[$type];
            };
            $started = (int) $recording->get('starttime');
            $started = $started > 100000000000 ? intdiv($started, 1000) : $started; // BigBlueButton counts milliseconds.
            $started = $started > 0 ? $started : (int) $inside[$id]->timecreated;
            $items[] = [
                'time' => $started,
                // The date has its own column.
                'title' => $session ? self::session_label($session) : format_string($room->name),
                'date' => userdate($started, get_string('live_recdateformat', 'theme_hikmah')),
                'length' => self::duration_label($minutes),
                'video' => $link('video') ?: $link('presentation'),
                'slides' => $link('video') !== '' ? $link('presentation') : '',
            ];
        }
        usort($items, static fn(array $a, array $b): int => $b['time'] <=> $a['time']);
        return $items;
    }

    /**
     * The learner list's markup.
     *
     * @param array $items from list_items()
     * @return string
     */
    private static function list_html(array $items): string {
        $out = '<div class="hk-reclist" data-hk-reclist="1"><h4 class="hk-reclist__heading">'
            . s(get_string('live_recordings', 'theme_hikmah')) . '</h4>';
        if (!$items) {
            return $out . '<p class="hk-reclist__empty">' . s(get_string('live_norecordings', 'theme_hikmah')) . '</p></div>';
        }
        $out .= '<table class="hk-reclist__table"><thead><tr><th scope="col">' . s(get_string('live_col_title', 'theme_hikmah'))
            . '</th><th scope="col">' . s(get_string('live_col_date', 'theme_hikmah'))
            . '</th><th scope="col">' . s(get_string('live_col_length', 'theme_hikmah')) . '</th></tr></thead><tbody>';
        foreach ($items as $item) {
            $title = s($item['title']);
            $title = $item['video'] !== '' ? '<a href="' . s($item['video']) . '">' . $title . '</a>' : $title;
            $slides = $item['slides'] !== ''
                ? '<a class="hk-reclist__slides" href="' . s($item['slides']) . '">'
                    . s(get_string('live_recslides', 'theme_hikmah')) . '</a>' : '';
            $out .= '<tr><td class="hk-reclist__title">' . $title . $slides . '</td><td class="hk-reclist__date">'
                . s($item['date']) . '</td><td class="hk-reclist__length">' . s($item['length']) . '</td></tr>';
        }
        return $out . '</tbody></table></div>';
    }

    /**
     * Script for a class's own page (mod/bigbluebuttonbn/view.php): after the class, "Join session"
     * becomes "Watch now" (newest playable recording, in the classroom page) or "Recording is being
     * prepared"; recordings get readable names and durations. Empty when nothing applies.
     *
     * People who can edit the activity keep the Join button and get Watch now beside it.
     *
     * @param \moodle_page $page
     * @param int|null $now for tests
     * @return string a <script> element, or ''
     */
    public static function view_script(\moodle_page $page, ?int $now = null): string {
        global $DB;
        $now = $now ?? time();
        if (!$page->cm) {
            return '';
        }
        $room = $DB->get_record('bigbluebuttonbn', ['id' => $page->cm->instance], 'id, name, openingtime, closingtime');
        if (!$room || $room->openingtime <= 0) {
            return '';
        }
        // A class with no end time counts as open-ended: it ends WINDOW_OPEN_ENDED after it opens.
        $closing = self::end((int) $room->openingtime, (int) $room->closingtime);
        if ($now <= $closing) {
            return '';
        }
        $recordings = array_values($DB->get_records(
            'bigbluebuttonbn_recordings',
            ['bigbluebuttonbnid' => $room->id],
            'timecreated DESC',
            'id, status, timecreated'
        ));
        $recordings = array_values(self::in_window($recordings, (int) $room->openingtime, (int) $room->closingtime));
        $lengths = self::lengths((int) $page->cm->id, $recordings);
        $choice = self::choose((int) $room->openingtime, $closing, $recordings, $now, 6 * HOURSECS, $lengths);
        $embed = (bool) get_config('theme_hikmah', 'embedclassroom');
        $editor = has_capability('mod/bigbluebuttonbn:addinstance', $page->context);
        $cfg = [
            'name' => self::recording_name(
                format_string($room->name),
                self::start($room),
                self::session_number((int) $page->course->id, (int) $page->cm->id)
            ),
            'cta' => null,
            // Teachers get readable names in core's table; learners get their own list (learner_list()).
            'rows' => $editor,
        ];
        if ($embed && in_array($choice['state'], ['ready', 'preparing', 'none'], true)) {
            // Once the recording is ready, Watch now replaces Join for everyone, teachers included.
            $keepjoin = $editor && $choice['state'] !== 'ready';
            $cfg['cta'] = [
                'keepjoin' => $keepjoin,
                'url' => $choice['state'] === 'ready' ? (new moodle_url(
                    '/theme/hikmah/classroom.php',
                    ['id' => $page->cm->id, 'rid' => $choice['rid'], 'rtype' => 'video']
                ))->out(false) : '',
                'label' => get_string($choice['state'] === 'ready' ? 'live_watchnow' : 'live_processing', 'theme_hikmah'),
            ];
        }
        // Markup (captured from the live page): the YUI datatable renders after load, its cells carry
        // yui3-datatable-col-<recording|duration|...>; the Join button sits in #bigbluebuttonbn-room-view-action-buttons.
        $js = <<<'JS'
(function(d,c){
var done='data-hk-rec';
function setText(td,text){var w=d.createTreeWalker(td,NodeFilter.SHOW_TEXT);var n;
while((n=w.nextNode())){if(n.nodeValue.trim()){n.nodeValue=text;return;}}}
function rows(){d.querySelectorAll('table.yui3-datatable-table tbody tr').forEach(function(tr){
if(tr.hasAttribute(done)){return;}var name=tr.querySelector('td.yui3-datatable-col-recording');
if(!name){return;}
setText(name,c.name);
tr.setAttribute(done,'1');});}
function cta(){var k=c.cta;if(!k||d.querySelector('[data-hk-watchnow]')){return;}
var box=d.getElementById('bigbluebuttonbn-room-view-action-buttons');
var joins=d.querySelectorAll('a[data-action="join"]');var el;
if(k.url){el=d.createElement('a');el.className='btn btn-primary bbb-btn-action m-1';el.href=k.url;}
else{el=d.createElement('p');el.className='hk-livecta__note m-1';}
el.setAttribute('data-hk-watchnow','1');el.textContent=k.label;
if(!k.keepjoin){joins.forEach(function(x){x.style.display='none';});}
else if(!k.url){return;}
if(box){box.insertBefore(el,box.firstChild);return;}
if(!k.keepjoin||k.url){var m=d.querySelector('#region-main [role="main"]')||d.querySelector('#region-main');
if(m){var h=m.querySelector('.activity-header');m.insertBefore(el,h?h.nextSibling:m.firstChild);}}}
function run(){if(c.rows){rows();}cta();}
new MutationObserver(run).observe(d.body,{childList:true,subtree:true});run();})(document,
JS;
        return '<script>' . $js . json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');</script>';
    }

    /**
     * Script for the recordings table on a live class page (any page of the activity, any time of the class).
     * Core draws the table in the browser with English text, so this re-words it in the page language: the date
     * (Intl, from the html lang), the duration (theme strings) and the "No recordings yet." message. The only
     * English it reads is core's own date format, to turn it back into a date.
     *
     * It also shows only this class's recordings: a room reused on other days lists them all, so rows outside the
     * class window (in_window()) and 0-minute recordings are hidden from learners. Teachers keep every row; the
     * ones from other sessions get an "Other session" label. Rows are matched by the recording id in their
     * playback links (recording-play-<format>-<id>). Without a schedule nothing is hidden.
     *
     * @param \moodle_page|null $page the class page (null: no row filtering)
     * @return string A script element.
     */
    public static function table_script(?\moodle_page $page = null): string {
        global $DB;
        $allow = null;
        $teacher = false;
        if ($page && $page->cm) {
            $room = $DB->get_record('bigbluebuttonbn', ['id' => $page->cm->instance], 'id, openingtime, closingtime');
            if ($room && self::window((int) $room->openingtime, (int) $room->closingtime) !== null) {
                $rows = $DB->get_records('bigbluebuttonbn_recordings', ['bigbluebuttonbnid' => $room->id], '', 'id, timecreated');
                $inside = self::in_window($rows, (int) $room->openingtime, (int) $room->closingtime);
                $allow = array_map('intval', array_keys($inside));
                $teacher = has_capability('mod/bigbluebuttonbn:addinstance', $page->context);
            }
        }
        $cfg = [
            'allow' => $allow,
            'teacher' => $teacher,
            'other' => get_string('live_othersession', 'theme_hikmah'),
            'min' => [
                'h' => get_string('live_dur_h', 'theme_hikmah', '{h}'),
                'm' => get_string('live_dur_m', 'theme_hikmah', '{m}'),
                'hm' => get_string('live_dur_hm', 'theme_hikmah', ['h' => '{h}', 'm' => '{m}']),
            ],
            'empty' => get_string('live_norecordings', 'theme_hikmah'),
        ];
        $js = <<<'JS'
(function(d,c){
var mon={jan:0,feb:1,mar:2,apr:3,may:4,jun:5,jul:6,aug:7,sep:8,oct:9,nov:10,dec:11};
var re=/^(\w+), (\w+) (\d{1,2}), (\d{4})$/;
function lang(){return (d.documentElement.lang||'en').replace(/_/g,'-');}
function setText(td,text){var w=d.createTreeWalker(td,NodeFilter.SHOW_TEXT);var n;
while((n=w.nextNode())){if(n.nodeValue.trim()){n.nodeValue=text;return;}}}
function date(td){if(td.hasAttribute('data-hk-date')){return;}
var m=re.exec(td.textContent.trim());if(!m){return;}td.setAttribute('data-hk-date','1');
var i=mon[m[2].slice(0,3).toLowerCase()];
if(i===undefined){return;}try{td.textContent=new Intl.DateTimeFormat(lang(),{weekday:'short',day:'numeric',
month:'short',year:'numeric'}).format(new Date(+m[4],i,+m[3]));}catch(e){}}
function human(td){var m=/^\s*(\d+)\s*(min\w*)?\s*$/i.exec(td.textContent);if(!m){return;}
td.setAttribute('data-hk-min',m[1]);var n=+m[1],h=Math.floor(n/60),r=n%60;var f=h===0?c.min.m:(r===0?c.min.h:c.min.hm);
setText(td,f.replace('{h}',h).replace('{m}',r));}
function rid(tr){var a=tr.querySelector('a[id^="recording-play-"]');
return a?+a.id.replace(/^.*-/,''):0;}
function mine(){var t='.mod_bigbluebuttonbn_recordings_table ';var w=d.querySelector('.mod_bigbluebuttonbn_recordings_table');
if(!w||c.allow===null){return;}var hid=0,vis=0;
d.querySelectorAll(t+'tbody.yui3-datatable-data tr').forEach(function(tr){var id=rid(tr);if(!id){return;}
var dur=tr.querySelector('td.yui3-datatable-col-duration');var zero=dur&&dur.getAttribute('data-hk-min')==='0';
var out=c.allow.indexOf(id)<0;
if(c.teacher){if(out&&!tr.hasAttribute('data-hk-other')){tr.setAttribute('data-hk-other','1');tr.style.opacity='.6';
var n=tr.querySelector('td.yui3-datatable-col-recording');if(n){var b=d.createElement('span');b.className='badge bg-secondary ms-2';
b.textContent=c.other;n.appendChild(b);}}return;}
if(out||zero){tr.style.display='none';hid++;}else{vis++;}});
var p=w.parentNode.querySelector('[data-hk-none]');var pg=w.querySelectorAll('.yui3-paginator,.yui3-datatable-paginator');
if(hid&&!vis){if(!p){p=d.createElement('p');p.setAttribute('data-hk-none','1');p.className='text-muted my-3';
p.textContent=c.empty;w.parentNode.insertBefore(p,w.nextSibling);}
w.querySelectorAll('table').forEach(function(x){x.style.display='none';});pg.forEach(function(x){x.style.display='none';});}}
function f(){var t='.mod_bigbluebuttonbn_recordings_table ';d.querySelectorAll(t+'td').forEach(date);
d.querySelectorAll(t+'td.yui3-datatable-col-duration').forEach(human);mine();
d.querySelectorAll(t+'.yui3-datatable-message-visible .yui3-datatable-message-content').forEach(function(x){
if(x.textContent.trim()!==c.empty){x.textContent=c.empty;}x.setAttribute('data-hk-empty','1');});}
new MutationObserver(f).observe(d.body,{childList:true,subtree:true});f();})(document,
JS;
        return '<script>' . $js . json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');</script>';
    }

    /**
     * A status chip.
     *
     * @param string $state
     * @param string $label
     * @return string
     */
    private static function chip(string $state, string $label): string {
        return '<span class="hk-livecta__chip hk-livecta__chip--' . $state . '">' . s($label) . '</span>';
    }

    /**
     * A small Hikmah button.
     *
     * @param moodle_url $url
     * @param string $label
     * @param string $modifier
     * @return string
     */
    private static function button(moodle_url $url, string $label, string $modifier): string {
        return '<a class="hk-btn hk-btn--sm ' . $modifier . '" href="' . $url->out() . '">' . s($label) . '</a>';
    }

    /**
     * The heading of a live class's own page (editors keep the real name): "Session 1 · Class recording" once held,
     * "Session 1" before, and plain "Class recording" for a held class without a number. Otherwise null.
     *
     * @param \moodle_page $page
     * @return string|null
     */
    public static function held_title(\moodle_page $page): ?string {
        global $DB;
        if ($page->pagetype !== 'mod-bigbluebuttonbn-view' || !$page->cm || $page->user_is_editing()) {
            return null;
        }
        $room = $DB->get_record('bigbluebuttonbn', ['id' => $page->cm->instance], 'openingtime, closingtime');
        if (!$room || $room->openingtime <= 0) {
            return null;
        }
        $session = self::session_number((int) $page->course->id, (int) $page->cm->id);
        $held = time() > self::end((int) $room->openingtime, (int) $room->closingtime);
        $rec = get_string('live_recordingtitle', 'theme_hikmah');
        if ($session) {
            return $held ? self::session_label($session, $rec) : self::session_label($session);
        }
        return $held ? $rec : null;
    }
}
