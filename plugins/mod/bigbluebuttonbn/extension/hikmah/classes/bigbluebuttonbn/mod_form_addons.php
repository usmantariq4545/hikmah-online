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

namespace bbbext_hikmah\bigbluebuttonbn;

use bbbext_hikmah\local\formats;
use bbbext_hikmah\local\schedule;
use bbbext_hikmah\local\watch;
use stdClass;

/**
 * The activity form shows the class start, not the earlier time the room opens (see mod_instance_helper), and lets
 * a teacher choose which extra recording formats learners may see (see local\formats).
 *
 * @package    bbbext_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_form_addons extends \mod_bigbluebuttonbn\local\extension\mod_form_addons {
    /**
     * "Show extra recording formats to learners": one checkbox per format, all off by default.
     */
    public function add_fields(): void {
        $this->mform->addElement('header', 'hikmahrecordings', get_string('recformats', 'bbbext_hikmah'));
        foreach (formats::EXTRA as $format) {
            $this->mform->addElement(
                'advcheckbox',
                'hikmah_fmt_' . $format,
                $format === 'podcast' ? get_string('recformats_extra', 'bbbext_hikmah') : '',
                get_string('recformat_' . $format, 'bbbext_hikmah')
            );
            $this->mform->setDefault('hikmah_fmt_' . $format, 0);
        }
        $this->mform->addHelpButton('hikmah_fmt_podcast', 'recformats_extra', 'bbbext_hikmah');
    }

    /**
     * Stored opening time (room opens) to the class start the teacher entered.
     *
     * @param array|null $defaultvalues
     */
    public function data_preprocessing(?array &$defaultvalues): void {
        if (!empty($this->bigbluebuttonbndata->id)) {
            foreach (formats::enabled((int) $this->bigbluebuttonbndata->id) as $format) {
                $defaultvalues['hikmah_fmt_' . $format] = 1;
            }
        }
        if (!empty($defaultvalues['openingtime'])) {
            $defaultvalues['openingtime'] = schedule::start((int) $defaultvalues['openingtime']);
        }
    }

    /**
     * Nothing to check.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation(array $data, array $files): array {
        return [];
    }

    /**
     * Nothing to change.
     *
     * @param stdClass $data
     */
    public function data_postprocessing(stdClass &$data): void {
    }

    /**
     * The "attended or watched" rule is set by the course's certificate rules, so the form only says that it applies.
     *
     * @return array
     */
    public function add_completion_rules(): array {
        if (!$this->class_rule()) {
            return [];
        }
        $name = watch::RULE . '_info' . $this->suffix;
        $info = get_string('completionhikmahclass_form', 'bbbext_hikmah', watch::NEEDED);
        $this->mform->addElement('static', $name, '', $info);
        return [$name];
    }

    /**
     * Lets the form be saved with automatic completion when that rule is the only one.
     *
     * @param array $data
     * @return bool
     */
    public function completion_rule_enabled(array $data): bool {
        return $this->class_rule();
    }

    /**
     * Whether this live class uses the rule.
     *
     * @return bool
     */
    private function class_rule(): bool {
        return !empty($this->bigbluebuttonbndata->id) && watch::enabled((int) $this->bigbluebuttonbndata->id);
    }
}
