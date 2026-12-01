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
 * A course's setup checklist: what is done, what is left, and a button to each Moodle page.
 *
 * @package    local_hikmahsetup
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_hikmahsetup\checklist;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('moodle/course:update', $context);

$url = checklist::url($course->id);

if (optional_param('action', '', PARAM_ALPHA) === 'publish') {
    require_sesskey();
    require_capability('moodle/course:visibility', $context);
    checklist::publish($course->id);
    redirect($url, get_string('published', 'local_hikmahsetup'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('checklist', 'local_hikmahsetup') . ': ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

$items = checklist::items($course);
$done = count(array_filter($items, static fn(array $item): bool => $item['done']));
$total = count($items);
$canpublish = has_capability('moodle/course:visibility', $context);
foreach ($items as &$item) {
    if ($item['key'] === 'visible' && !$item['done'] && $canpublish) {
        $item['publish'] = ['url' => $url->out(false), 'sesskey' => sesskey()];
    } else if ($item['key'] === 'visible' && !$item['done']) {
        $item['links'] = [['url' => (new moodle_url('/course/edit.php', ['id' => $course->id]))->out(false),
            'label' => get_string('action_editcourse', 'local_hikmahsetup')]];
    }
    $item['haslinks'] = !empty($item['links']);
}
unset($item);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_hikmahsetup/checklist', [
    'items' => $items,
    'progress' => get_string('progress', 'local_hikmahsetup', ['done' => $done, 'total' => $total]),
    'done' => $done,
    'total' => $total,
    'percent' => (int) floor($done * 100 / $total),
    'allset' => $done === $total,
    'courseurl' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
]);
echo $OUTPUT->footer();
