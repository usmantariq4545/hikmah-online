<?php
// Creates or updates the course "The Sacred Bond": a free masterclass on 31 December 2026 (8:00 to 9:00 PM Pakistan time)
// and four paid live classes on 5, 7, 9 and 11 January 2027 (8:00 to 9:30 PM), PKR 4,000 by bank transfer.
// One course, one registration (owner, 2026-12-26): a learner joins free and sees the masterclass; paying, now or later,
// puts them in the "Full course" group, which opens everything else (paygw_hikmahtransfer\freeplace).
// Idempotent: running it again changes only what differs. A new course starts hidden; --publish shows it.
//
// Feed the file on stdin (inside the moodle container, as www-data):
//   HIKMAH_ENV=prod scripts/dc.sh exec -T -u www-data -w /var/www/moodle moodle php - [--dry-run] [--publish] \
//       < scripts/courses/sacred-bond.php
// --dry-run does everything inside a database transaction, checks what a free and a paying learner can open with a
// temporary learner, and rolls it all back.
//
// Needs: the payment account "hikmah" (070-enrol.php), the certificate template (100-certificates.php) and the teacher.

define('CLI_SCRIPT', true);
require('/var/www/moodle/config.php');
foreach (['/clilib.php', '/testing/generator/lib.php', '/completionlib.php', '/gradelib.php', '/enrollib.php'] as $lib) {
    require_once($CFG->libdir . $lib);
}
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/group/lib.php');

use local_hikmahattendance\manager;
use paygw_hikmahtransfer\freeplace;

[$options] = cli_get_params(['dry-run' => false, 'publish' => false, 'teacher' => 'khizer.khalid'], []);
\core\session\manager::set_user(get_admin());

const HK_IDNUMBER = 'sacred-bond';
const HK_TEMPLATE = 'Hikmah Online — Standard certificate';
const HK_CATEGORY = 'Sharia and Ethics';
const HK_PRICE = '4000';

$zone = new DateTimeZone('Asia/Karachi');
$at = static fn(string $date, string $time): int => (new DateTime("$date $time", $zone))->getTimestamp();
$say = static function (string $what): void {
    cli_writeln('  ' . $what);
};

// ---- Content (from the owner's poster) --------------------------------------------------------------------------
// Section 1 is the free masterclass; the others are the paid classes.
$days = [
    1 => ['date' => '2026-12-31', 'end' => '21:00', 'title' => 'Free masterclass',
        'about' => 'An introductory session with two scholars: Maulana Khizer Khalid and Mufti Muhammad ibn Adam al-Kawthari '
            . '(Founder, Darul Iftaa Leicester; student of Mufti Taqi Usmani). Free for everyone.'],
    2 => ['date' => '2027-01-05', 'end' => '21:30', 'title' => 'The Purpose of Marriage',
        'about' => 'Understanding marriage beyond companionship: its spiritual foundations, objectives, responsibilities, '
            . 'and place in the life of a Muslim.'],
    3 => ['date' => '2027-01-07', 'end' => '21:30', 'title' => 'Building a Strong Marital Foundation',
        'about' => 'Expectations, compatibility, rights, responsibilities, and the foundations of a healthy relationship.'],
    4 => ['date' => '2027-01-09', 'end' => '21:30', 'title' => 'Understanding Problems Within a Marriage',
        'about' => 'Exploring common marital challenges, their underlying causes, and how couples can approach them '
            . 'constructively.'],
    5 => ['date' => '2027-01-11', 'end' => '21:30', 'title' => 'The Sunnah of Marriage',
        'about' => 'The Prophet ﷺ as a husband.'],
];
$last = array_key_last($days);
$start = '20:00';
$summary = '<p>Building a marriage rooted in faith, love and mercy. A five-session live course with Maulana Khizer Khalid, '
    . 'Co-founder, Hikmah Institute.</p>'
    . '<p><strong>Start with the free masterclass</strong> on Thursday 31 December 2026, 8:00-9:00 PM Pakistan time, with '
    . 'Maulana Khizer Khalid and Mufti Muhammad ibn Adam al-Kawthari (Founder, Darul Iftaa Leicester). Come to the masterclass '
    . 'only, or enroll in the full course for all four classes, their recordings and the certificate.</p>'
    . '<p>Taught in English and Urdu.</p>';
