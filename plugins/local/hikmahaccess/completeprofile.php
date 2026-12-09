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
 * "Complete your profile": the Hikmah profile questions a student still owes, asked once before the first enrolment
 * (owner's decision, 2026-12-09). The enrolment pages send people here (hook_callbacks::after_config).
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/user/profile/lib.php');

require_login(null, false);
if (isguestuser()) {
    redirect(get_login_url());
}

$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
if ($returnurl === '' || strpos($returnurl, '/local/hikmahaccess/completeprofile.php') !== false) {
    $returnurl = (new moodle_url('/my/'))->out(false);
}

$fields = \local_hikmahaccess\profilegate::missing_fields((int) $USER->id);
if (!$fields) {
    redirect($returnurl);
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/hikmahaccess/completeprofile.php', ['returnurl' => $returnurl]));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('completeprofile_title', 'local_hikmahaccess'));
$PAGE->set_heading(get_string('completeprofile_title', 'local_hikmahaccess'));

$form = new \local_hikmahaccess\form\completeprofile($PAGE->url->out(false), [
    'userid' => (int) $USER->id,
    'fields' => $fields,
    'returnurl' => $returnurl,
]);
if ($data = $form->get_data()) {
    $data->id = $USER->id;
    profile_save_data($data);
    \core\event\user_updated::create_from_userid($USER->id)->trigger();
    redirect(
        $returnurl,
        get_string('completeprofile_saved', 'local_hikmahaccess'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// The date of birth starts empty ("Day / Month / Year"), as on Moodle's own profile form.
if (in_array('hkdob', $fields, true) && class_exists('\theme_hikmah\local\blankdates')) {
    \theme_hikmah\local\blankdates::add('profile_field_hkdob', false);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('completeprofile_title', 'local_hikmahaccess'));
$form->display();
echo $OUTPUT->footer();
