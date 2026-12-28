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
 * In-portal classroom: shows a BigBlueButton live class or recording inside a Hikmah page.
 *
 * The frame loads the BigBlueButton activity's own join or play address, so the activity's access
 * checks, join log and recording-played event all happen exactly as they do without this page.
 * The BigBlueButton server itself stays on its own host.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_bigbluebuttonbn\instance;
use mod_bigbluebuttonbn\local\exceptions\server_not_available_exception;
use mod_bigbluebuttonbn\meeting;

require_once(__DIR__ . '/../../config.php');

$id = optional_param('id', 0, PARAM_INT);
$bn = optional_param('bn', 0, PARAM_INT);
$rid = optional_param('rid', '', PARAM_TEXT);
$rtype = optional_param('rtype', 'video', PARAM_ALPHANUMEXT);
$group = optional_param('group', -1, PARAM_INT);

$instance = $id ? instance::get_from_cmid($id) : ($bn ? instance::get_from_instanceid($bn) : null);
if (!$instance) {
    throw new moodle_exception('general_error_not_found', 'mod_bigbluebuttonbn', '', $id ?: $bn);
}

$cm = $instance->get_cm();
$course = $instance->get_course();
$context = $instance->get_context();
$viewurl = $instance->get_view_url();
$isrecording = $rid !== '';

require_login($course, true, $cm);

// Learners only get the formats the teacher allows (Video and Slides always); anything else opens the Video.
$formats = \bbbext_hikmah\local\formats::class;
if ($rid !== '' && !has_capability('mod/bigbluebuttonbn:addinstance', $context) && class_exists($formats)) {
    if (!$formats::learner_may($rtype, $formats::enabled((int) $cm->instance))) {
        $rtype = 'video';
    }
}

