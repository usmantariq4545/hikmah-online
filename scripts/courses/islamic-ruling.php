<?php
// Creates or updates the course "The World Behind an Islamic Ruling": three live classes on 14, 15 and 16 December 2026,
// 8:00 to 9:00 PM Pakistan time, PKR 1,500 by bank transfer. Idempotent: running it again changes only what differs
// and never duplicates anything (the course is found by its idnumber, activities by their name and section).
//
// The Hikmah image does not contain scripts/, so feed the file on stdin (inside the moodle container, as www-data):
//   HIKMAH_ENV=prod scripts/dc.sh exec -T -u www-data -w /var/www/moodle moodle php - [--dry-run] [--teacher=username] \
//       < scripts/courses/islamic-ruling.php
// --dry-run does everything inside a database transaction and rolls it back.
// --teacher=username (default khizer.khalid) is the course's editing teacher; created if missing with a random password
// that is written only to --credfile (default /tmp/khizer-credentials.txt, mode 600); the password is never printed.
//
// Needs: the payment account "hikmah" (config/settings/070-enrol.php) and the certificate template
// "Hikmah Online — Standard certificate" (config/settings/100-certificates.php). Fails with a message when missing.

define('CLI_SCRIPT', true);
require('/var/www/moodle/config.php');
foreach (['/clilib.php', '/testing/generator/lib.php', '/completionlib.php', '/gradelib.php'] as $lib) {
    require_once($CFG->libdir . $lib);
}
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/enrol/locallib.php');

[$options] = cli_get_params(['dry-run' => false, 'teacher' => 'khizer.khalid', 'credfile' => '/tmp/khizer-credentials.txt'], []);
\core\session\manager::set_user(get_admin());

const HK_IDNUMBER = 'islamic-ruling';
const HK_TEMPLATE = 'Hikmah Online — Standard certificate';
const HK_CATEGORY = 'Sharia & Ethics';

$zone = new DateTimeZone('Asia/Karachi');
// Times are stored as UTC timestamps (DateTime converts from Pakistan time).
$at = static fn(string $date, string $time): int => (new DateTime("$date $time", $zone))->getTimestamp();
$say = static function (string $what): void {
    cli_writeln('  ' . $what);
};

// ---- Content (from the homepage promo; TODO items are for the teacher) --------------------------------------
$days = [
    1 => ['date' => '2026-12-14', 'title' => 'Ontology & Sources of Islamic Law',
        'about' => 'The foundations of Fiqh and the sources rulings are derived from.'],
    2 => ['date' => '2026-12-15', 'title' => 'Historical Evolution & the Four Schools',
        'about' => 'Taqlid, Ijtihad, authority, and the question of following a school.'],
    3 => ['date' => '2026-12-16', 'title' => 'How Does Islamic Law Function Today?',
        'about' => 'Applying Fiqh in the contemporary world.'],
];
$start = '20:00';
$end = '21:00';
$summary = '<p>Ever wondered how scholars arrive at a ruling? This three-part live course explains how Islamic law is '
    . 'derived, how it evolved, and how its principles are understood and applied today.</p>'
    . '<p>Subject: Sharia &amp; Ethics. Taught by Maulana Khizer Khalid, Co-Founder, Hikmah Institute. Taught in English and Urdu.</p>';
$fields = [
    'mode' => 'Live',
    'language' => 'English and Urdu',
    'length' => '3 live sessions of 90 minutes',
    'schedule' => 'Taught in English and Urdu. Mon 14, Tue 15 and Wed 16 December 2026, 8:00-9:00 PM Pakistan time (PKT, Asia/Karachi). '
        . 'Saudi Arabia 6:00-7:30 PM, UAE 7:00-8:30 PM, USA Eastern 10:00-11:30 AM.',
    'price' => '1500',
    'currency' => 'PKR',
    'accesspolicy' => 'Enrol and pay by bank transfer before the start of day 3; access opens when your payment is approved.',
    'eligibility' => 'Open to everyone.',
    'shortdesc' => 'A three-part online course on how Islamic law is derived, how it evolved, and how its principles are '
        . 'understood and applied today.',
    'credentials' =>'Co-Founder, Hikmah Institute · LUMS · Aalimiyyah Graduate',
    'outcomes' => implode("\n", array_map(static fn(array $d): string => $d['title'] . ': ' . lcfirst($d['about']), $days)),
];

