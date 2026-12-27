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
 * Event observers: a scheduled live class gets its attendance session and link; marks can complete a live class.
 *
 * @package    local_hikmahattendance
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\course_module_created',
        'callback' => '\local_hikmahattendance\observer::room_saved',
    ],
    [
        'eventname' => '\core\event\course_module_updated',
        'callback' => '\local_hikmahattendance\observer::room_saved',
    ],
    [
        'eventname' => '\mod_attendance\event\attendance_taken',
        'callback' => '\local_hikmahattendance\observer::marks_taken',
    ],
    [
        'eventname' => '\mod_attendance\event\attendance_taken_by_student',
        'callback' => '\local_hikmahattendance\observer::marks_taken',
    ],
];
