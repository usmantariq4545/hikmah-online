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

namespace theme_hikmah\local;

use core_course_list_element;
use moodle_url;
use stdClass;

/**
 * Builds the public course detail page: outcomes, syllabus, teachers, access policy and
 * the right enrol action for the current user (PRD CRS-02, ENR-01, ENR-02, ENR-04).
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_detail {
    /** @var array An enrol button with nothing to press; every key the template reads. */
    private const NO_ACTION = ['kind' => 'closed', 'label' => '', 'url' => '', 'disabled' => true, 'post' => false,
        'note' => '', 'notice' => false];

    /**
     * Template context for a course detail page.
     *
     * @param stdClass $course course record
     * @return array
     */
    public static function export(stdClass $course): array {
        global $USER;

        $element = new core_course_list_element($course);
        $context = \context_course::instance($course->id);
        $fields = catalog::get_custom_fields([$course->id])[$course->id] ?? [];
        $enrol = catalog::get_enrol_info([$course->id])[$course->id] ?? null;
        $card = catalog::build_card($element, $fields, $enrol);

        $description = '';
        if (!empty($course->summary)) {
            $summary = file_rewrite_pluginfile_urls($course->summary, 'pluginfile.php', $context->id, 'course', 'summary', null);
            $description = format_text($summary, $course->summaryformat, ['context' => $context, 'overflowdiv' => true]);
        }

        $outcomes = [];
        // The field is a text area: turn block and line-break tags into new lines before reading it.
        $rawoutcomes = preg_replace('#<br\s*/?>|</p>|</li>|</div>#i', "\n", (string) ($fields['outcomes'] ?? ''));
        foreach (preg_split('/\r?\n/', $rawoutcomes) as $line) {
            $line = trim(html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t-•*");
            if ($line !== '') {
                $outcomes[] = ['text' => $line];
            }
        }

        $teachers = [];
        foreach ($element->get_course_contacts() as $contact) {
            $user = \core_user::get_user((int) $contact['user']->id);
            if (!$user || $user->deleted) {
                continue;
            }
            // Same card as the home featured box; the role shows when there are no credentials.
            $teachers[] = featured::teacher_card($user, (string) ($fields['credentials'] ?? ''))
                + ['role' => $contact['rolename']];
        }

        $rooms = featured::rooms($course);
        $facts = self::facts($card, $fields, $course, $rooms);

        $syllabus = self::syllabus($course);
        $canedit = self::can_edit($context);

        return $card + [
            'description' => $description,
            'hasdescription' => $description !== '',
            'outcomes' => $outcomes,
            'hasoutcomes' => !empty($outcomes),
            'syllabus' => $syllabus,
            'showsyllabus' => !empty($syllabus) || $canedit,
            'syllabuseditmode' => $canedit
                ? self::editmode_url($context, new moodle_url('/course/view.php', ['id' => $course->id])) : '',
            'syllabuscanadd' => $canedit && day_actions::can_add($context),
            'dayactionurl' => (new moodle_url('/theme/hikmah/section_action.php'))->out(false),
            'daycourseid' => $course->id,
            'daysesskey' => $canedit ? sesskey() : '',
            'teacherlist' => $teachers,
            'hasteacherlist' => !empty($teachers),
            'eligibility' => (string) ($fields['eligibility'] ?? ''),
            'prerequisites' => (string) ($fields['prerequisites'] ?? ''),
            'accesspolicy' => (string) ($fields['accesspolicy'] ?? ''),
            'facts' => $facts,
            'action' => self::action($course, $enrol, (int) $USER->id),
            'catalogurl' => (new moodle_url('/theme/hikmah/catalog.php'))->out(false),
            'homeurl' => (new moodle_url('/'))->out(false),
        ];
    }

    /**
     * The course facts list shared by the course page and the home page featured box.
     *
     * @param array $card catalog::build_card() result
     * @param array $fields course custom field values
     * @param \stdClass $course
     * @param array $rooms featured::rooms() result
     * @return array list of [key, label, value, istime, start, end, iso]
     */
    public static function facts(array $card, array $fields, \stdClass $course, array $rooms): array {
        $facts = [];
        $add = static function (string $label, ?string $value, array $extra = []) use (&$facts): void {
            if ($value !== null && $value !== '') {
                $facts[] = ['key' => $label, 'label' => get_string($label, 'theme_hikmah'), 'value' => $value,
                    'istime' => !empty($extra)] + $extra;
            }
        };
        $add('fact_mode', $card['mode']);
        $add('fact_language', $card['language']);
        $add('fact_starts', $course->startdate ? userdate($course->startdate, get_string('strftimedate', 'langconfig')) : '');
        $add('fact_ends', !empty($course->enddate) ? userdate($course->enddate, get_string('strftimedate', 'langconfig')) : '');
        if ($rooms) {
            // With a free masterclass first, the usual class time is that of the classes after it.
            $hasfree = class_exists('\paygw_hikmahtransfer\freeplace')
                && \paygw_hikmahtransfer\freeplace::group((int) $course->id);
            $first = ($hasfree ? $rooms[1] ?? null : null) ?? $rooms[0];
            $text = get_string(
                'localtime_pkt',
                'theme_hikmah',
                featured::time_range($first['start'], $first['end'], 'Asia/Karachi')
            );
            $add('fact_classtime', $text, [
                'start' => $first['start'],
                'end' => $first['end'],
                'iso' => gmdate('c', $first['start']),
            ]);
        }
        $add('fact_length', $card['length']);
        $add('fact_access', (string) ($fields['accesspolicy'] ?? ''));
        return $facts;
    }

    /**
     * Section titles and visible activity names: enough for a syllabus, no protected content. Items with access
     * restrictions are marked locked; people who can edit the course also get links to edit each day.
     *
     * @param stdClass $course
     * @return array
     */
    public static function syllabus(stdClass $course): array {
        global $USER;

        $modinfo = get_fast_modinfo($course, -1);
        $format = course_get_format($course);
        $context = \context_course::instance($course->id);
        $canedit = self::can_edit($context);
        // An enrolled learner sees the lock only while the item is still closed to them.
        $usermodinfo = null;
        if (!$canedit && isloggedin() && !isguestuser() && is_enrolled($context, $USER, '', true)) {
            $usermodinfo = get_fast_modinfo($course);
        }
        $genericreason = s(get_string('syllabus_lockedreason', 'theme_hikmah'));
        // Editors also see hidden days (marked), so they can show them again.
        $showhidden = $canedit && has_capability('moodle/course:viewhiddensections', $context);
        $cantoggle = $canedit && day_actions::can_toggle($context);
        $canupdate = $canedit && has_capability('moodle/course:update', $context);
        $canadd = $canedit && has_capability('moodle/course:manageactivities', $context);
        $returnurl = (new moodle_url('/theme/hikmah/course.php', ['id' => $course->id]))->out_as_local_url(false);
        $sections = [];
        $number = 0;
        foreach ($modinfo->get_section_info_all() as $section) {
            if ((!$section->visible && !$showhidden) || (int) $section->section === 0 || !empty($section->component)) {
                continue;
            }
            $items = [];
            foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->cms[$cmid];
                // In a hidden day, core hides the activities too and remembers their own state in visibleold.
                $visible = $cm->visible || (!$section->visible && $cm->visibleold);
                if (!$visible || $cm->deletioninprogress || !$cm->has_view()) {
                    continue;
                }
                // Stealth items ("available but not shown on course page") are reached only by a direct link; the
                // public outline must not list them. Editors still see them, so they can manage them.
                if (!$cm->visibleoncoursepage && !$canedit) {
                    continue;
                }
                $locked = self::is_restricted($cm);
                $usercm = ($locked && $usermodinfo) ? $usermodinfo->get_cm($cmid) : null;
                if ($usercm) {
                    $locked = !$usercm->available;
                }
                $reason = '';
                if ($locked) {
                    $reason = $genericreason;
                    try {
                        if ($canedit) {
                            // Staff may see every condition, so the full description is shown to them only.
                            $info = new \core_availability\info_module($cm);
                            $reason = \core_availability\info::format_info($info->get_full_information(), $course);
                        } else if ($usercm && $usercm->availableinfo) {
                            // A learner gets the same text core shows them on the course page.
                            $reason = \core_availability\info::format_info($usercm->availableinfo, $course);
                        }
                    } catch (\Throwable $e) {
                        debugging('Hikmah syllabus lock reason: ' . $e->getMessage(), DEBUG_DEVELOPER);
                    }
                }
                $items[] = [
                    'name' => $cm->get_formatted_name(),
                    'type' => $cm->modfullname,
                    'icon' => $cm->get_icon_url()->out(false),
                    'locked' => $locked,
                    'reason' => $reason,
                ];
            }
            $number++;
            $name = $format->get_section_name($section);
            $row = [
                'number' => $number,
                'name' => $name,
                'items' => $items,
                'countlabel' => count($items) === 1 ? get_string('detail_item', 'theme_hikmah')
                    : get_string('detail_items', 'theme_hikmah', count($items)),
                'hasitems' => !empty($items),
                'open' => $number === 1,
                'hidden' => !$section->visible,
                'canedit' => $canedit,
                'cantoggle' => $cantoggle,
            ];
            $plainname = strip_tags($name);
            if ($canupdate) {
                // Core editsection.php needs moodle/course:update.
                $editurl = new moodle_url('/course/editsection.php', ['id' => $section->id, 'returnurl' => $returnurl]);
                $row['editurl'] = $editurl->out(false);
                $row['editlabel'] = get_string('syllabus_editday_aria', 'theme_hikmah', $plainname);
            }
            if ($canadd) {
                $row['addurl'] = self::editmode_url($context, new moodle_url('/course/section.php', ['id' => $section->id]));
                $row['addlabel'] = get_string('syllabus_addactivity_aria', 'theme_hikmah', $plainname);
            }
            if ($cantoggle) {
                $show = !$section->visible;
                $row['sectionid'] = $section->id;
                $row['toggleaction'] = $show ? 'show' : 'hide';
                $row['togglelabel'] = get_string('syllabus_' . $row['toggleaction'] . 'day', 'theme_hikmah');
                $row['togglearia'] = get_string('syllabus_' . $row['toggleaction'] . 'day_aria', 'theme_hikmah', $plainname);
            }
            $sections[] = $row;
        }
        return $sections;
    }

    /**
     * Whether an activity has access restrictions (e.g. a certificate that needs the course rules met).
     *
     * @param \cm_info $cm
     * @return bool
     */
    public static function is_restricted(\cm_info $cm): bool {
        if (empty($cm->availability)) {
            return false;
        }
        $tree = json_decode($cm->availability);
        return !empty($tree->c);
    }

    /**
     * Whether the current user may edit the course's days and activities. Never true for visitors or guests.
     *
     * @param \context_course $context
     * @return bool
     */
    public static function can_edit(\context_course $context): bool {
        return isloggedin() && !isguestuser()
            && has_any_capability(['moodle/course:update', 'moodle/course:manageactivities'], $context);
    }

    /**
     * Link that turns editing on through core editmode.php (as the edit switch does) and opens the given page.
     *
     * @param \context_course $context
     * @param moodle_url $page
     * @return string
     */
    public static function editmode_url(\context_course $context, moodle_url $page): string {
        return (new moodle_url('/editmode.php', [
            'setmode' => 1,
            'context' => $context->id,
            'pageurl' => $page->out_as_local_url(false),
            'sesskey' => sesskey(),
        ]))->out(false);
    }

    /**
     * The enrol action the current user sees. In a paid course with free places (a free masterclass) there is also a
     * 'second' button: visitors choose between the free place and the full course, and a learner on a free place can
     * pay for the rest.
     *
     * @param stdClass $course
     * @param stdClass|null $enrol catalog::get_enrol_info() entry
     * @param int $userid
     * @return array template context for the enrol card
     */
    public static function action(stdClass $course, ?stdClass $enrol, int $userid): array {
        $main = self::main_action($course, $enrol, $userid) + ['second' => false];
        if (empty($enrol->free)) {
            return $main;
        }
        if ($main['kind'] === 'enrolled' && \paygw_hikmahtransfer\freeplace::has((int) $course->id, $userid)) {
            $main['notice'] = ['class' => 'hk-enrol__status--success', 'text' => get_string('status_freeplace', 'theme_hikmah')];
            $pay = self::pay_action($enrol, $userid);
            if ($enrol->state === 'open') {
                if ($pay['kind'] === 'pay') {
                    $pay['label'] = get_string('cta_unlock', 'theme_hikmah');
                }
                $main['notice'] = $pay['notice'] ?: $main['notice'];
                $main['second'] = $pay;
            }
            return $main;
        }
        if ($enrol->free->state !== 'open' || in_array($main['kind'], ['enrolled', 'staff'], true)) {
            return $main;
        }
        $free = self::free_action($course);
        if ($main['kind'] === 'login') {
            $free = array_merge($main, ['note' => '']);
        }
        $free['label'] = get_string('cta_joinfree', 'theme_hikmah');
        $free['note'] = get_string('cta_joinfree_note', 'theme_hikmah');
        $free['notice'] = $main['notice'];
        if (in_array($main['kind'], ['pay', 'login'], true)) {
            $main['label'] = get_string('cta_fullcourse', 'theme_hikmah');
        }
        $free['second'] = $main['disabled'] ? false : $main;
        return $free;
    }

    /**
     * The banner on the course's own pages for a learner on a free place: what the full course adds and the button to
     * get it (or to see a payment already sent). Null for everyone else.
     *
     * @param stdClass $course
     * @return array|null
     */
    public static function unlock(stdClass $course): ?array {
        global $USER;
        $enrol = catalog::get_enrol_info([$course->id])[$course->id];
        if (!$enrol->free || !\paygw_hikmahtransfer\freeplace::has((int) $course->id, (int) $USER->id)) {
            return null;
        }
        $second = self::action($course, $enrol, (int) $USER->id)['second'];
        return $second ? [
            'title' => get_string('status_freeplace', 'theme_hikmah'),
            'text' => $second['notice']['text']
                ?? get_string('unlock_text', 'theme_hikmah', catalog::price_label([], $enrol)['label']),
            'label' => $second['label'],
            'url' => $second['url'],
        ] : null;
    }

    /**
     * Free, instant enrolment: a one-click POST back to the detail page.
     *
     * @param stdClass $course
     * @return array
     */
    private static function free_action(stdClass $course): array {
        return array_merge(self::NO_ACTION, [
            'kind' => 'free',
            'label' => get_string('cta_enrolfree', 'theme_hikmah'),
            'url' => (new moodle_url('/theme/hikmah/course.php', ['id' => $course->id]))->out(false),
            'disabled' => false,
            'post' => true,
            'sesskey' => sesskey(),
            'note' => get_string('cta_free_note', 'theme_hikmah'),
        ]);
    }

    /**
     * Pay by transfer, or the state of the payment this user already sent.
     *
     * @param stdClass $enrol catalog::get_enrol_info() entry of a paid course
     * @param int $userid
     * @return array
     */
    private static function pay_action(stdClass $enrol, int $userid): array {
        $payurl = new moodle_url('/payment/gateway/hikmahtransfer/pay.php', [
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'itemid' => $enrol->instance->id,
        ]);
        $action = array_merge(self::NO_ACTION, [
            'kind' => 'pay',
            'label' => get_string('cta_pay', 'theme_hikmah'),
            'url' => $payurl->out(false),
            'disabled' => false,
            'note' => get_string('cta_pay_note', 'theme_hikmah'),
        ]);
        if (class_exists('\paygw_hikmahtransfer\request')) {
            $request = \paygw_hikmahtransfer\request::latest_for_user('enrol_fee', 'fee', (int) $enrol->instance->id, $userid);
            if ($request) {
                $statusurl = new moodle_url('/payment/gateway/hikmahtransfer/status.php', ['id' => $request->id]);
                switch ($request->status) {
                    case 'pending':
                        $action['kind'] = 'pending';
                        $action['label'] = get_string('cta_viewpayment', 'theme_hikmah');
                        $action['url'] = $statusurl->out(false);
                        $action['notice'] = [
                            'class' => 'hk-enrol__status--pending',
                            'text' => get_string('status_paymentpending', 'theme_hikmah'),
                        ];
                        $action['note'] = '';
                        break;
                    case 'resubmit':
                        $action['kind'] = 'resubmit';
                        $action['label'] = get_string('cta_resubmit', 'theme_hikmah');
                        $action['notice'] = [
                            'class' => 'hk-enrol__status--pending',
                            'text' => get_string('status_paymentresubmit', 'theme_hikmah'),
                        ];
                        break;
                    case 'rejected':
                        $action['notice'] = [
                            'class' => 'hk-enrol__status--danger',
                            'text' => get_string('status_paymentrejected', 'theme_hikmah'),
                        ];
                        break;
                }
            }
        }
        return $action;
    }

    /**
     * Decide which single enrol action the current user sees.
     *
     * @param stdClass $course
     * @param stdClass|null $enrol
     * @param int $userid
     * @return array template context for the enrol card
     */
    private static function main_action(stdClass $course, ?stdClass $enrol, int $userid): array {
        global $DB;

        $context = \context_course::instance($course->id);
        $courseurl = new moodle_url('/course/view.php', ['id' => $course->id]);
        $action = array_merge(self::NO_ACTION, ['label' => get_string('cta_closed', 'theme_hikmah')]);

        $loggedin = isloggedin() && !isguestuser();

        if ($loggedin && is_enrolled($context, $userid, '', true)) {
            return array_merge($action, [
                'kind' => 'enrolled',
                'label' => get_string('cta_gotocourse', 'theme_hikmah'),
                'url' => $courseurl->out(false),
                'disabled' => false,
                'notice' => ['class' => 'hk-enrol__status--success', 'text' => get_string('status_enrolled', 'theme_hikmah')],
            ]);
        }
        if ($loggedin && has_capability('moodle/course:view', $context)) {
            return array_merge($action, [
                'kind' => 'staff',
                'label' => get_string('cta_opencourse', 'theme_hikmah'),
                'url' => $courseurl->out(false),
                'disabled' => false,
            ]);
        }

        if (!$enrol || $enrol->type === 'closed') {
            return $action;
        }
        switch ($enrol->state) {
            case 'notyet':
                $action['label'] = get_string(
                    'cta_notyet',
                    'theme_hikmah',
                    userdate($enrol->opens, get_string('strftimedate', 'langconfig'))
                );
                return $action;
            case 'ended':
            case 'closed':
                return $action;
            case 'full':
                $action['label'] = get_string('cta_full', 'theme_hikmah');
                return $action;
        }

        if (!$loggedin) {
            return array_merge($action, [
                'kind' => 'login',
                'label' => get_string('cta_login', 'theme_hikmah'),
                'url' => (new moodle_url('/theme/hikmah/course.php', ['id' => $course->id, 'login' => 1]))->out(false),
                'disabled' => false,
                'note' => get_string('cta_login_note', 'theme_hikmah'),
            ]);
        }

        if ($enrol->type === 'paid') {
            return self::pay_action($enrol, $userid);
        }

        if ($enrol->type === 'approval') {
            // Note: enrol_apply records a new application as suspended (1) and a wait-listed one as 2.
            $waiting = $DB->record_exists_select(
                'user_enrolments',
                'enrolid = :enrolid AND userid = :userid AND status IN (1, 2)',
                ['enrolid' => $enrol->instance->id, 'userid' => $userid]
            );
            if ($waiting) {
                return array_merge($action, [
                    'kind' => 'waiting',
                    'label' => get_string('cta_applied', 'theme_hikmah'),
                    'notice' => [
                        'class' => 'hk-enrol__status--pending',
                        'text' => get_string('status_applicationpending', 'theme_hikmah'),
                    ],
                ]);
            }
            return array_merge($action, [
                'kind' => 'apply',
                'label' => get_string('cta_apply', 'theme_hikmah'),
                'url' => (new moodle_url('/enrol/index.php', ['id' => $course->id]))->out(false),
                'disabled' => false,
                'note' => get_string('cta_apply_note', 'theme_hikmah'),
            ]);
        }

        return self::free_action($course);
    }
}