$fields = [
    'mode' => 'Live',
    'language' => 'English and Urdu',
    'length' => 'Free masterclass + 4 live classes of 90 minutes',
    'schedule' => 'Free masterclass: Thu 31 December 2026, 8:00-9:00 PM Pakistan time. Full course: Tue 5, Thu 7, Sat 9 and '
        . 'Mon 11 January 2027, 8:00-9:30 PM Pakistan time (UAE 7:00-8:30 PM, Saudi Arabia 6:00-7:30 PM, UK 3:00-4:30 PM, '
        . 'USA Eastern 10:00-11:30 AM).',
    'price' => HK_PRICE,
    'currency' => 'PKR',
    'accesspolicy' => 'The masterclass opens as soon as you join. The full course opens when your payment is approved; you can '
        . 'enroll at any time and watch the recordings of classes you missed.',
    'eligibility' => 'Open to everyone.',
    'shortdesc' => 'Building a marriage rooted in faith, love and mercy. Starts with a free masterclass.',
    'credentials' => 'Co-Founder, Hikmah Institute · Aalimiyyah Graduate',
    'outcomes' => implode("\n", array_map(
        static fn(array $d): string => $d['title'] . ': ' . $d['about'],
        array_slice($days, 1)
    )),
];
$welcome = 'Assalamu alaikum {$a->firstname},' . "\n\n"
    . 'Your place in the free masterclass of {$a->coursename} is confirmed.' . "\n\n"
    . 'When: Thursday 31 December 2026, 8:00 to 9:00 PM Pakistan time. The classroom opens at 7:45 PM.' . "\n"
    . 'Where: log in at ' . $CFG->wwwroot . ' and open the course from your dashboard.' . "\n\n"
    . 'If you would like the four classes in January too, open the course and choose "Unlock the full course".';

// ---- Lookups that must exist before anything is changed ---------------------------------------------------------
if (!class_exists(freeplace::class)) {
    cli_error('Free places are not on this site yet. Release the branch with paygw_hikmahtransfer 2026122600 first.');
}
$account = $DB->get_record('payment_accounts', ['idnumber' => 'hikmah', 'archived' => 0]);
$template = $DB->get_record('tool_certificate_templates', ['name' => HK_TEMPLATE]);
$category = $DB->get_record('course_categories', ['name' => HK_CATEGORY, 'parent' => 0]);
$teacher = $DB->get_record('user', ['username' => $options['teacher'], 'deleted' => 0]);
$missing = array_keys(array_filter(['payment account' => !$account, 'certificate template' => !$template,
    'category' => !$category, 'teacher account' => !$teacher]));
if ($missing) {
    cli_error('Missing on this site: ' . implode(', ', $missing));
}
$studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
$teacherrole = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);

