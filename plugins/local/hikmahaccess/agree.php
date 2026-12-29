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
 * Continue with Google from the sign-up form, after ticking the agreement box (signup.js sends the button here).
 * Remembers the agreement, and the answer to the news question if there was one, in this visitor's own session for ten
 * minutes, then goes on to the Google sign-in;
 * local_hikmahaccess\observer::user_created records the policy acceptances when the account is made.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Used before the account exists.
require_once(__DIR__ . '/../../config.php');

require_sesskey();
$next = new moodle_url(required_param('next', PARAM_LOCALURL));
if ($next->get_path() !== (new moodle_url('/auth/oauth2/login.php'))->get_path()) {
    // Only the OAuth sign-in may follow: this page is not a general redirector.
    redirect(new moodle_url('/login/signup.php'));
}
\local_hikmahaccess\observer::remember_agreement(optional_param('news', null, PARAM_BOOL));
redirect($next);
