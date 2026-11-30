<?php
// 100 — Certificates (CERT-01 to CERT-04): one site-level Hikmah template with learner name,
// course, issue date, unique code and QR code; public verification.
//
// Caution from the PRD: never change the course category structure without a backup. A reported
// issue deleted tool_certificate templates and revoked issued certificates.
require(__DIR__ . '/lib.php');

global $DB;

if (!class_exists('\tool_certificate\template')) {
    cli_writeln('  note: tool_certificate is not installed; skipping');
    hk_done(__FILE__);
    return;
}

foreach (['coursecertificate'] as $module) {
    if ($DB->record_exists('modules', ['name' => $module]) && !$DB->get_field('modules', 'visible', ['name' => $module])) {
        \core\plugininfo\mod::enable_plugin($module, 1);
        hk_changed("$module activity enabled");
    }
}

// The one standard template. Course scripts find it by this exact name (also used as a constant:
// HIKMAH_CERT_TEMPLATE) and attach it with mod_coursecertificate. Design source: docs/design.md. The old name is renamed in place.
const HIKMAH_CERT_TEMPLATE = 'Hikmah Online — Standard certificate';
// Bump when the layout below changes: the elements are then rebuilt once. Edits made in the template
// editor survive re-runs while this stays the same.
const HIKMAH_CERT_LAYOUT = '2026-11-30.2';

$name = HIKMAH_CERT_TEMPLATE;
$system = context_system::instance();
$oldname = 'Hikmah certificate of completion';
$templateid = $DB->get_field('tool_certificate_templates', 'id', ['name' => $name]);
if (!$templateid && ($oldid = $DB->get_field('tool_certificate_templates', 'id', ['name' => $oldname]))) {
    $DB->set_field('tool_certificate_templates', 'name', $name, ['id' => $oldid]);
    $templateid = $oldid;
    hk_changed("certificate template renamed to '$name'");
}
if ($templateid) {
    $template = \tool_certificate\template::instance($templateid);
} else {
    $template = \tool_certificate\template::create((object) ['name' => $name, 'contextid' => $system->id, 'shared' => 1]);
    hk_changed("certificate template '$name' created");
}

