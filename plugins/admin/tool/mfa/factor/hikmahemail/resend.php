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
 * "Resend code": POST with sesskey from the code page. Sends a new code (the old one stops working) if the
 * rate limit allows, then goes back to the code page with a message.
 *
 * @package    factor_hikmahemail
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../../config.php');

use tool_mfa\plugininfo\factor as factorinfo;

// Listed in the factor's get_no_redirect_urls(), so this works before two-step sign-in is passed.
require_login(null, false);

$authurl = new moodle_url('/admin/tool/mfa/auth.php', ['factorname' => 'hikmahemail']);
$PAGE->set_context(context_user::instance($USER->id));
$PAGE->set_url('/admin/tool/mfa/factor/hikmahemail/resend.php');

if (!data_submitted() || !confirm_sesskey()) {
    redirect($authurl);
}
// Only while this factor is still waiting for a code: not after passing, not when locked.
$factor = factorinfo::get_factor('hikmahemail');
$waiting = $factor && $factor->is_enabled() && $factor->get_state() === factorinfo::STATE_UNKNOWN;
if (!empty($SESSION->tool_mfa_authenticated) || !$waiting) {
    redirect(new moodle_url('/admin/tool/mfa/auth.php'));
}

$result = $factor->send_code(true);
if ($result === \factor_hikmahemail\factor::SENT) {
    redirect($authurl, get_string('resent', 'factor_hikmahemail'), null, \core\output\notification::NOTIFY_SUCCESS);
}
redirect($authurl, $factor->limit_message($result), null, \core\output\notification::NOTIFY_WARNING);
