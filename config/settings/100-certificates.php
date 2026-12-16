<?php
// 100 — Certificates (CERT-01 to CERT-04): one site-level Hikmah template with learner name,
// course, issue date, unique code and QR code; public verification.
//
// Caution from the PRD: never change the course category structure without a backup. A reported
// issue deleted tool_certificate templates and revoked issued certificates.
//
// The template is edited on the platform (Site administration > Certificates > Manage certificate
// templates). This script lays out the elements only while the template has none (a new template, or one
// whose elements were all removed); after that the editor's version stays, even when HIKMAH_CERT_LAYOUT
// changes. To replace staff edits with the layout below, run once with HIKMAH_CERT_REBUILD=1
// (HIKMAH_CERT_REBUILD=1 scripts/configure.sh); every run with it set rebuilds again.
require(__DIR__ . '/lib.php');

global $CFG, $DB;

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

// The one standard template. Course scripts find it by this exact name (also the constant
// HIKMAH_CERT_TEMPLATE) and attach it with mod_coursecertificate. Design source:
// config/assets/certificate-seal.html (palette in docs/design.md). The old name is renamed in place.
const HIKMAH_CERT_TEMPLATE = 'Hikmah Online — Standard certificate';
// Version of the layout below, stored in core/hikmah_cert_layout when it is applied. Bumping it no longer
// rebuilds a template that has elements; it only prints a note (see the header).
const HIKMAH_CERT_LAYOUT = '2026-12-16.1';

// PDF fonts. Moodle only reads a custom font folder ($CFG->dataroot/fonts) when it also holds the standard
// TCPDF fonts, so those are copied in first. Jost 500 and Inter 400/600 (SIL OFL, static instances in
// config/assets/fonts/) are then converted to TCPDF fonts there. Files that exist are left alone.
$fontdir = $CFG->dataroot . '/fonts/';
$stockdir = $CFG->dirroot . '/lib/tcpdf/fonts/';
if (!is_dir($fontdir)) {
    make_writable_directory($fontdir);
}
$copied = 0;
foreach (glob($stockdir . '*') as $stockfile) {
    if (is_file($stockfile) && !file_exists($fontdir . basename($stockfile))) {
        copy($stockfile, $fontdir . basename($stockfile));
        $copied++;
    }
}
if ($copied) {
    hk_changed("$copied standard PDF font files copied to $fontdir");
}
require_once($CFG->libdir . '/pdflib.php');
foreach (['hikmahjost500', 'hikmahinter400', 'hikmahinter600'] as $font) {
    if (file_exists($fontdir . $font . '.php')) {
        continue;
    }
    \TCPDF_FONTS::addTTFfont(__DIR__ . '/../assets/fonts/' . $font . '.ttf', 'TrueTypeUnicode', '', 32, $fontdir);
    if (!file_exists($fontdir . $font . '.php')) {
        cli_error("PDF font $font could not be converted");
    }
    hk_changed("PDF font $font installed");
}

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