if (get_config('core', 'hikmah_cert_layout') !== HIKMAH_CERT_LAYOUT) {
    // A4 landscape, 297 x 210 mm. refpoint 1 = position is the centre of the element, 0 = top left.
    $pages = $template->get_pages();
    if ($pages) {
        $page = reset($pages);
        foreach ($DB->get_fieldset_select('tool_certificate_elements', 'id', 'pageid = ?', [$page->get_id()]) as $eid) {
            $template->delete_element($eid);
        }
    } else {
        $page = $template->new_page();
    }
    $page->save((object) ['width' => 297, 'height' => 210, 'leftmargin' => 0, 'rightmargin' => 0]);
    $pageid = $page->get_id();

    // Colours and layout follow docs/design.md. Fonts: Jost/Inter cannot be embedded in TCPDF without converting
    // the TTFs on a PHP host, so the closest built-ins are used: helvetica (Latin) and freesans/freeserif, which
    // also carry Arabic and Urdu letters for learner and course names.
    $ink = '#1a1a1a';
    $muted = '#5c5b55';
    $sky = '#0a6a9c'; // sky-deep.
    $signatory = hk_env('CERT_SIGNATORY', 'Maulana Khizer Khalid · Co-founder, Hikmah Institute');

    // Images: background and logo come from config/assets/; the file goes into the element's file area.
    // The white logo sits on the ink band drawn in the background.
    $images = [
        ['Background', 'certificate-bg.png', ['width' => 297, 'height' => 210, 'isbackground' => 1]],
        ['Logo', 'hikmah-logo-light.png', ['width' => 50, 'height' => 0, 'isbackground' => 0, 'posx' => 20, 'posy' => 10]],
    ];
    $fs = get_file_storage();
    $usercontext = context_user::instance(get_admin()->id);
    foreach ($images as [$elementname, $file, $data]) {
        $draftid = file_get_unused_draft_itemid();
        $fs->create_file_from_pathname([
            'contextid' => $usercontext->id, 'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid,
            'filepath' => '/', 'filename' => $file,
        ], __DIR__ . '/../assets/' . $file);
        $element = \tool_certificate\element::instance(0, (object) ['pageid' => $pageid, 'element' => 'image']);
        $element->save_form_data((object) array_merge(['pageid' => $pageid, 'element' => 'image',
            'name' => $elementname, 'image' => $draftid, 'refpoint' => 0], $data));
    }

    // Left aligned, refpoint 0 (top left), content column x 20 to 277.
    $elements = [
        ['text', 'Eyebrow', ['data' => 'CERTIFICATE OF COMPLETION', 'font' => 'helvetica', 'fontsize' => 12,
            'colour' => $ink, 'posx' => 34, 'posy' => 57, 'width' => 0, 'refpoint' => 0, 'alignment' => 'L']],
        ['text', 'Lead', ['data' => 'This certificate is proudly presented to', 'fontsize' => 12, 'colour' => $muted,
            'posx' => 20, 'posy' => 72, 'width' => 257, 'refpoint' => 0, 'alignment' => 'L']],
        ['userfield', 'Learner name', ['data' => 'fullname', 'font' => 'freesans', 'fontsize' => 34, 'colour' => $ink,
            'posx' => 20, 'posy' => 82, 'width' => 257, 'refpoint' => 0, 'alignment' => 'L']],
        ['text', 'Completed', ['data' => 'has successfully completed the course', 'fontsize' => 13, 'colour' => $muted,
            'posx' => 20, 'posy' => 104, 'width' => 257, 'refpoint' => 0, 'alignment' => 'L']],
        ['program', 'Course name', ['data' => json_encode(['display' => 'coursefullname']), 'font' => 'freesans',
            'fontsize' => 24, 'colour' => $sky, 'posx' => 20, 'posy' => 113, 'width' => 257, 'refpoint' => 0,
            'alignment' => 'L']],
        ['text', 'Sub text', ['data' => 'offered by Hikmah Online, demonstrating commitment to learning and '
            . 'understanding of the course content', 'fontsize' => 11, 'colour' => $muted, 'posx' => 20, 'posy' => 134,
            'width' => 190, 'refpoint' => 0, 'alignment' => 'L']],
        ['text', 'Issued label', ['data' => 'ISSUED', 'fontsize' => 9, 'colour' => $muted, 'posx' => 20, 'posy' => 160,
            'width' => 0, 'refpoint' => 0, 'alignment' => 'L']],
        ['date', 'Issue date', ['data' => json_encode(['dateitem' => -1, 'dateformat' => 'strftimedate']),
            'fontsize' => 12, 'colour' => $ink, 'posx' => 20, 'posy' => 166, 'width' => 0, 'refpoint' => 0,
            'alignment' => 'L']],
        ['text', 'Code label', ['data' => 'CERTIFICATE CODE', 'fontsize' => 9, 'colour' => $muted, 'posx' => 20,
            'posy' => 178, 'width' => 0, 'refpoint' => 0, 'alignment' => 'L']],
        ['code', 'Code', ['data' => json_encode(['display' => 1]), 'fontsize' => 12, 'colour' => $ink, 'posx' => 20,
            'posy' => 184, 'width' => 0, 'refpoint' => 0, 'alignment' => 'L']],
        ['text', 'Signatory', ['data' => $signatory, 'font' => 'freesans', 'fontsize' => 10, 'colour' => $ink,
            'posx' => 123, 'posy' => 176, 'width' => 90, 'refpoint' => 1, 'alignment' => 'C']],
        ['code', 'QR code', ['data' => json_encode(['display' => 4]), 'posx' => 192, 'posy' => 160, 'width' => 28,
            'refpoint' => 0]],
        ['text', 'Verify hint', ['data' => 'SCAN TO VERIFY', 'fontsize' => 8, 'colour' => $muted, 'posx' => 206,
            'posy' => 191, 'width' => 0, 'refpoint' => 1, 'alignment' => 'C']],
    ];
    foreach ($elements as [$type, $elementname, $data]) {
        $element = \tool_certificate\element::instance(0, (object) ['pageid' => $pageid, 'element' => $type]);
        $element->save((object) array_merge([
            'pageid' => $pageid,
            'element' => $type,
            'name' => $elementname,
            'font' => 'freesans',
        ], $data));
    }
    set_config('hikmah_cert_layout', HIKMAH_CERT_LAYOUT);
    hk_changed('certificate layout ' . HIKMAH_CERT_LAYOUT . ' applied');
}

// Public verification: the capability goes to guests and signed-in users (plugin default);
// make sure nobody has taken it away.
foreach (['guest', 'user'] as $shortname) {
    $roleid = (int) $DB->get_field('role', 'id', ['shortname' => $shortname]);
    if ($roleid) {
        hk_role_cap($roleid, 'tool/certificate:verify', CAP_ALLOW);
    }
}

// Certificate rules (owner's decision, 2026-11-20): each course sets its minimum grade and attendance
// (course fields certgrade / certattendance, or its "Certificate rules" page); these are the defaults.
// Every course with a certificate is brought in line once here; after that its own edits re-apply them.
if (class_exists('\local_hikmahcompletion\rules')) {
    hk_set('defaultgrade', 50, 'local_hikmahcompletion');
    hk_set('defaultattendance', 75, 'local_hikmahcompletion');
    $certcourses = $DB->get_fieldset_sql("SELECT DISTINCT cm.course FROM {course_modules} cm
        JOIN {modules} m ON m.id = cm.module AND m.name = 'coursecertificate' WHERE cm.deletioninprogress = 0");
    foreach ($certcourses as $courseid) {
        foreach (\local_hikmahcompletion\rules::sync((int) $courseid) as $change) {
            hk_changed("certificate rules, course $courseid: $change");
        }
    }
}

hk_done(__FILE__);
