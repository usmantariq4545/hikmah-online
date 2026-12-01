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
 * Day actions from the course detail page syllabus: show, hide or add a day (POST only).
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use theme_hikmah\local\day_actions;

$courseid = required_param('courseid', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course, false);
if (!data_submitted()) {
    throw new moodle_exception('invalidrequest', 'error');
}
require_sesskey();

$context = context_course::instance($course->id);
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/theme/hikmah/section_action.php', ['courseid' => $course->id]));
$returnurl = new moodle_url('/theme/hikmah/course.php', ['id' => $course->id]);

switch ($action) {
    case 'hide':
    case 'show':
        day_actions::set_visible($course, required_param('sectionid', PARAM_INT), $action === 'show');
        redirect($returnurl);
        break;
    case 'add':
        $section = day_actions::add_day($course);
        redirect(
            new moodle_url('/course/editsection.php', ['id' => $section->id, 'returnurl' => $returnurl->out_as_local_url(false)]),
            get_string('syllabus_dayadded', 'theme_hikmah', $section->name),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
        break;
    default:
        throw new moodle_exception('invalidrequest', 'error');
}