if (!class_exists('\certificateelement_hikmah\element')) {
    cli_writeln('  note: certificateelement_hikmah is not installed yet (run the upgrade first); layout not applied');
} else if (!($rebuild = (bool) hk_env('HIKMAH_CERT_REBUILD')) && $DB->count_records_sql(
        'SELECT COUNT(1) FROM {tool_certificate_elements} e JOIN {tool_certificate_pages} p ON p.id = e.pageid
          WHERE p.templateid = ?', [$template->get_id()])) {
    if (get_config('core', 'hikmah_cert_layout') !== HIKMAH_CERT_LAYOUT) {
        cli_writeln('  note: certificate layout left as edited in the template editor; to rebuild it from code ('
            . HIKMAH_CERT_LAYOUT . ') run with HIKMAH_CERT_REBUILD=1');
    }
} else {
    // A4 landscape, 297 x 210 mm. refpoint 0 = top left, 1 = centre of the element.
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

    // The static art (photo band, logo, seal, dashed rules, labels, QR frame) is the background image rendered
    // from the HTML by scripts/dev/make_certificate_bg.py. The elements sit on the HTML's positions
    // (px x 0.2646 = mm, pt = px x 0.75). Names in Arabic or Urdu switch to FreeSans inside the element.
    $fs = get_file_storage();
    $usercontext = context_user::instance(get_admin()->id);
    $draftid = file_get_unused_draft_itemid();
    $fs->create_file_from_pathname([
        'contextid' => $usercontext->id, 'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid,
        'filepath' => '/', 'filename' => 'certificate-bg.png',
    ], __DIR__ . '/../assets/certificate-bg.png');
    $element = \tool_certificate\element::instance(0, (object) ['pageid' => $pageid, 'element' => 'image']);
    $element->save_form_data((object) ['pageid' => $pageid, 'element' => 'image', 'name' => 'Background',
        'image' => $draftid, 'refpoint' => 0, 'width' => 297, 'height' => 210, 'isbackground' => 1]);

    $ink = '#1a1a1a';
    $muted = '#5c5b55';
    $left = 31.75; // 120 px.
    $field = function (string $what) {
        return json_encode(['field' => $what]);
    };
    $elements = [
        // Header line beside the logo: the course category, white, centred on the divider.
        ['hikmah', 'Header course line', ['data' => $field('category'), 'font' => 'hikmahjost500', 'fontsize' => 16.5,
            'colour' => '#ffffff', 'posx' => 93.1, 'posy' => 29, 'width' => 120, 'refpoint' => 0]],
        ['hikmah', 'Learner name', ['data' => $field('name'), 'font' => 'hikmahjost500', 'fontsize' => 36,
            'colour' => $ink, 'posx' => $left, 'posy' => 76.2, 'width' => 185, 'refpoint' => 0]],
        ['text', 'Completed', ['data' => 'has successfully completed the online course', 'font' => 'hikmahinter400',
            'fontsize' => 12.75, 'colour' => $muted, 'posx' => $left, 'posy' => 111.4, 'width' => 185, 'refpoint' => 0]],
        ['hikmah', 'Course name', ['data' => $field('course'), 'font' => 'hikmahjost500', 'fontsize' => 31.5,
            'colour' => $ink, 'posx' => $left, 'posy' => 119.9, 'width' => 185, 'refpoint' => 0]],
        ['hikmah', 'Sub-line', ['data' => $field('subline'), 'font' => 'hikmahinter400', 'fontsize' => 12,
            'colour' => $muted, 'posx' => $left, 'posy' => 138, 'width' => 185, 'refpoint' => 0]],
        ['hikmah', 'Issue date', ['data' => $field('date'), 'font' => 'hikmahinter600', 'fontsize' => 13.5,
            'colour' => $ink, 'posx' => $left, 'posy' => 165.1, 'width' => 55, 'refpoint' => 0]],
        ['code', 'Certificate code', ['data' => json_encode(['display' => 1]), 'font' => 'hikmahinter600',
            'fontsize' => 13.5, 'colour' => $ink, 'posx' => 102.1, 'posy' => 165.1, 'width' => 63, 'refpoint' => 0]],
        // Verification QR: encodes <wwwroot>/admin/tool/certificate/index.php?code=<code>. 29 mm inside the white frame.
        ['code', 'QR code', ['data' => json_encode(['display' => 4]), 'posx' => 230.5, 'posy' => 155.9, 'width' => 29,
            'refpoint' => 0]],
        // Site host under the QR, from $CFG->wwwroot.
        ['hikmah', 'Site host', ['data' => $field('host'), 'font' => 'hikmahinter400', 'fontsize' => 9,
            'colour' => '#0a6a9c', 'posx' => 245, 'posy' => 194.5, 'width' => 50, 'refpoint' => 1]],
    ];
    foreach ($elements as [$type, $elementname, $data]) {
        // tool_certificate stores sizes and positions as whole mm / pt (PARAM_INT); decimals are rejected.
        foreach (['fontsize', 'posx', 'posy', 'width'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = (int) round($data[$key]);
            }
        }
        $element = \tool_certificate\element::instance(0, (object) ['pageid' => $pageid, 'element' => $type]);
        $element->save((object) array_merge([
            'pageid' => $pageid,
            'element' => $type,
            'name' => $elementname,
            'font' => 'hikmahinter400',
        ], $data));
    }
    set_config('hikmah_cert_layout', HIKMAH_CERT_LAYOUT);
    hk_changed('certificate layout ' . HIKMAH_CERT_LAYOUT . ($rebuild ? ' rebuilt (HIKMAH_CERT_REBUILD)' : ' applied'));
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
