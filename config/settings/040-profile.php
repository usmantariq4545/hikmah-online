<?php
// 040 — Custom profile fields in the category "Hikmah profile" (AUTH-03). Decision 2026-12-09 (owner): these are
// asked at the student's FIRST ENROLMENT, not at first sign-in. So no field is "required" in Moodle's sense (that
// would make require_login() block every page until they are filled in); local_hikmahaccess\profilegate sends a
// student with missing fields to /local/hikmahaccess/completeprofile.php from the enrolment pages instead.
// Final field list is an open decision in the PRD; change it here, not in the admin UI.
require(__DIR__ . '/lib.php');

global $CFG, $DB;
require_once($CFG->dirroot . '/user/profile/lib.php');
require_once($CFG->dirroot . '/user/profile/definelib.php');

$categoryname = 'Hikmah profile';
$category = $DB->get_record('user_info_category', ['name' => $categoryname]);
if (!$category) {
    $sortorder = (int) $DB->get_field_sql('SELECT COALESCE(MAX(sortorder), 0) + 1 FROM {user_info_category}');
    $categoryid = $DB->insert_record('user_info_category', (object) ['name' => $categoryname, 'sortorder' => $sortorder]);
    hk_changed('profile category created');
} else {
    $categoryid = $category->id;
}

// Shortname => [name, datatype, required, on sign-up form, extra]. None is on the sign-up form: sign-up asks only
// the basics. "Required" is 0 for all (2026-12-09, see above); profilegate::FIELDS lists the ones asked at first
// enrolment (2026-11-30: Organization and Institute added). Sortorder follows this array order on every run, so
// fields that already exist are moved into place too.
$fields = [
    'hkgender' => ['Gender', 'menu', 0, 0, ['param1' => "Male\nFemale", 'defaultdata' => '']],
    'hkdob' => ['Date of birth', 'datetime', 0, 0, ['param1' => 1930, 'param2' => (int) date('Y'), 'param3' => 0]],
    'hkphone' => ['Mobile / WhatsApp number', 'text', 0, 0, ['param1' => 30, 'param2' => 30, 'param3' => 0]],
    'hkprofession' => ['Profession', 'text', 0, 0, ['param1' => 30, 'param2' => 100, 'param3' => 0]],
    'hkorganization' => ['Organization', 'text', 0, 0, ['param1' => 30, 'param2' => 100, 'param3' => 0]],
    'hkqualification' => ['Highest qualification', 'text', 0, 0, ['param1' => 30, 'param2' => 100, 'param3' => 0]],
    'hkinstitute' => ['Institute', 'text', 0, 0, ['param1' => 30, 'param2' => 100, 'param3' => 0]],
    'hkguardian' => ['Guardian contact (for learners under 18)', 'text', 0, 0, ['param1' => 40, 'param2' => 100,
        'param3' => 0]],
    'hkconsentcomms' => ['Send me news about new courses and offers by email', 'checkbox', 0, 0, ['defaultdata' => 0]],
    // Home page teachers (theme_hikmah home2, 045-teachers.php), 2026-12-01. Locked: only staff who can edit users
    // see and set them. Credentials show on the home page, so they are public; the order is staff-only.
    'hkcredentials' => ['Credentials', 'text', 0, 0, ['param1' => 60, 'param2' => 200, 'param3' => 0, 'locked' => 1,
        'visible' => PROFILE_VISIBLE_ALL,
        'description' => 'Shown under the name on the home page teacher cards: one line, " · " between items '
            . '(the first " · " starts a second line).']],
    'hkteacherorder' => ['Home page order', 'text', 0, 0, ['param1' => 3, 'param2' => 3, 'param3' => 0, 'locked' => 1,
        'visible' => PROFILE_VISIBLE_NONE,
        'description' => 'Featured teachers: 1 is first (middle of the arc). Empty = after the numbered ones, by name.']],
];

$sort = 0;
foreach ($fields as $shortname => [$name, $datatype, $required, $signup, $extra]) {
    $sort++;
    if ($existing = $DB->get_record('user_info_field', ['shortname' => $shortname], 'id, name, signup, sortorder, required')) {
        if ((int) $existing->sortorder !== $sort) {
            $DB->set_field('user_info_field', 'sortorder', $sort, ['id' => $existing->id]);
            hk_changed("profile field $shortname moved to position $sort");
        }
        if ((int) $existing->required !== $required) {
            $DB->set_field('user_info_field', 'required', $required, ['id' => $existing->id]);
            hk_changed("profile field $shortname " . ($required ? 'required' : 'no longer required'));
        }
        if ($existing->name !== $name) {
            $DB->set_field('user_info_field', 'name', $name, ['id' => $existing->id]);
            hk_changed("profile field $shortname renamed");
        }
        if ((int) $existing->signup !== $signup) {
            $DB->set_field('user_info_field', 'signup', $signup, ['id' => $existing->id]);
            hk_changed("profile field $shortname " . ($signup ? 'on' : 'off') . ' the sign-up form');
        }
        continue;
    }
    require_once($CFG->dirroot . '/user/profile/field/' . $datatype . '/define.class.php');
    $class = 'profile_define_' . $datatype;
    $define = new $class();
    $data = (object) array_merge([
        'id' => 0,
        'shortname' => $shortname,
        'name' => $name,
        'datatype' => $datatype,
        'description' => '',
        'descriptionformat' => FORMAT_HTML,
        'categoryid' => $categoryid,
        'sortorder' => $sort,
        'required' => $required,
        'locked' => 0,
        'visible' => 1, // Visible to the user and to staff with the right capability; not public.
        'forceunique' => 0,
        'signup' => $signup,
        'defaultdata' => '',
        'defaultdataformat' => FORMAT_HTML,
        'param1' => null,
        'param2' => null,
        'param3' => null,
        'param4' => null,
        'param5' => null,
    ], $extra);
    $define->define_save($data);
    hk_changed("profile field $shortname created");
}

// City and country are core fields; make them part of every profile.
hk_set('defaultcity', '');
hk_set('showuseridentity', 'email');

// Email display: the privacy policy says other learners cannot see your profile, so new accounts start with the
// email hidden (0 = hidden from everyone but staff who may view user identity).
hk_set('defaultpreference_maildisplay', 0);
// One-off for accounts made before this: hide the email of learners still on Moodle's old default (2 = course
// participants). Staff (site admins and anyone with a teacher, manager or course creator role) and people who chose
// "allow everyone" themselves are left alone. Runs once, so a learner who later picks 2 on purpose keeps it.
if (!get_config('core', 'hk_maildisplay_migrated')) {
    $staffids = "SELECT ra.userid FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
                  WHERE r.archetype IN ('editingteacher', 'teacher', 'manager', 'coursecreator')";
    $adminids = array_filter(array_map('intval', explode(',', (string) $CFG->siteadmins)));
    [$notadmin, $adminparams] = $DB->get_in_or_equal($adminids ?: [0], SQL_PARAMS_NAMED, 'adm', false);
    $where = "deleted = 0 AND maildisplay = 2 AND id $notadmin AND id NOT IN ($staffids)";
    $count = $DB->count_records_select('user', $where, $adminparams);
    $DB->execute("UPDATE {user} SET maildisplay = 0 WHERE $where", $adminparams);
    set_config('hk_maildisplay_migrated', 1);
    hk_changed("email hidden for $count existing learner(s)");
}

hk_done(__FILE__);
