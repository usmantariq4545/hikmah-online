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

/**
 * Second step of the newsletter form in the site footer, for visitors: the email address and "I'm not a robot".
 * On its own page, so Google's script is not loaded on every page that has the footer. Custom data: email, returnurl.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class newssubscribe extends \moodleform {
    /**
     * Whether this person must pass the check: everyone who is not signed in, when the site has reCAPTCHA keys.
     *
     * @return bool
     */
    public static function needed(): bool {
        global $CFG;
        return (!isloggedin() || isguestuser()) && !empty($CFG->recaptchapublickey) && !empty($CFG->recaptchaprivatekey);
    }

    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'returnurl', $this->_customdata['returnurl']);
        $mform->setType('returnurl', PARAM_LOCALURL);
        $mform->addElement('text', 'email', get_string('email'), ['maxlength' => 254, 'autocomplete' => 'email']);
        $mform->setType('email', PARAM_RAW_TRIMMED);
        $mform->setDefault('email', $this->_customdata['email']);
        $mform->addElement('recaptcha', 'recaptcha_element', '');
        $this->add_action_buttons(false, get_string('news_send', 'local_hikmahaccess'));
    }

    /**
     * A valid address, and the reCAPTCHA box confirmed by Google.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!validate_email($data['email'])) {
            $errors['email'] = get_string('news_invalid', 'local_hikmahaccess');
        }
        $response = $this->_form->_submitValues['g-recaptcha-response'] ?? '';
        if (empty($response)) {
            $errors['recaptcha_element'] = get_string('missingrecaptchachallengefield');
        } else if ($this->_form->getElement('recaptcha_element')->verify($response) !== true) {
            // Must be compared with true: verify() returns the error itself, not false, when Google says no.
            $errors['recaptcha_element'] = get_string('incorrectpleasetryagain', 'auth');
        }
        return $errors;
    }
}