$gen = new testing_data_generator();
$transaction = $DB->start_delegated_transaction();
try {
    // ---- Course -------------------------------------------------------------------------------------------------
    $data = ['fullname' => 'The Sacred Bond', 'summary' => $summary, 'summaryformat' => FORMAT_HTML,
        'startdate' => $at($days[1]['date'], '00:00'), 'enddate' => 0, 'enablecompletion' => 1, 'category' => $category->id];
    $course = $DB->get_record('course', ['idnumber' => HK_IDNUMBER]);
    if (!$course) {
        $course = create_course((object) ($data + ['shortname' => 'SACRED-BOND', 'idnumber' => HK_IDNUMBER,
            'format' => 'topics', 'numsections' => $last, 'visible' => 0]));
        $say('course created (hidden)');
    } else if ($changed = array_filter($data, static fn($v, $k) => (string) $course->$k !== (string) $v, ARRAY_FILTER_USE_BOTH)) {
        update_course((object) ($data + ['id' => $course->id]));
        $say('course updated: ' . implode(', ', array_keys($changed)));
    }
    $course = get_course($course->id);
    course_create_sections_if_missing($course, range(0, $last));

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
                throw new moodle_exception('error', '', '', null, "Course field $shortname has no option '{$fields[$shortname]}'");
            }
            $form->{'customfield_' . $shortname} = $index;
        } else if ($field->get('type') === 'textarea') {
            $form->{'customfield_' . $shortname . '_editor'} = ['text' => $fields[$shortname], 'format' => FORMAT_PLAIN];
        } else {
            $form->{'customfield_' . $shortname} = $fields[$shortname];
        }
    }
    $handler->instance_form_save($form);

    // ---- The full-course group; it must exist before anyone is enrolled ------------------------------------------
    $group = freeplace::group($course->id);
    $groupid = $group ? (int) $group->id : (int) groups_create_group((object) ['courseid' => $course->id,
        'name' => 'Full course', 'idnumber' => freeplace::GROUP,
        'description' => '<p>Learners with the full course. Paying adds them by itself.</p>', 'descriptionformat' => FORMAT_HTML]);
    if (!$group) {
        $say('group created: Full course');
    }
    $only = static fn(bool $show): string => json_encode(['op' => '&', 'c' => [['type' => 'group', 'id' => $groupid]],
        'showc' => [$show]]);

    // ---- Enrolment: free places until the masterclass ends; the paid course stays open (recordings) ----------------
    $methods = [
        'fee' => ['status' => ENROL_INSTANCE_ENABLED, 'roleid' => $studentrole->id, 'cost' => HK_PRICE, 'currency' => 'PKR',
            'customint1' => $account->id, 'enrolenddate' => 0],
        'self' => ['status' => ENROL_INSTANCE_ENABLED, 'roleid' => $studentrole->id, 'name' => 'Free masterclass',
            'password' => '', 'customint1' => 0, 'customint2' => 0, 'customint3' => 0, 'customint4' => ENROL_SEND_EMAIL_FROM_NOREPLY,
            'customint5' => 0, 'customint6' => 1, 'customtext1' => $welcome,
            'enrolenddate' => $at($days[1]['date'], $days[1]['end'])],
    ];
    foreach ($methods as $name => $wanted) {
        $plugin = enrol_get_plugin($name);
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => $name], '*', IGNORE_MULTIPLE);
        if (!$instance) {
            $plugin->add_instance($course, $wanted + ['enrolstartdate' => 0]);
            $say("$name enrolment added");
        } else if (
            $differs = array_filter($wanted, static fn($v, $k) => $k === 'cost' ? (float) $instance->$k !== (float) $v
                : (string) $instance->$k !== (string) $v, ARRAY_FILTER_USE_BOTH)
        ) {
            $plugin->update_instance($instance, (object) ($wanted + ['enrolstartdate' => $instance->enrolstartdate]));
            $say("$name enrolment updated: " . implode(', ', array_keys($differs)));
        }
    }
    $context = context_course::instance($course->id);
    if (!$DB->record_exists('role_assignments', ['userid' => $teacher->id, 'roleid' => $teacherrole->id,
            'contextid' => $context->id])) {
        enrol_try_internal_enrol($course->id, $teacher->id, $teacherrole->id);
        $say("teacher enrolled: {$teacher->username}");
    }
    foreach (array_keys(get_enrolled_users($context, '', 0, 'u.id')) as $userid) {
        if (freeplace::has($course->id, (int) $userid)) {
            freeplace::sync($course->id, (int) $userid); // Anyone enrolled before the group existed.
        }
    }

    // ---- Helpers --------------------------------------------------------------------------------------------------
    $find = static function (string $modname, int $sectionnum) use ($course): ?cm_info {
        foreach (get_fast_modinfo($course->id)->get_instances_of($modname) as $cm) {
            if ((int) $cm->sectionnum === $sectionnum && !$cm->deletioninprogress) {
                return $cm;
            }
        }
        return null;
    };
    $add = static function (string $modname, int $section, array $record) use ($gen, $course, $say, $find): cm_info {
        $gen->create_module($modname, ['course' => $course->id, 'section' => $section] + $record);
        rebuild_course_cache($course->id, true);
        $say("$modname added to section $section: {$record['name']}");
        return $find($modname, $section);
    };
    $restrict = static function (cm_info $cm, string $availability) use ($DB, $say): void {
        if ((string) $cm->availability !== $availability) {
            $DB->set_field('course_modules', 'availability', $availability, ['id' => $cm->id]);
            $say("{$cm->modname} {$cm->id} opens with the full course only");
        }
    };

    // The register is for the paid classes, so learners on a free place do not see it.
    $register = $find('attendance', 0) ?? $add('attendance', 0, ['name' => 'Attendance register', 'grade' => 100,
        'intro' => '<p>Your attendance for each live class.</p>']);
    $restrict($register, $only(false));

    $moderators = json_encode([
        ['selectiontype' => 'all', 'selectionid' => 'all', 'role' => 'viewer'],
        ['selectiontype' => 'role', 'selectionid' => (string) $teacherrole->id, 'role' => 'moderator'],
        ['selectiontype' => 'role', 'selectionid' => (string) $DB->get_field('role', 'id', ['shortname' => 'teacher']),
            'role' => 'moderator'],
    ]);
    $early = class_exists('\bbbext_hikmah\local\schedule') ? \bbbext_hikmah\local\schedule::early() : 0;

    // ---- One section and live class per day -------------------------------------------------------------------------
    foreach ($days as $n => $day) {
        $free = $n === 1;
        $opens = $at($day['date'], $start);
        $closes = $at($day['date'], $day['end']);
        $label = userdate($opens, '%A %d %B %Y', 'Asia/Karachi', false);
        $until = (new DateTime('@' . $closes))->setTimezone($zone)->format('g:i A');

        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $n], '*', MUST_EXIST);
        $wanted = ['name' => $day['title'], 'summaryformat' => FORMAT_HTML, 'availability' => $free ? null : $only(true),
            'summary' => '<p><strong>' . $label . ', 8:00-' . $until . ' (Pakistan time)</strong></p><p>' . s($day['about']) . '</p>'];
        if (array_filter($wanted, static fn($v, $k) => (string) $section->$k !== (string) $v, ARRAY_FILTER_USE_BOTH)) {
            course_update_section($course, $section, $wanted);
            $say("section $n set: {$day['title']}");
        }

        $room = $find('bigbluebuttonbn', $n);
        if (!$room) {
            // The masterclass does not count towards the certificate, so it has no completion tracking.
            $room = $add('bigbluebuttonbn', $n, ['name' => 'Live class', 'type' => 0, 'wait' => 1, 'record' => 1,
                'intro' => '<p>' . s($day['title']) . ' is live here on ' . $label . ', 8:00-' . $until . ' (Pakistan time). '
                    . 'The recording appears here a few hours after the class.</p>',
                'openingtime' => $opens, 'closingtime' => $closes]
                + ($free ? ['completion' => COMPLETION_TRACKING_NONE]
                    : ['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1]));
            // Set after creation: the test-data generator ignores 'participants'.
            $DB->set_field('bigbluebuttonbn', 'participants', $moderators, ['id' => $room->instance]);
        } else {
            // The stored opening time is the class start minus the early opening (bbbext_hikmah).
            $row = $DB->get_record('bigbluebuttonbn', ['id' => $room->instance], 'id, openingtime, closingtime', MUST_EXIST);
            if ((int) $row->openingtime !== $opens - $early || (int) $row->closingtime !== $closes) {
                $DB->update_record('bigbluebuttonbn', (object) ['id' => $row->id, 'openingtime' => $opens - $early,
                    'closingtime' => $closes, 'timemodified' => time()]);
                $say("live class $n times updated");
            }
        }
        if (!$free) {
            $restrict($room, $only(true));
        }
        if ($result = manager::ensure_for_room((int) $room->instance, (int) get_admin()->id)) {
            $say("attendance session for section $n: $result");
        }
        // No register marks for the masterclass.
        $link = $DB->get_record(manager::TABLE_LINK, ['bbbid' => $room->instance]);
        if ($free && $link && !$link->cancelled) {
            $link->cancelled = 1;
            manager::save_link($link, (int) get_admin()->id);
            $say('masterclass left out of the register');
        }
    }

    // ---- Last class: feedback and the certificate (the section is for the full course, so both are too) ---------------
    $feedback = $find('feedback', $last) ?? $add('feedback', $last, ['name' => 'Course feedback',
        'intro' => '<p>Please tell us what you thought of the course. Submitting this form is part of earning your '
            . 'certificate.</p>', 'timeopen' => $at($days[$last]['date'], $start),
        'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionsubmit' => 1]);
    if (!$DB->record_exists('feedback_item', ['feedback' => $feedback->instance])) {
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
            $DB->insert_record('feedback_item', (object) ['feedback' => $feedback->instance, 'template' => 0,
                'name' => $name, 'label' => $itemlabel, 'presentation' => $presentation, 'typ' => $type, 'hasvalue' => 1,
                'position' => $position + 1, 'required' => $required, 'dependitem' => 0, 'dependvalue' => '', 'options' => '']);
        }
        $say('feedback questions added: ' . count($items));
    }
    $find('coursecertificate', $last) ?? $add('coursecertificate', $last, ['name' => 'Your certificate',
        'template' => $template->id, 'intro' => '<p>Your certificate of completion. It opens once you have completed the course.</p>']);

    rebuild_course_cache($course->id, true);
    foreach (\local_hikmahcompletion\rules::sync($course->id) as $change) {
        $say("rules: $change");
    }
    if ($options['publish'] && !$course->visible) {
        course_change_visibility($course->id, true);
        $say('course published');
    }

    if ($options['dry-run']) {
        // A temporary learner joins free, then has a paid enrolment: what can they open? (emailstop: no mail to them.)
        $learner = $gen->create_user(['emailstop' => 1]);
        $open = static function () use ($course, $learner): array {
            get_fast_modinfo(0, 0, true);
            $names = [];
            foreach (get_fast_modinfo($course->id, $learner->id)->get_cms() as $cm) {
                if ($cm->uservisible) {
                    $names[] = $cm->sectionnum . ':' . $cm->modname;
                }
            }
            sort($names);
            return $names;
        };
        $enrol = static function (string $name) use ($DB, $course, $learner, $studentrole): void {
            $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => $name], '*', MUST_EXIST);
            enrol_get_plugin($name)->enrol_user($instance, $learner->id, $studentrole->id);
        };
        $rooms = static fn(array $names): int => count(array_filter($names, static fn($n) => str_ends_with($n, 'bigbluebuttonbn')));
        $DB->set_field('course', 'visible', 1, ['id' => $course->id]);
        $enrol('self');
        $free = $open();
        $say('free learner opens: ' . implode(', ', $free));
        $enrol('fee');
        $paid = $open();
        $say('paying learner opens: ' . implode(', ', $paid));
        $methods = $DB->get_fieldset_sql('SELECT e.enrol FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
            WHERE e.courseid = ? AND ue.userid = ?', [$course->id, $learner->id]);
        $checks = [
            'free learner opens the masterclass and no paid activity' => $rooms($free) === 1
                && !array_diff($free, ['0:forum', '1:bigbluebuttonbn']),
            'paying learner opens all classes' => $rooms($paid) === count($days),
            'one enrolment after paying' => $methods === ['fee'],
        ];
        foreach ($checks as $what => $ok) {
            $say(($ok ? 'OK    ' : 'FAIL  ') . $what);
        }
        throw new moodle_exception(in_array(false, $checks, true) ? 'dryrunfailed' : 'dryrun');
    }
    $transaction->allow_commit();
} catch (\Throwable $e) {
    if (!$transaction->is_disposed()) {
        try {
            $transaction->rollback($e);
        } catch (\Throwable $rolledback) {
            unset($rolledback); // The rollback rethrows the original problem; it is reported below.
        }
    }
    purge_caches(['courses' => true, 'muc' => true]);
    if ($options['dry-run'] && $e instanceof moodle_exception && $e->errorcode === 'dryrun') {
        cli_writeln('Dry run finished; everything rolled back.');
        exit(0);
    }
    cli_error('Failed, nothing saved: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
}
purge_caches(['courses' => true, 'muc' => true]);
cli_writeln('Done: ' . $CFG->wwwroot . '/theme/hikmah/course.php?id=' . $course->id);
