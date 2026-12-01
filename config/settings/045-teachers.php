<?php
// 045 — Home page teachers (theme_hikmah home2). Staff manage the teacher arc in Moodle: members of the cohort
// "Featured teachers" appear, ordered by the "Home page order" profile field, with their profile picture and
// "Credentials" profile field (both fields come from 040-profile.php). While the cohort has no members the home
// page keeps the built-in list (home2::TEACHERS).
//
// One-off migration: teachers in $usernames get their credentials and order copied from the built-in list, but only
// into fields that are still empty, so staff edits are never overwritten. They are added to the cohort only when
// every built-in teacher has a known account; adding some would empty the arc of the others. Only accounts that the
// repo itself creates are listed (scripts/courses/islamic-ruling.php creates khizer.khalid); the rest are added by
// staff (docs/runbooks/site-content.md).
require(__DIR__ . '/lib.php');

global $CFG, $DB;
require_once($CFG->dirroot . '/cohort/lib.php');

use theme_hikmah\local\home2;

$context = context_system::instance();
$cohort = $DB->get_record('cohort', ['idnumber' => home2::COHORT]);
if (!$cohort) {
    $cohort = (object) [
        'contextid' => $context->id,
        'name' => 'Featured teachers',
        'idnumber' => home2::COHORT,
        'description' => 'Teachers shown on the home page. Order: profile field "Home page order"; '
            . 'card text: profile picture and profile field "Credentials".',
        'descriptionformat' => FORMAT_HTML,
        'visible' => 0,
        'component' => '',
    ];
    $cohort->id = cohort_add_cohort($cohort);
    hk_changed('cohort ' . home2::COHORT . ' created');
}

// Built-in teacher key => username, only where the account is known from repo data.
$usernames = [
    'khizer' => 'khizer.khalid',
];

$fieldids = $DB->get_records_menu('user_info_field', null, '', 'shortname, id');
$keys = array_keys(home2::TEACHERS);
$found = [];
foreach ($usernames as $key => $username) {
    $user = $DB->get_record('user', ['username' => $username, 'deleted' => 0, 'mnethostid' => $CFG->mnet_localhost_id]);
    if (!$user) {
        cli_writeln("  skipped: no account $username");
        continue;
    }
    $found[$key] = $user;
    $values = [
        'hkcredentials' => implode(' · ', home2::fallback_credentials($key)),
        'hkteacherorder' => (string) (array_search($key, $keys) + 1),
    ];
    foreach ($values as $shortname => $value) {
        if (empty($fieldids[$shortname]) || $value === '') {
            continue;
        }
        $record = $DB->get_record('user_info_data', ['userid' => $user->id, 'fieldid' => $fieldids[$shortname]]);
        if ($record && trim((string) $record->data) !== '') {
            continue;
        }
        if ($record) {
            $DB->set_field('user_info_data', 'data', $value, ['id' => $record->id]);
        } else {
            $DB->insert_record('user_info_data', (object) ['userid' => $user->id, 'fieldid' => $fieldids[$shortname],
                'data' => $value, 'dataformat' => 0]);
        }
        hk_changed("$username: $shortname = '$value'");
    }
}

// Fill the cohort once, only while it is empty, so staff removals are never undone.
if ($DB->record_exists('cohort_members', ['cohortid' => $cohort->id])) {
    cli_writeln('  cohort ' . home2::COHORT . ' managed by staff');
} else if (count($found) === count($keys)) {
    foreach ($found as $user) {
        if (!$DB->record_exists('cohort_members', ['cohortid' => $cohort->id, 'userid' => $user->id])) {
            cohort_add_member($cohort->id, $user->id);
            hk_changed("{$user->username} added to " . home2::COHORT);
        }
    }
} else {
    cli_writeln('  cohort ' . home2::COHORT . ' left to staff: ' . count($found) . ' of ' . count($keys)
        . ' built-in teachers have a known account');
}

hk_done(__FILE__);