$pageparams = ['id' => $cm->id];
$frameparams = ['id' => $cm->id];
if ($isrecording) {
    $pageparams += ['rid' => $rid, 'rtype' => $rtype];
    $frameparams += ['action' => 'play', 'rid' => $rid, 'rtype' => $rtype];
} else {
    $frameparams += ['action' => 'join'];
}
if ($group >= 0) {
    $pageparams['group'] = $group;
    $frameparams['group'] = $group;
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/theme/hikmah/classroom.php', $pageparams));
$PAGE->set_pagelayout('classroom');
$PAGE->set_cacheable(false);
$PAGE->set_title(format_string($instance->get_meeting_name()) . ' | ' . format_string($course->fullname));
$PAGE->set_heading(format_string($course->fullname));

// With the in-portal classroom switched off, hand over to the activity page and its own button.
if (!get_config('theme_hikmah', 'embedclassroom')) {
    redirect($viewurl);
}

if ($isrecording) {
    require_capability('mod/bigbluebuttonbn:view', $context);
} else {
    $groupid = groups_get_activity_group($cm, true) ?: null;
    if ($groupid) {
        $instance->set_group_id($groupid);
    }
    $canjoin = $instance->can_join();
    if ($canjoin) {
        try {
            // Ask the BigBlueButton server now: a cached "not running" would wrongly turn people away.
            $canjoin = (bool) meeting::get_meeting_info_for_instance($instance, true)->canjoin;
        } catch (server_not_available_exception $e) {
            // Unknown, so let the join itself decide; the frame shows "could not be opened" if it fails.
            $canjoin = true;
        }
    }
    if (!$canjoin) {
        redirect(
            $viewurl,
            get_string('classroom_notopen', 'theme_hikmah'),
            null,
            \core\output\notification::NOTIFY_INFO
        );
    }
}

$frameurl = new moodle_url('/mod/bigbluebuttonbn/bbb_view.php', $frameparams);

// The frame starts on this site and is redirected to the BigBlueButton server. A bare
// allow="microphone" only covers the frame's starting address, so the browser would refuse the
// microphone and camera to the BigBlueButton page. Grant them to this site and to the server's
// own address explicitly.
$origins = ["'self'"];
$bbburl = (string) \mod_bigbluebuttonbn\local\config::get('server_url');
$bbbparts = parse_url($bbburl);
if (!empty($bbbparts['scheme']) && !empty($bbbparts['host'])) {
    $origins[] = $bbbparts['scheme'] . '://' . $bbbparts['host'] . (empty($bbbparts['port']) ? '' : ':' . $bbbparts['port']);
}
$allowlist = implode(' ', array_unique($origins));
$features = ['camera', 'microphone', 'display-capture', 'fullscreen', 'autoplay', 'clipboard-write', 'speaker-selection'];
$frameallow = implode('; ', array_map(fn($f) => $f . ' ' . $allowlist, $features));

// Classes are named by their order in the course: "Session 1".
$session = \theme_hikmah\local\live_classes::session_number((int) $course->id, (int) $cm->id);
$classname = $session ? \theme_hikmah\local\live_classes::session_label($session)
    : format_string($instance->get_meeting_name());

// A class recording's video plays in our own player, which knows how much the learner has watched; the frame stays as the
// fallback. Other formats, and recordings of other days, open in the frame.
$video = null;
$videos = $isrecording && $rtype === 'video' ? \theme_hikmah\local\live_classes::videos($instance) : [];
if (isset($videos[(int) $rid]) && class_exists(\bbbext_hikmah\local\watch::class) && !isguestuser()) {
    $watch = \bbbext_hikmah\local\watch::class;
    $row = $watch::open(
        (int) $cm->instance,
        (int) $USER->id,
        (int) $rid,
        $videos[(int) $rid]['seconds'],
        array_sum(array_column($videos, 'seconds'))
    );
    $source = \theme_hikmah\local\live_classes::video_source($videos[(int) $rid]['url']);
    $video = [
        'url' => $source['url'],
        'readable' => $source['readable'],
        'plainurl' => $videos[(int) $rid]['url'],
        'cmid' => $cm->id,
        'recordingid' => (int) $rid,
        'position' => (int) $row->position,
        'percent' => $watch::percent((int) $cm->instance, (int) $USER->id),
        'watched' => $watch::watched((int) $cm->instance, (int) $USER->id),
        'needed' => $watch::NEEDED,
        'counts' => $watch::enabled((int) $cm->instance),
    ];
    // The frame's play address would log this; the player does not go through it.
    \mod_bigbluebuttonbn\logger::log_recording_played_event($instance, (int) $rid);
}

// Opened in a way that cannot be counted, in a class where watching counts: say so before anyone watches it all.
$uncounted = '';
if (
    $isrecording && !$video && class_exists(\bbbext_hikmah\local\watch::class)
        && \bbbext_hikmah\local\watch::enabled((int) $cm->instance)
) {
    $uncounted = get_string($rtype === 'video' ? 'recording_notcounted' : 'recording_videoonly', 'theme_hikmah');
}

// Previous and Next lead to the same places as on the course's activity pages.
$nav = [];
if ($isrecording && \core_courseformat\local\linearnavigationsettings::is_linear_navigation_enabled($course)) {
    // Not $OUTPUT: before the page header it is only Moodle's stand-in, which this call refuses.
    $nav = (new \core_courseformat\output\local\linearnavigation\footer_content($cm))
        ->export_for_template($PAGE->get_renderer('core'));
}

$data = [
    'classname' => $classname,
    'coursename' => format_string($course->fullname, true, ['context' => context_course::instance($course->id)]),
    'backurl' => $viewurl->out(false),
    'dashboardurl' => (new moodle_url('/my/'))->out(false),
    'logourl' => $OUTPUT->image_url('logo-light', 'theme_hikmah')->out(false),
    'frameurl' => $frameurl->out(false),
    'frameallow' => $frameallow,
    'isrecording' => $isrecording,
    'video' => $video,
    'uncounted' => $uncounted,
    'previousurl' => $nav['previousurl'] ?? '',
    'nexturl' => $nav['nexturl'] ?? '',
    'motifclass' => 'hk-classroom__motif hk-motif--animate',
];

$PAGE->requires->js_call_amd($video ? 'theme_hikmah/recording' : 'theme_hikmah/classroom', 'init');

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('theme_hikmah/classroom', $data);
echo $OUTPUT->footer();
