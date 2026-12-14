<?php
// 110 — Outbound email and notification defaults (OPS-01). The SMTP host, credentials and the
// no-reply address come from the environment through config.php; nothing secret is stored here.
require(__DIR__ . '/lib.php');

global $CFG, $DB;

// 0 = EMAIL_VIA_NEVER: the sender reads "Hikmah Online", without "(via Hikmah)" (owner, 2026-12-14).
hk_set('emailfromvia', 0);
hk_set('allowedemaildomains', '');
hk_set('emailsubjectprefix', '');
hk_set('mailnewline', 'LF');
hk_set('messagingallowemailoverride', 0);

// Contact us page (/contact): Moodle's contact form is open to visitors too, behind reCAPTCHA, and goes to
// supportemail. 2 = CONTACT_SUPPORT_ANYONE.
hk_set('supportavailability', 2);

// Email and web notifications are on; each provider's defaults come from its db/messages.php.
foreach (['email', 'popup'] as $processor) {
    $record = $DB->get_record('message_processors', ['name' => $processor]);
    if ($record && !$record->enabled) {
        \core_message\api::update_processor_status($record, 1);
        hk_changed("message output $processor enabled");
    }
}

// Enrolment decisions, grading and certificate notifications are sent by email by default.
$defaults = [
    'message_provider_enrol_apply_application_enabled' => 'email,popup',
    'message_provider_enrol_apply_confirmation_enabled' => 'email,popup',
    'message_provider_enrol_apply_cancelation_enabled' => 'email,popup',
    'message_provider_enrol_apply_waitinglist_enabled' => 'email,popup',
    'message_provider_mod_assign_assign_notification_enabled' => 'email,popup',
    'message_provider_tool_certificate_certificateissued_enabled' => 'email,popup',
];
foreach ($defaults as $name => $value) {
    hk_set($name, $value, 'message');
}

// Learners' notification preferences list every provider on the site. Providers that only admins or technical
// staff ever receive are set to "disallowed" for every output, which removes them from the preferences page.
// Components are matched whole; some "moodle" ones are listed by name. Anything not installed is skipped. Learner
// and Hikmah providers (enrolment, grading, certificates, attendance, BBB, forums, quizzes, payments, security
// notices, data request results) are not in this list.
// The setting is site-wide, so providers that admins, data protection staff or teachers need are not listed.
$hiddencomponents = ['tool_messageinbound', 'tool_monitor', 'tool_analytics', 'core_analytics'];
$hiddenproviders = ['moodle' => ['insights', 'badgecreatornotice', 'registration', 'siteblock']];
// Disabled by an earlier version of this script: put back to Moodle's default.
$released = [
    'moodle' => ['asyncbackupnotification', 'backup', 'errors', 'availableupdate', 'installation', 'notices',
        'infected', 'courserequested'],
    'tool_dataprivacy' => ['contactdataprotectionofficer', 'datarequestcreated'],
    'core_reportbuilder' => ['schedules'],
];
$processors = $DB->get_fieldset_select('message_processors', 'name', '1 = 1');
foreach ($DB->get_records('message_providers') as $provider) {
    $hide = in_array($provider->component, $hiddencomponents, true)
        || in_array($provider->name, $hiddenproviders[$provider->component] ?? [], true);
    $release = in_array($provider->name, $released[$provider->component] ?? [], true);
    foreach ($processors as $processor) {
        $name = "{$processor}_provider_{$provider->component}_{$provider->name}_permitted";
        if ($hide) {
            hk_set($name, 'disallowed', 'message');
        } else if ($release && get_config('message', $name) === 'disallowed') {
            unset_config($name, 'message');
            hk_changed("message | $name reset to default");
        }
    }
}

if (empty($CFG->smtphosts) && empty($CFG->noemailever)) {
    cli_writeln('  note: SMTP_HOST is not set; Moodle will try the local PHP mailer, which does not exist in this image');
}

hk_done(__FILE__);
