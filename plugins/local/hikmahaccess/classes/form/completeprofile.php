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


namespace local_hikmahaccess\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');
require_once($CFG->dirroot . '/user/profile/lib.php');

/**
 * The Hikmah profile questions a student has not answered yet, all required here (first enrolment, 2026-12-09).
 *
 * Custom data: userid, fields (shortnames from \local_hikmahaccess\profilegate::missing_fields()), returnurl.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completeprofile extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        global $CFG, $DB;
        $mform = $this->_form;
        $custom = $this->_customdata;

        $mform->addElement('hidden', 'returnurl', $custom['returnurl']);
        $mform->setType('returnurl', PARAM_LOCALURL);
        $mform->addElement('static', 'intro', '', get_string('completeprofile_intro', 'local_hikmahaccess'));

        foreach ($custom['fields'] as $shortname) {
            $field = $DB->get_record('user_info_field', ['shortname' => $shortname]);
            if (!$field) {
                continue;
            }
            require_once($CFG->dirroot . '/user/profile/field/' . $field->datatype . '/field.class.php');
            $class = 'profile_field_' . $field->datatype;
            $formfield = new $class($field->id, $custom['userid']);
            $formfield->edit_field($mform);
            if ($mform->elementExists($formfield->inputname)) {
                // Not "required" in Moodle's sense (040-profile.php), so the rule is added here.
                $mform->addRule($formfield->inputname, get_string('required'), 'required', null, 'client');
            }
        }
        $this->add_action_buttons(false, get_string('continue'));
    }

    /**
     * Every shown question must be answered; a date of birth left on "Day / Month / Year" (the sent form then has
     * no value, see hook_callbacks::after_config) is refused instead of saving today's date.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        foreach ($this->_customdata['fields'] as $shortname) {
            $name = 'profile_field_' . $shortname;
            $value = $data[$name] ?? null;
            if ($value === null || (is_string($value) && trim($value) === '')) {
                $errors[$name] = get_string('required');
            }
        }
        return $errors;
    }
}
