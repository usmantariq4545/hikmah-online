<?php
// 160 — Email tool (listmonk): Moodle's connection, and listmonk's own settings, templates and example campaigns through
// its API. Off unless NEWS_ENABLED=1. Docs: docs/runbooks/email-tool.md.
require(__DIR__ . '/lib.php');

use local_hikmahnews\client;
use local_hikmahnews\sync;

$component = 'local_hikmahnews';
$enabled = hk_env('NEWS_ENABLED', '0') === '1';
hk_set('enabled', $enabled ? '1' : '0', $component);

// The upgrade rehearsal runs on a copy of the site, but listmonk is the live one: leave it alone.
if (!$enabled || hk_env('HIKMAH_REHEARSAL') || !empty($CFG->noemailever)) {
    hk_done(__FILE__);
    exit(0);
}

$host = hk_env('NEWS_HOST', '');
$publicurl = $host !== '' ? 'https://' . $host : 'http://localhost:' . hk_env('NEWS_PORT', '9100');
hk_set('apiurl', 'http://listmonk:9000', $component);
hk_set('publicurl', $publicurl, $component);
hk_set('apiuser', 'hikmah-online', $component);
hk_set('apitoken', (string) hk_env('NEWS_API_TOKEN', ''), $component, true);

$client = new client();
for ($try = 1;; $try++) {
    try {
        $current = $client->settings();
        break;
    } catch (moodle_exception $e) {
        if ($try === 15) {
            cli_error('160-news: the email tool does not answer: ' . $e->debuginfo);
        }
        sleep(2);
    }
}

// Staff who may receive test emails. They are not learners and get no campaign unless this list is chosen.
$testlist = 0;
foreach ($client->lists() as $list) {
    if (in_array(sync::TESTTAG, $list['tags'])) {
        $testlist = (int) $list['id'];
    }
}
if (!$testlist) {
    $testlist = $client->create_list('Staff: test emails', [sync::TESTTAG], 'Only for trying out a campaign.');
    hk_changed('email tool: list for test emails');
}
$known = $client->subscribers();
foreach (array_filter(array_map('trim', explode(',', core_text::strtolower(hk_env('NEWS_TEST_EMAILS', ''))))) as $email) {
    $person = $known[$email] ?? null;
    if (!$person) {
        $client->create_subscriber(['email' => $email, 'name' => 'Staff', 'attribs' => ['staff' => true], 'lists' => [$testlist]]);
        hk_changed('email tool: one address for test emails');
    } else if ($person['status'] === 'enabled' && !in_array($testlist, array_column($person['lists'], 'id'))) {
        $client->update_subscriber($person['id'], ['email' => $email, 'name' => $person['name'], 'attribs' => $person['attribs'],
            'lists' => array_merge(array_column($person['lists'], 'id'), [$testlist])]);
        hk_changed('email tool: one address for test emails');
    }
}

// Templates: the look around the text. Changed here in code, never in listmonk.
$folder = $CFG->dirroot . '/local/hikmahnews/listmonk/';
$replace = [
    '__WWWROOT__' => $CFG->wwwroot,
    '__ADDRESS__' => s(hk_env('NEWS_POSTAL_ADDRESS', 'Hikmah Institute')),
];
$existing = array_column($client->templates(), null, 'name');
$templates = ['announcement' => 'Course announcement', 'newsletter' => 'Newsletter', 'note' => 'Simple note'];
$layout = file_get_contents($folder . 'layout.html');
foreach ($templates as $key => $name) {
    // One layout; what differs per template sits between <!--if:name--> and <!--end--> markers.
    $body = preg_replace_callback(
        '/<!--if:([a-z,]+)-->\n?(.*?)<!--end-->\n?/s',
        fn($m) => in_array($key, explode(',', $m[1])) ? $m[2] : '',
        $layout
    );
    $body = strtr($body, $replace);
    if (!isset($existing[$name]) || $existing[$name]['body'] !== $body) {
        $existing[$name] = ['id' => $client->save_template($existing[$name]['id'] ?? null, $name, $body), 'body' => $body,
            'is_default' => $existing[$name]['is_default'] ?? false];
        hk_changed("email tool: template \"$name\"");
    }
}
if (!$existing['Course announcement']['is_default']) {
    $client->default_template($existing['Course announcement']['id']);
    hk_changed('email tool: default template');
}

// Example campaigns to copy from. Made once; staff may change or delete them.
if (!get_config($component, 'examples')) {
    foreach ($templates as $key => $name) {
        [$subject, $text] = explode("\n", strtr(file_get_contents($folder . "example-$key.html"), $replace), 2);
        $client->create_campaign("Example: $name (copy me)", trim($subject), trim($text), $existing[$name]['id'], [$testlist]);
        hk_changed("email tool: example \"$name\"");
    }
    set_config('examples', 1, $component);
}

