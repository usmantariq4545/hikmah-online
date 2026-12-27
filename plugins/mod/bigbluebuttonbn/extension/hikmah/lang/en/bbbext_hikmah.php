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
 * @package    bbbext_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['brandclient'] = 'Hikmah look for live classes';
$string['brandclient_desc'] = 'Asks the BigBlueButton server to show live classes in Hikmah colours with the Hikmah logo. The server decides whether to honour this.';
$string['completionhikmahclass_desc'] = 'Attend the live class, or watch at least {$a}% of its video recording on this website';
$string['completionhikmahclass_form'] = 'Learners complete this class by being marked Present, or by watching at least {$a}% of its recording. This comes from the course\'s certificate rules.';
$string['pluginname'] = 'Hikmah live class branding';
$string['privacy:metadata:watch'] = 'How much of each class recording a learner has watched, so that a watched recording can count towards the certificate.';
$string['privacy:metadata:watch:position'] = 'Where the learner stopped, to carry on from there.';
$string['privacy:metadata:watch:recordingid'] = 'The recording.';
$string['privacy:metadata:watch:segments'] = 'The parts of the recording that were played.';
$string['privacy:metadata:watch:timemodified'] = 'When the learner last watched the recording.';
$string['privacy:metadata:watch:timewatched'] = 'When enough of the recording had been watched for the class to count.';
$string['privacy:metadata:watch:userid'] = 'The learner.';
$string['recformat_podcast'] = 'Podcast (audio only)';
$string['recformat_quiz'] = 'Quiz';
$string['recformat_summary'] = 'Summary';
$string['recformats'] = 'Recordings';
$string['recformats_extra'] = 'Show extra recording formats to learners';
$string['recformats_extra_help'] = 'Learners always get the Video, with the slides as a small link under it. Tick Podcast, Summary or Quiz to also show those formats to learners of this class. Teachers always see every format.';
