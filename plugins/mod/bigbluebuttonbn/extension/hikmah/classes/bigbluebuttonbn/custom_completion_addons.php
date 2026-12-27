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

use bbbext_hikmah\local\watch;

/**
 * Completion rule "attend the class live or watch its recording" (see local\watch).
 *
 * @package    bbbext_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion_addons extends \mod_bigbluebuttonbn\local\extension\custom_completion_addons {
    /**
     * Whether the class counts for this learner.
     *
     * @param string $rule
     * @return int
     */
    public function get_state(string $rule): int {
        return watch::counts((int) $this->cm->instance, $this->userid) ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * The one rule.
     *
     * @return array
     */
    public static function get_defined_custom_rules(): array {
        return [watch::RULE];
    }

    /**
     * What learners read next to the class.
     *
     * @return array
     */
    public function get_custom_rule_descriptions(): array {
        return [watch::RULE => get_string('completionhikmahclass_desc', 'bbbext_hikmah', watch::NEEDED)];
    }

    /**
     * Display order.
     *
     * @return array
     */
    public function get_sort_order(): array {
        return [watch::RULE];
    }
}
