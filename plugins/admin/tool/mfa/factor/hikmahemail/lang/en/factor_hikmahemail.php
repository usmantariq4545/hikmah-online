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
 * English strings.
 *
 * @package    factor_hikmahemail
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['email:body'] = 'Hello {$a->name},

Your sign-in code for {$a->sitename} is: {$a->code}

It works once and expires in {$a->validity}. Asking for a new code makes this one stop working.

If you did not try to sign in, someone may know your password. Change it now: {$a->changepassword}';
$string['email:subject'] = 'Your sign-in code for {$a->sitename}';
$string['error:limit'] = 'Too many codes have been sent. You can ask for a new one in {$a}. Use the latest code you received, or try another way to verify.';
$string['error:wrongcode'] = 'That code is wrong or has expired. Use the latest code we emailed you, or ask for a new one.';
$string['event:code_rejected'] = 'Wrong emailed sign-in code';
$string['event:code_sent'] = 'Sign-in code emailed';
$string['event:factor_locked'] = 'Emailed sign-in code locked';
$string['info'] = 'A sign-in code is sent to your email address each time you sign in.';
$string['logindesc'] = 'To keep your account safe, we have sent a code to <strong>{$a}</strong>. Enter it below to continue.';
$string['loginoption'] = 'Get a code by email';
$string['loginsubmit'] = 'Continue';
$string['pluginname'] = 'Email code';
$string['privacy:metadata:factor_hikmahemail'] = 'The current emailed sign-in code (stored hashed) and how many codes were sent recently, used to limit resends.';
$string['privacy:metadata:factor_hikmahemail:sendcount'] = 'How many codes were sent in the current 30-minute window.';
$string['privacy:metadata:factor_hikmahemail:timeissued'] = 'When the latest code was sent.';
$string['privacy:metadata:factor_hikmahemail:userid'] = 'The user the code was sent to.';
$string['privacy:metadata:factor_hikmahemail:windowstart'] = 'When the first code of the current window was sent.';
$string['resend'] = 'Resend code';
$string['resent'] = 'A new code is on its way. The earlier code no longer works.';
$string['resendwait'] = 'You can ask for a new code in {$a} seconds.';
$string['settings:description'] = 'Users receive a 6-digit code by email and enter it to finish signing in. Codes last 10 minutes, work once, and a new code replaces the old one. A new code can be requested after 60 seconds, then 60 seconds, 2 minutes and 5 minutes; at most 5 codes in 30 minutes. Wrong codes count towards the lockout in the two-step sign-in settings.';
$string['settings:shortdescription'] = 'Enter a code received by email, with "Resend code".';
$string['summarycondition'] = 'has a valid email address';
$string['verificationcode'] = 'Code from the email';
$string['verificationcode_help'] = 'Enter the 6-digit code we emailed you.';