// ---- Lookups that must exist before anything is changed -------------------------------------------------
$account = $DB->get_record('payment_accounts', ['idnumber' => 'hikmah', 'archived' => 0]);
if (!$account) {
    cli_error('Payment account "hikmah" is missing. Run scripts/configure.sh (070-enrol.php) first.');
}
$template = $DB->get_record('tool_certificate_templates', ['name' => HK_TEMPLATE]);
if (!$template) {
    cli_error('Certificate template "' . HK_TEMPLATE . '" is missing. Run scripts/configure.sh (100-certificates.php) first.');
}
if (!$DB->get_field('modules', 'visible', ['name' => 'coursecertificate'])
        || !$DB->get_field('modules', 'visible', ['name' => 'feedback'])) {
    cli_error('The certificate and feedback activity types must be enabled.');
}
$studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
$teacherrole = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
$teacher = null;

$gen = new testing_data_generator();
$transaction = $DB->start_delegated_transaction();
try {
    // ---- Course ---------------------------------------------------------------------------------------------
    $category = $DB->get_record('course_categories', ['name' => HK_CATEGORY, 'parent' => 0]);
    $categoryid = $category ? (int) $category->id : (int) core_course_category::create(['name' => HK_CATEGORY])->id;
    $data = [
        'fullname' => 'The World Behind an Islamic Ruling',
        'summary' => $summary,
        'summaryformat' => FORMAT_HTML,
        'startdate' => $at($days[1]['date'], '00:00'),
        'enddate' => 0,
        'visible' => 1,
        'enablecompletion' => 1,
        'category' => $categoryid,
    ];
    $course = $DB->get_record('course', ['idnumber' => HK_IDNUMBER]);
    if (!$course) {
        $course = create_course((object) ($data + ['shortname' => 'ISLAMIC-RULING', 'idnumber' => HK_IDNUMBER,
            'format' => 'topics', 'numsections' => 3]));
        $say('course created');
    } else {
        $changed = array_filter($data, static fn($v, $k) => (string) $course->$k !== (string) $v, ARRAY_FILTER_USE_BOTH);
        if ($changed) {
            update_course((object) ($data + ['id' => $course->id]));
            $say('course updated: ' . implode(', ', array_keys($changed)));
        }
    }
    $course = get_course($course->id);
    course_create_sections_if_missing($course, [0, 1, 2, 3]);

    // Catalog custom fields (select fields store the 1-based index of the option).
    $handler = \core_course\customfield\course_handler::create();
    $form = (object) ['id' => $course->id];
    foreach ($handler->get_fields() as $field) {
        $shortname = $field->get('shortname');
        if (!isset($fields[$shortname])) {
            continue;
        }
        if ($field->get('type') === 'select') {
            $index = array_search($fields[$shortname], $field->get_options(), true);
            if ($index === false) {
                cli_error("Course field $shortname has no option '{$fields[$shortname]}'. Run scripts/configure.sh (060-courses.php).");
            }
            $form->{'customfield_' . $shortname} = $index;
        } else if ($field->get('type') === 'textarea') {
            $form->{'customfield_' . $shortname . '_editor'} = ['text' => $fields[$shortname], 'format' => FORMAT_PLAIN];
        } else {
            $form->{'customfield_' . $shortname} = $fields[$shortname];
        }
    }
    $handler->instance_form_save($form);

    // ---- Enrolment: pay by transfer (enrol_fee), open now until the start of day 3 ---------------------------
    $fee = enrol_get_plugin('fee');
    $closes = $at($days[3]['date'], '00:00');
    $wanted = ['status' => ENROL_INSTANCE_ENABLED, 'roleid' => $studentrole->id, 'cost' => '1500', 'currency' => 'PKR',
        'customint1' => $account->id, 'enrolenddate' => $closes];
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'fee'], '*', IGNORE_MULTIPLE);
    if (!$instance) {
        $fee->add_instance($course, $wanted + ['enrolstartdate' => time()]); // Open from the moment it is created.
        $say('fee enrolment added: PKR 1,500, closes at the start of day 3');
    } else {
        $differs = array_filter($wanted, static fn($v, $k) => (string) $instance->$k !== (string) $v, ARRAY_FILTER_USE_BOTH);
        if ($differs) {
            $fee->update_instance($instance, (object) ($wanted + ['enrolstartdate' => $instance->enrolstartdate]));
            $say('fee enrolment updated: ' . implode(', ', array_keys($differs)));
        }
    }
    $teacher = $DB->get_record('user', ['username' => $options['teacher'], 'deleted' => 0]);
    if (!$teacher) {
        require_once($CFG->dirroot . '/user/lib.php');
        $password = generate_password(20);
        $userid = user_create_user((object) ['username' => $options['teacher'], 'auth' => 'manual', 'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id, 'firstname' => 'Maulana Khizer', 'lastname' => 'Khalid',
            'email' => 'khizer.khalid@invalid.hikmahonline.com', 'password' => $password], true, false);
        set_user_preference('auth_forcepasswordchange', 1, $userid);
        // Credentials go to a private file only; nothing secret is printed.
        $credfile = (string) $options['credfile'];
        touch($credfile);
        chmod($credfile, 0600);
        file_put_contents($credfile, "username: {$options['teacher']}\npassword: $password\n");
        $teacher = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
        $say("teacher account created; credentials in $credfile (mode 600); password change forced at first login");
    }
    if (!$DB->record_exists('role_assignments', ['userid' => $teacher->id, 'roleid' => $teacherrole->id,
            'contextid' => context_course::instance($course->id)->id])) {
        enrol_try_internal_enrol($course->id, $teacher->id, $teacherrole->id);
        $say("teacher enrolled: {$teacher->username}");
    }

    // ---- Helpers: find an activity by type, section and name; set a section's name and summary --------------
    $find = static function (string $modname, int $sectionnum, string $name) use ($course): ?cm_info {
        foreach (get_fast_modinfo($course->id)->get_instances_of($modname) as $cm) {
            if ((int) $cm->sectionnum === $sectionnum && $cm->name === $name && !$cm->deletioninprogress) {
                return $cm;
            }
        }
        return null;
    };
    $add = static function (string $modname, int $section, array $record) use ($gen, $course, $say): void {
        $gen->create_module($modname, ['course' => $course->id, 'section' => $section] + $record);
        $say("$modname added to section $section: {$record['name']}");
    };

    // The attendance register, once (ensure_for_room adds the sessions and links them to the live classes).
    $register = $DB->get_records('attendance', ['course' => $course->id], 'id', '*', 0, 1);
    if (!$register) {
        $add('attendance', 0, ['name' => 'Attendance register', 'grade' => 100,
            'intro' => '<p>Your attendance for each live class.</p>']);
    }
    $moderators = json_encode([
        ['selectiontype' => 'all', 'selectionid' => 'all', 'role' => 'viewer'],
        ['selectiontype' => 'role', 'selectionid' => (string) $teacherrole->id, 'role' => 'moderator'],
        ['selectiontype' => 'role', 'selectionid' => (string) $DB->get_field('role', 'id', ['shortname' => 'teacher']),
            'role' => 'moderator'],
    ]);

    $track = ['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1];
    foreach ($days as $n => $day) {
        $opens = $at($day['date'], $start);
        $closes = $at($day['date'], $end);
        $label = userdate($opens, '%A %d %B', 'Asia/Karachi', false);

        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $n], '*', MUST_EXIST);
        $sectiondata = ['name' => "Day $n", 'summaryformat' => FORMAT_HTML,
            'summary' => '<p><strong>' . s($day['title']) . '</strong> (' . $label . ')</p><p>' . s($day['about']) . '</p>'];
        if ($section->name !== $sectiondata['name'] || $section->summary !== $sectiondata['summary']) {
            course_update_section($course, $section, $sectiondata);
            $say("section $n set");
        }

        // The live class. Opening and closing times make it a scheduled class: ensure_for_room (also run by
        // the plugin's observer) gives it its attendance session and link, and switches autowrite on once.
        $room = $find('bigbluebuttonbn', $n, 'Live class');
        if (!$room) {
            $add('bigbluebuttonbn', $n, $track + ['name' => 'Live class', 'type' => 0, 'wait' => 1, 'record' => 1,
                'intro' => '<p>' . s($day['title']) . ' is live here on ' . $label . ', 8:00-9:00 PM (Pakistan time). '
                    . 'The recording appears here a few hours after the class.</p>',
                'openingtime' => $opens, 'closingtime' => $closes]);
            $room = $find('bigbluebuttonbn', $n, 'Live class');
            // Set after creation: the test-data generator ignores 'participants'.
            $DB->set_field('bigbluebuttonbn', 'participants', $moderators, ['id' => $room->instance]);
        } else {
            // bbbext_hikmah stores the opening time a few minutes before the class starts (rooms open early);
            // the class start is openingtime + early, so compare and store in that form.
            $early = class_exists('\bbbext_hikmah\local\schedule') ? \bbbext_hikmah\local\schedule::early() : 0;
            $row = $DB->get_record('bigbluebuttonbn', ['id' => $room->instance], 'id, openingtime, closingtime', MUST_EXIST);
            if ((int) $row->openingtime !== $opens - $early || (int) $row->closingtime !== $closes) {
                $DB->update_record('bigbluebuttonbn', (object) ['id' => $row->id, 'openingtime' => $opens - $early,
                    'closingtime' => $closes, 'timemodified' => time()]);
                $say("live class $n times updated");
            }
        }
        foreach ([$room, $find('page', $n, 'Study material')] as $tracked) {
            if ($tracked && ((int) $tracked->completion !== COMPLETION_TRACKING_AUTOMATIC || !$tracked->completionview)) {
                $DB->update_record('course_modules', (object) ['id' => $tracked->id,
                    'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1]);
                $say("completion (view) set on {$tracked->modname} in day $n");
            }
        }
        $result = \local_hikmahattendance\manager::ensure_for_room((int) $room->instance, (int) get_admin()->id);
        if ($result) {
            $say("attendance session for day $n: $result");
        }

        // Study material: a placeholder for the teacher.
        if (!$find('page', $n, 'Study material')) {
            $add('page', $n, $track + ['name' => 'Study material', 'intro' => '', 'contentformat' => FORMAT_HTML,
                'content' => '<p><strong>TODO (teacher):</strong> add the study material for Day ' . $n . ' ('
                    . s($day['title']) . ') here: notes, readings and slides.</p>']);
        }
    }

    // ---- Day 3: course feedback and the certificate ---------------------------------------------------------
    $feedbackcm = $find('feedback', 3, 'Course feedback');
    if (!$feedbackcm) {
        $add('feedback', 3, ['name' => 'Course feedback', 'intro' => '<p>Please tell us what you thought of the course. '
            . 'Submitting this form is part of earning your certificate.</p>',
            'timeopen' => $at($days[3]['date'], $start), 'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionsubmit' => 1]);
        $feedbackcm = $find('feedback', 3, 'Course feedback');
    }
    if (!$DB->record_exists('feedback_item', ['feedback' => $feedbackcm->instance])) {
        $scale = 'r>>>>>1 - Poor|2 - Fair|3 - Good|4 - Very good|5 - Excellent';
        $items = [
            ['multichoice', 'Overall, how would you rate this course?', 'overall', $scale, 1],
            ['multichoice', 'How clear were the explanations?', 'clarity', $scale, 1],
            ['multichoice', 'How was the pace of the classes?', 'pace', 'r>>>>>Too slow|About right|Too fast', 1],
            ['textarea', 'What was the most useful part of the course?', 'useful', '40|4', 1],
            ['textarea', 'Any suggestions to improve the course?', 'suggestions', '40|4', 0],
            ['multichoice', 'Would you recommend this course to others?', 'recommend', 'r>>>>>Yes|No', 1],
        ];
        foreach ($items as $position => [$type, $name, $itemlabel, $presentation, $required]) {
            $DB->insert_record('feedback_item', (object) ['feedback' => $feedbackcm->instance, 'template' => 0,
                'name' => $name, 'label' => $itemlabel, 'presentation' => $presentation, 'typ' => $type, 'hasvalue' => 1,
                'position' => $position + 1, 'required' => $required, 'dependitem' => 0, 'dependvalue' => '', 'options' => '']);
        }
        $say('feedback questions added: ' . count($items));
    }

    if (!$find('coursecertificate', 3, 'Your certificate')) {
        $add('coursecertificate', 3, ['name' => 'Your certificate', 'template' => $template->id,
            'intro' => '<p>Your certificate of completion. It opens once you have completed the course.</p>']);
    }

    // ---- Completion rules: every tracked activity (the feedback included) + minimum grade + minimum attendance;
    // the certificate is restricted to them (local_hikmahcompletion). Course grade and attendance minimums stay at
    // the site defaults.
    rebuild_course_cache($course->id, true);
    foreach (\local_hikmahcompletion\rules::sync($course->id) as $change) {
        $say("rules: $change");
    }

    if ($options['dry-run']) {
        $transaction->rollback(new moodle_exception('dryrun', '', '', null, 'dry run'));
    }
    $transaction->allow_commit();
} catch (\Throwable $e) {
    if (!$transaction->is_disposed()) {
        try {
            $transaction->rollback($e);
        } catch (\Throwable $rolledback) {
            // The rollback rethrows the original problem; report it below.
            unset($rolledback);
        }
    }
    if ($options['dry-run'] && $e instanceof moodle_exception && $e->errorcode === 'dryrun') {
        purge_caches(['courses' => true, 'muc' => true]);
        cli_writeln('Dry run finished; everything rolled back.');
        exit(0);
    }
    cli_error('Failed, nothing saved: ' . $e->getMessage());
}
purge_caches(['courses' => true, 'muc' => true]);
cli_writeln('Done: ' . $CFG->wwwroot . '/course/view.php?id=' . $course->id);
