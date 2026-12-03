<?php
// 030 — Email self-registration and Google sign-in (AUTH-01, AUTH-02).
require(__DIR__ . '/lib.php');

global $DB;

// Email-based self-registration with confirmation; one account per email address.
hk_set('auth', 'email,oauth2');
hk_set('registerauth', 'email');
hk_set('authpreventaccountcreation', 0);
hk_set('allowaccountssameemail', 0);
hk_set('authloginviaemail', 1);
hk_set('showloginform', 1);
hk_set('loginpageautofocus', 0);
hk_set('recaptchapublickey', hk_env('RECAPTCHA_SITE_KEY', ''));
hk_set('recaptchaprivatekey', hk_env('RECAPTCHA_SECRET_KEY', ''), null, true);
$hkcaptcha = hk_env('RECAPTCHA_SITE_KEY') && hk_env('RECAPTCHA_SECRET_KEY');
// On public sites the "I'm not a robot" check must never switch off quietly because the keys went missing
// from the env file: stop here instead. Dev may run without it.
if (!$hkcaptcha && hk_env('SITE_ENV', 'dev') !== 'dev') {
    cli_error('RECAPTCHA_SITE_KEY and RECAPTCHA_SECRET_KEY must be set on ' . hk_env('SITE_ENV') .
        ': without them sign-up, password reset and Contact us have no bot check.');
}
// The "I'm not a robot" check on the sign-up and password-reset forms (Contact us shows it whenever the keys are
// set). Sign-in has none on purpose (owner, 2026-12-03): the Nginx limit and account lockout cover it.
hk_set('recaptcha', $hkcaptcha ? 1 : 0, 'auth_email');
hk_set('enableforgotpasswordrecaptcha', $hkcaptcha ? 1 : 0);
hk_set('enableloginrecaptcha', 0);

// The Moodle app signs in through the website's own sign-in page (embedded browser), so two-step sign-in,
// Google sign-in and the sign-in limits apply there too (3 = tool_mobile\api::LOGIN_VIA_EMBEDDED_BROWSER).
hk_set('typeoflogin', 3, 'tool_mobile');

// Google OAuth 2. Redirect URI for the Google Cloud client: <wwwroot>/admin/oauth2callback.php
$clientid = hk_env('GOOGLE_OAUTH_CLIENT_ID');
$clientsecret = hk_env('GOOGLE_OAUTH_CLIENT_SECRET');
$issuer = null;
foreach (\core\oauth2\api::get_all_issuers() as $candidate) {
    if ($candidate->get('servicetype') === 'google' || $candidate->get('name') === 'Google') {
        $issuer = $candidate;
        break;
    }
}

if ($clientid && $clientsecret) {
    if (!$issuer) {
        $issuer = \core\oauth2\api::create_standard_issuer('google');
        hk_changed('Google OAuth 2 service created');
    }
    $data = $issuer->to_record();
    $wanted = [
        'clientid' => $clientid,
        'clientsecret' => $clientsecret,
        'enabled' => 1,
        'showonloginpage' => \core\oauth2\issuer::EVERYWHERE,
        // Google has already verified the address, so Google accounts get in at once and join an
        // existing account with the same email (owner's decision, 2026-11-21; was: confirm by email).
        'requireconfirmation' => 0,
    ];
    $dirty = false;
    foreach ($wanted as $key => $value) {
        if ((string) $data->{$key} !== (string) $value) {
            $data->{$key} = $value;
            $dirty = true;
        }
    }
    if ($dirty) {
        \core\oauth2\api::update_issuer($data);
        hk_changed('Google OAuth 2 service configured');
    }
} else {
    cli_writeln('  note: GOOGLE_OAUTH_CLIENT_ID / GOOGLE_OAUTH_CLIENT_SECRET not set; Google sign-in is not offered');
    if ($issuer && $issuer->get('enabled')) {
        $data = $issuer->to_record();
        $data->enabled = 0;
        \core\oauth2\api::update_issuer($data);
        hk_changed('Google OAuth 2 service disabled (no credentials)');
    }
}

hk_done(__FILE__);
