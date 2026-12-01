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
 * Hook callbacks for local_hikmahsetup.
 *
 * @package    local_hikmahsetup
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        // A course just made on the course form: remember it for its creator.
        'hook' => \core_course\hook\after_form_submission::class,
        'callback' => [\local_hikmahsetup\landing::class, 'after_form_submission'],
    ],
    [
        // The creator's first visit to that course goes to the checklist. Runs before theme_hikmah's
        // course landing (priority 100), which would otherwise send the visit to the current section.
        'hook' => \core_course\hook\before_course_viewed::class,
        'callback' => [\local_hikmahsetup\landing::class, 'before_course_viewed'],
        'priority' => 500,
    ],
];
