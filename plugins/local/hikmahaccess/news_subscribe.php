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
 * Footer newsletter form target: adds the address and sends the confirmation email, then goes back.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Visitors without an account can join the list.
require_once(__DIR__ . '/../../config.php');

require_sesskey();
$email = required_param('email', PARAM_RAW_TRIMMED);
$return = new moodle_url(optional_param('returnurl', '/', PARAM_LOCALURL));

// Honeypot: the "website" field is hidden from people, so only bots fill it in. Answer as if it worked, send nothing.
if (optional_param('website', '', PARAM_RAW_TRIMMED) !== '') {
    redirect($return, get_string('news_checkinbox', 'local_hikmahaccess'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Visitors must show they are not a robot before any email is sent (2026-12-29: a bot was entering strangers' addresses).
if (\local_hikmahaccess\form\newssubscribe::needed()) {
    $PAGE->set_context(context_system::instance());
    $PAGE->set_url(new moodle_url('/local/hikmahaccess/news_subscribe.php'));
    $PAGE->set_pagelayout('standard');
    $PAGE->set_title(get_string('news_confirm', 'local_hikmahaccess'));
    $PAGE->set_heading(get_string('news_confirm', 'local_hikmahaccess'));
    $form = new \local_hikmahaccess\form\newssubscribe($PAGE->url->out(false), [
        'email' => $email,
        'returnurl' => $return->out_as_local_url(false),
    ]);
    if (!$form->get_data()) {
        echo $OUTPUT->header();
        echo html_writer::tag('p', get_string('news_robotcheck', 'local_hikmahaccess'));
        $form->display();
        echo $OUTPUT->footer();
        die();
    }
}

// A few sign-ups per browser session at most, so the form cannot be used to send mail to many addresses.
$SESSION->hknewscount = ($SESSION->hknewscount ?? 0) + 1;
if ($SESSION->hknewscount > 3) {
    redirect($return, get_string('news_toomany', 'local_hikmahaccess'), null, \core\output\notification::NOTIFY_WARNING);
}
if (!\local_hikmahaccess\news::subscribe($email)) {
    redirect($return, get_string('news_invalid', 'local_hikmahaccess'), null, \core\output\notification::NOTIFY_ERROR);
}
redirect($return, get_string('news_checkinbox', 'local_hikmahaccess'), null, \core\output\notification::NOTIFY_SUCCESS);
