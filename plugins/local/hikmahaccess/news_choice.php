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
 * Saves the answer to the news question on the dashboard (theme_hikmah/dashboard), then goes back there.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

require_login(null, false);
require_sesskey();
$yes = required_param('news', PARAM_BOOL);
$message = null;
// Not for guests, nor for an administrator logged in as someone else: the answer must be the person's own.
if (!isguestuser() && !\core\session\manager::is_loggedinas()) {
    \local_hikmahaccess\news::set_choice((int) $USER->id, $yes);
    $message = get_string($yes ? 'news_saved_yes' : 'news_saved_no', 'local_hikmahaccess');
}
redirect(new moodle_url('/my/'), $message, null, \core\output\notification::NOTIFY_SUCCESS);
