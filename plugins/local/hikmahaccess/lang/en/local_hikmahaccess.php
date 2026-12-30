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
 * Language strings.
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowpeers'] = 'Students can see and message classmates';
$string['allowpeers_desc'] = 'Off: students see only their teachers, not classmate lists or profiles, and cannot message other students. Teachers can still message students and students can message teachers. Managed by HIKMAH_STUDENT_PEERS in the server settings file.';
$string['apply'] = 'Apply';
$string['columns'] = 'Columns';
$string['columnsreset'] = 'Back to default';
$string['columnsshow'] = 'Show these columns';
$string['completeprofile_intro'] = 'One minute before you enrol: we need these for your certificate and class groups.';
$string['completeprofile_saved'] = 'Thank you. You can enrol now.';
$string['completeprofile_title'] = 'Complete your profile';
$string['courses'] = 'Courses';
$string['enrolledon'] = 'Enrolled on';
$string['eventuserslistviewed'] = 'Users list viewed';
$string['hikmahaccess:choosecolumns'] = 'Choose which details the list of all users shows';
$string['hikmahaccess:exportusers'] = 'Download the list of all users';
$string['hikmahaccess:managenews'] = 'See and download the newsletter list';
$string['hikmahaccess:viewallusers'] = 'See the list of all users';
$string['hikmahaccess:viewlearners'] = 'See the learners of the courses one teaches';
$string['news_admin'] = 'Email list';
$string['news_admin_intro'] = 'Send news, new courses and offers only to people labelled "Wants news and offers". The others may only get emails about their own account and courses. Every newsletter must carry the unsubscribe link from the download (people with an account can also change their answer in their profile).';
$string['news_ask'] = 'Would you like to hear about new courses?';
$string['news_ask_text'] = 'We can email you about new courses, free masterclasses and offers. You can stop at any time.';
$string['news_checkinbox'] = 'Thank you. Check your inbox and click the link to confirm your subscription.';
$string['news_confirm'] = 'Confirm subscription';
$string['news_confirm_question'] = 'Send news about new courses and offers to this address?';
$string['news_confirmed'] = 'Your subscription is confirmed. You will get news about new courses and offers.';
$string['news_download'] = 'Download as CSV';
$string['news_email_subject'] = 'Confirm your subscription to {$a->site}';
$string['news_email_text'] = 'Hello,

Someone (we hope you) asked to get news about new courses and offers from {$a->site} at this address.

To confirm, open this link:
{$a->confirm}