// Settings. Opens and clicks are counted as totals only, never per person; people sign up and leave through Hikmah.
$smtppass = (string) hk_env('NEWS_SMTP_PASSWORD', '');
$secure = hk_env('NEWS_SMTP_SECURE', '');
$headers = [];
if ($replyto = hk_env('NEWS_REPLY_TO')) {
    $headers[] = ['Reply-To' => $replyto];
}
if ($set = hk_env('NEWS_SES_CONFIGURATION_SET')) {
    $headers[] = ['X-SES-CONFIGURATION-SET' => $set];
}
$smtp = [
    'enabled' => true,
    // Without a mail server the address below leads nowhere, so nothing can be sent. It never falls back to SMTP_*.
    'host' => hk_env('NEWS_SMTP_HOST', 'not-set-up.invalid'),
    'port' => (int) hk_env('NEWS_SMTP_PORT', 587),
    'auth_protocol' => hk_env('NEWS_SMTP_USER') ? 'login' : 'none',
    'username' => hk_env('NEWS_SMTP_USER', ''),
    'tls_type' => ['tls' => 'STARTTLS', 'ssl' => 'TLS'][$secure] ?? 'none',
    'tls_skip_verify' => false,
    'email_headers' => $headers,
    'max_conns' => 2,
    'max_msg_retries' => 2,
    'msg_retry_delay' => '500ms',
    'idle_timeout' => '15s',
    'wait_timeout' => '15s',
    'hello_hostname' => $host,
    'from_addresses' => [],
];
$wanted = [
    'app.site_name' => 'Hikmah Online',
    'app.root_url' => $publicurl,
    'app.logo_url' => $CFG->wwwroot . '/theme/hikmah/pix/logo-dark.png',
    'app.favicon_url' => $CFG->wwwroot . '/theme/hikmah/pix/favicon.svg',
    'app.from_email' => hk_env('NEWS_FROM', 'Hikmah Online <news@example.invalid>'),
    'app.enable_public_subscription_page' => false,
    'app.enable_public_archive' => false,
    'app.send_optin_confirmation' => false,
    'app.check_updates' => false,
    // 2 emails a second, 7,200 an hour. listmonk saves its place when it takes a batch, so after a crash the people in
    // the batch and the queue miss the email: a handful here, over 1,000 with its defaults. Raise the rate (the queue is
    // twice as long) when an audience grows past about 10,000.
    'app.concurrency' => 1,
    'app.message_rate' => 2,
    'app.batch_size' => 2,
    // Pause a campaign after 10 failures instead of working through the whole list.
    'app.max_send_errors' => 10,
    'privacy.individual_tracking' => false,
    'privacy.disable_tracking' => false,
    'privacy.unsubscribe_header' => true,
    'privacy.allow_blocklist' => false,
    'privacy.allow_preferences' => false,
    'privacy.allow_export' => false,
    'privacy.allow_wipe' => false,
    'privacy.record_optin_ip' => false,
    'upload.extensions' => ['jpg', 'jpeg', 'png', 'gif'],
    'bounce.enabled' => true,
    'bounce.webhooks_enabled' => true,
    'bounce.ses_enabled' => true,
    'bounce.actions' => [
        'soft' => ['count' => 5, 'action' => 'none'],
        'hard' => ['count' => 1, 'action' => 'blocklist'],
        'complaint' => ['count' => 1, 'action' => 'blocklist'],
    ],
];
$changed = [];
foreach ($wanted as $key => $value) {
    if (($current[$key] ?? null) != $value) {
        $changed[] = $key;
    }
}
$currentsmtp = $current['smtp'][0] ?? [];
// listmonk does not show the stored password, so a hash of the last one sent tells whether it changed.
$fingerprint = hash_hmac('sha256', $smtppass, get_site_identifier());
if (count($current['smtp']) !== 1 || array_intersect_key($currentsmtp, $smtp) != $smtp
        || get_config($component, 'smtpfingerprint') !== $fingerprint) {
    $changed[] = 'smtp';
}
if ($changed) {
    $uuid = $currentsmtp['uuid'] ?? '';
    $client->save_settings($wanted + ['smtp' => [$smtp + ['name' => '', 'uuid' => $smtppass === '' ? '' : $uuid,
        'password' => $smtppass]]] + $current);
    set_config('smtpfingerprint', $fingerprint, $component);
    hk_changed('email tool: ' . implode(', ', $changed));
    // It restarts itself to use them.
    sleep(3);
}

hk_done(__FILE__);
