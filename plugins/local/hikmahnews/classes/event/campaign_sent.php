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

namespace local_hikmahnews\event;

/**
 * A campaign finished (or was cancelled part-way) in the email tool.
 *
 * @package    local_hikmahnews
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class campaign_sent extends \core\event\base {
    /**
     * Sets the event's fixed data.
     */
    protected function init() {
        $this->data['objecttable'] = \local_hikmahnews\sync::CAMPAIGN;
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_campaign_sent', 'local_hikmahnews');
    }

    /**
     * What happened.
     *
     * @return string
     */
    public function get_description() {
        return "The campaign '{$this->other['subject']}' was sent to {$this->other['sent']} people "
            . "(status: {$this->other['status']}).";
    }

    /**
     * Page to look at.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/local/hikmahnews/index.php');
    }
}