If this was not you, ignore this email and nothing will be sent. You can leave the list at any time:
{$a->unsubscribe}';
$string['news_invalid'] = 'Please enter a valid email address.';
$string['news_label'] = 'Label';
$string['news_label_all'] = 'Everyone';
$string['news_label_no'] = 'Said no';
$string['news_label_unanswered'] = 'Not answered';
$string['news_label_yes'] = 'Wants news and offers';
$string['news_no'] = 'No, thank you';
$string['news_required'] = 'Please choose Yes or No.';
$string['news_robotcheck'] = 'One last step: please tick the box below. We will then send you an email to confirm your subscription.';
$string['news_saved_no'] = 'Saved. We will only email you about your account and your courses.';
$string['news_saved_yes'] = 'Thank you. We will email you about new courses, free masterclasses and offers.';
$string['news_send'] = 'Send me the email';
$string['news_since'] = 'Joined';
$string['news_source'] = 'Source';
$string['news_source_account'] = 'Account';
$string['news_source_list'] = 'Footer form';
$string['news_toomany'] = 'Too many sign-ups from this browser. Please try again later.';
$string['news_unknownlink'] = 'This link is no longer valid. The address may already have been removed.';
$string['news_unsubscribe'] = 'Unsubscribe';
$string['news_unsubscribe_confirm'] = 'Stop sending news about courses and offers to this address?';
$string['news_unsubscribed'] = 'You have been removed from the newsletter list.';
$string['news_unsubscribelink'] = 'Unsubscribe link';
$string['news_yes'] = 'Yes, email me about new courses, free masterclasses and offers';
$string['nolearners'] = 'No learners on your courses yet.';
$string['phone'] = 'Mobile / WhatsApp';
$string['pluginname'] = 'Hikmah access rules';
$string['privacy:metadata'] = 'The Hikmah access rules plugin stores no personal data. It sets the standard Moodle messaging privacy preference of students.';
$string['privacy:metadata:news'] = 'Email addresses on the newsletter list (from the site footer form). They are matched to accounts by email address.';
$string['privacy:metadata:news:email'] = 'The email address.';
$string['privacy:metadata:news:timeconfirmed'] = 'When the address was confirmed.';
$string['privacy:metadata:news:timecreated'] = 'When the confirmation email was sent.';
$string['privacy:metadata:posthog'] = 'With the person\'s consent (cookie banner), their browser sends usage events to PostHog analytics (US). No name, email or phone number is sent.';
$string['privacy:metadata:posthog:country'] = 'The country in the person\'s profile.';
$string['privacy:metadata:posthog:events'] = 'Pages viewed and key events (signed up, logged in, profile completed, course viewed, enrolled, payment submitted, approved, rejected or resubmission requested, quiz started or submitted, course completed, live class joined, certificate issued) with the course they relate to.';
$string['privacy:metadata:posthog:role'] = 'Whether the person is a student, teacher, staff member or administrator.';
$string['privacy:metadata:posthog:userid'] = 'The account number, as u<id>.';
$string['privacy:metadata:preference:analytics'] = 'Key events (such as course viewed or enrolled) waiting to be sent to PostHog from this person\'s next page, if they accept analytics cookies.';
$string['privacy:metadata:preference:profiledone'] = 'When this person\'s profile was first fully filled in (so the profile-completed event is sent once).';
$string['privacy:metadata:preference:usercolumns'] = 'The columns this person chose to show on the Users page.';
$string['privacypolicy'] = 'Privacy Policy';
$string['publishat'] = 'Goes public on';
$string['publishatpast'] = 'Pick a date and time in the future.';
$string['refundpolicy'] = 'Refund Policy';
$string['roles'] = 'Roles';
$string['scheduledfor'] = 'Scheduled: {$a}';
$string['signupagree'] = 'I agree to the {$a->terms}, {$a->privacy} and {$a->refund}';
$string['signupagree_required'] = 'Please agree to the Terms of Use, Privacy Policy and Refund Policy to create your account.';
$string['signupconfirmpassword'] = 'Confirm password';
$string['signupor'] = 'or';
$string['signuppasswordmatch'] = 'Passwords match';
$string['signuppasswordmismatch'] = 'The passwords do not match.';
$string['signuprule_digit'] = 'A number';
$string['signuprule_length'] = 'At least {$a} characters';
$string['signuprule_lower'] = 'A lower case letter';
$string['signuprule_upper'] = 'An upper case letter';
$string['signupstrength_fair'] = 'Fair';
$string['signupstrength_strong'] = 'Strong';
$string['signupstrength_weak'] = 'Weak';
$string['signupwith'] = 'Continue with {$a}';
$string['task_publishcourses'] = 'Make scheduled courses public';
$string['task_purgenews'] = 'Delete newsletter sign-ups that were never confirmed';
$string['task_syncpeers'] = 'Apply the classmates messaging rule to all students';
$string['termsofuse'] = 'Terms of Use';
$string['visibility'] = 'Visibility';
$string['visibility_help'] = 'Hidden: only staff can see the course; it is not in the catalog and learners cannot open it.
Public: listed in the catalog and open to enrolled learners.
Scheduled: hidden until the date and time below, then public by itself (checked every 5 minutes).';
$string['visibility_hidden'] = 'Hidden (only staff)';
$string['visibility_public'] = 'Public';
$string['visibility_scheduled'] = 'Scheduled';
