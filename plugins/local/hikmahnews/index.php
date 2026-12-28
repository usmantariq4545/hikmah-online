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
 * Email tool page: who will be emailed, what was sent, and the way into listmonk.
 *
 * @package    local_hikmahnews
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_hikmahnews\client;
use local_hikmahnews\sync;

admin_externalpage_setup('local_hikmahnews');
$cansync = has_capability('local/hikmahnews:sync', context_system::instance());

if (optional_param('sync', 0, PARAM_BOOL) && confirm_sesskey()) {
    require_capability('local/hikmahnews:sync', context_system::instance());
    try {
        if (client::enabled()) {
            (new sync())->run();
            \local_hikmahnews\event\people_copied::create([])->trigger();
        }
        redirect($PAGE->url, get_string('copied', 'local_hikmahnews'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        debugging($e->getMessage() . ' ' . $e->debuginfo, DEBUG_DEVELOPER);
        redirect($PAGE->url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$data = ['enabled' => client::enabled()];
if ($data['enabled']) {
    $client = new client();
    $last = (int) get_config('local_hikmahnews', 'lastsync');
    $data += [
        'openurl' => get_config('local_hikmahnews', 'publicurl') . '/admin/campaigns',
        'syncbutton' => $cansync ? $OUTPUT->single_button(
            new moodle_url($PAGE->url, ['sync' => 1]),
            get_string('copynow', 'local_hikmahnews')
        ) : '',
        'last' => $last ? userdate($last) : get_string('never'),
        'late' => $last < time() - HOURSECS,
        'people' => $DB->count_records(sync::CONSENT),
        'stopped' => $DB->count_records_select(sync::SUPPRESS, "reason <> 'blocked'"),
        'blocked' => $DB->count_records(sync::SUPPRESS, ['reason' => 'blocked']),
        'lists' => [],
        'campaigns' => [],
    ];
    try {
        foreach ($client->lists() as $list) {
            if (preg_grep('/^hk-/', $list['tags'] ?? []) && !in_array(sync::TESTTAG, $list['tags'])) {
                $data['lists'][] = ['name' => $list['name'], 'count' => $list['subscriber_statuses']['confirmed'] ?? 0];
            }
        }
        core_collator::asort_array_of_arrays_by_key($data['lists'], 'name');
        $data['lists'] = array_values($data['lists']);
        foreach ($client->campaigns(20) as $campaign) {
            $started = strtotime($campaign['started_at'] ?? '');
            $sendat = strtotime($campaign['send_at'] ?? '');
            $data['campaigns'][] = [
                'subject' => $campaign['subject'],
                'status' => get_string('status_' . $campaign['status'], 'local_hikmahnews'),
                'when' => $started || $sendat
                    ? userdate($started ?: $sendat, get_string('strftimedatetimeshort', 'langconfig')) : '-',
                'sent' => $campaign['sent'] . ($campaign['to_send'] ? ' / ' . $campaign['to_send'] : ''),
                // The email tool calls a campaign finished even when a crash made it skip people.
                'short' => $campaign['status'] === 'finished' && $campaign['sent'] < $campaign['to_send'],
                'opens' => $campaign['views'],
                'clicks' => $campaign['clicks'],
                'bounces' => $campaign['bounces'],
            ];
        }
        $data['hascampaigns'] = (bool) $data['campaigns'];
    } catch (moodle_exception $e) {
        $data['error'] = $e->getMessage();
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'local_hikmahnews'));
echo $OUTPUT->render_from_template('local_hikmahnews/page', $data);
echo $OUTPUT->footer();
