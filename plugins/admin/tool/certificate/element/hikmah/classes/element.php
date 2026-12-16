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

namespace certificateelement_hikmah;

/**
 * One element for the dynamic text of the Hikmah standard certificate.
 *
 * The field setting picks what it prints: learner name, course category, course name (last words on a
 * yellow box), the sub-line, the issue date or the site host. Layout, font, size and colour are the
 * usual element settings.
 *
 * @package    certificateelement_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element extends \tool_certificate\element {
    /** @var string Learner full name. */
    const FIELD_NAME = 'name';
    /** @var string Course category name. */
    const FIELD_CATEGORY = 'category';
    /** @var string Course full name with the last two words highlighted. */
    const FIELD_COURSE = 'course';
    /** @var string Sub-line under the course name. */
    const FIELD_SUBLINE = 'subline';
    /** @var string Issue date, like 3 December 2026. */
    const FIELD_DATE = 'date';
    /** @var string Host of the site address. */
    const FIELD_HOST = 'host';

    /** @var string Shortname of the optional course custom field that overrides the sub-line. */
    const SUBLINE_FIELD = 'certsubline';

    /**
     * The fields this element can print.
     *
     * @return string[] field => language string key
     */
    protected static function fields(): array {
        return [
            self::FIELD_NAME => 'field_name',
            self::FIELD_CATEGORY => 'field_category',
            self::FIELD_COURSE => 'field_course',
            self::FIELD_SUBLINE => 'field_subline',
            self::FIELD_DATE => 'field_date',
            self::FIELD_HOST => 'field_host',
        ];
    }

    /**
     * Adds the field picker and the common element settings.
     *
     * @param \MoodleQuickForm $mform
     */
    public function render_form_elements($mform) {
        $options = [];
        foreach (self::fields() as $field => $key) {
            $options[$field] = get_string($key, 'certificateelement_hikmah');
        }
        $mform->addElement('select', 'field', get_string('field', 'certificateelement_hikmah'), $options);
        $mform->setDefault('field', self::FIELD_NAME);
        parent::render_form_elements($mform);
    }

    /**
     * Saves the chosen field.
     *
     * @param \stdClass $data
     */
    public function save_form_data(\stdClass $data) {
        $data->data = json_encode(['field' => $data->field]);
        parent::save_form_data($data);
    }

    /**
     * Fills the edit form.
     *
     * @return \stdClass|array
     */
    public function prepare_data_for_form() {
        $record = parent::prepare_data_for_form();
        $record->field = $this->get_field();
        return $record;
    }

    /**
     * The field this element prints.
     *
     * @return string
     */
    protected function get_field(): string {
        $info = @json_decode((string) $this->get_data(), true);
        $field = is_array($info) ? ($info['field'] ?? '') : '';
        return array_key_exists($field, self::fields()) ? $field : self::FIELD_NAME;
    }

    /**
     * Draws the element on the PDF.
     *
     * @param \pdf $pdf
     * @param bool $preview true for the template preview
     * @param \stdClass $user the learner
     * @param \stdClass $issue the issue, with courseid when issued from a course
     */
    public function render($pdf, $preview, $user, $issue) {
        $courseid = (int) ($issue->courseid ?? 0);
        $time = (!$preview && !empty($issue->timecreated)) ? (int) $issue->timecreated : time();
        $field = $this->get_field();
        $html = $this->build_html($field, $user, $courseid, $time, $preview);
        if ($field === self::FIELD_COURSE) {
            $html = $this->fit_one_line($pdf, $html);
        }
        \tool_certificate\element_helper::render_content($pdf, $this, $html);
    }

    /**
     * Shrinks the course name so it stays on one line: a second line would run into the sub-line below it.
     *
     * @param \pdf $pdf
     * @param string $html the course name HTML
     * @return string
     */
    protected function fit_one_line($pdf, string $html): string {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        [$font, $attr] = \tool_certificate\element_helper::get_font($this);
        $size = (float) $this->get_fontsize();
        $room = (float) $this->get_width() - 4; // Margin for the highlight box padding.
        $width = $pdf->GetStringWidth($text, $font, $attr, $size);
        if ($room <= 0 || $width <= $room) {
            return $html;
        }
        $fitted = max(14, floor($size * $room / $width * 10) / 10);
        return '<span style="font-size:' . $fitted . 'pt">' . $html . '</span>';
    }

    /**
     * Draws the element in the template editor, with sample data.
     *
     * @return string
     */
    public function render_html() {
        global $USER;
        $html = $this->build_html($this->get_field(), $USER, 0, time(), true);
        return \tool_certificate\element_helper::render_html_content($this, $html);
    }

    /**
     * Builds the HTML for one field.
     *
     * @param string $field
     * @param \stdClass $user
     * @param int $courseid 0 when there is no course
     * @param int $time issue time
     * @param bool $preview use sample text when the course has no data
     * @return string
     */
    protected function build_html(string $field, \stdClass $user, int $courseid, int $time, bool $preview): string {
        global $CFG;
        $course = $courseid ? get_course($courseid) : null;
        switch ($field) {
            case self::FIELD_CATEGORY:
                $text = $course ? $this->category_name($course) : '';
                return s($text !== '' || !$preview ? $text : 'Foundations of Fiqh');
            case self::FIELD_COURSE:
                $name = $course ? format_string($course->fullname, true, ['context' => \context_course::instance($course->id)])
                    : 'The World Behind an Islamic Ruling';
                return $this->highlight_last_words($name);
            case self::FIELD_SUBLINE:
                return s($this->subline($course, $preview));
            case self::FIELD_DATE:
                return s($this->format_date($time));
            case self::FIELD_HOST:
                return s((string) parse_url($CFG->wwwroot, PHP_URL_HOST));
            default:
                $name = fullname($user);
                // Jost has no Arabic letters: names in Arabic or Urdu use FreeSans, which does.
                if (preg_match('/\p{Arabic}/u', $name)) {
                    return '<span style="font-family:freesans">' . s($name) . '</span>';
                }
                return s($name);
        }
    }

    /**
     * Course category name.
     *
     * @param \stdClass $course
     * @return string
     */
    protected function category_name(\stdClass $course): string {
        $category = \core_course_category::get($course->category, IGNORE_MISSING);
        return $category ? $category->get_formatted_name() : '';
    }

    /**
     * Puts the last two words (one word if there is only one) on the yellow highlight box.
     *
     * @param string $name
     * @return string safe HTML
     */
    protected function highlight_last_words(string $name): string {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return '';
        }
        $count = count($words) > 2 ? 2 : 1;
        $head = array_slice($words, 0, count($words) - $count);
        $tail = array_slice($words, -$count);
        $html = $head ? s(implode(' ', $head)) . ' ' : '';
        return $html . '<span style="background-color:#ffe000">&nbsp;' . s(implode(' ', $tail)) . '&nbsp;</span>';
    }

    /**
     * The sub-line: the optional course custom field, else "Live sessions with {teacher} · {dates}",
     * else the generic line.
     *
     * @param \stdClass|null $course
     * @param bool $preview
     * @return string plain text
     */
    protected function subline(?\stdClass $course, bool $preview): string {
        $generic = get_string('subline_generic', 'certificateelement_hikmah');
        if (!$course) {
            return $preview ? get_string('subline_sample', 'certificateelement_hikmah') : $generic;
        }
        $handler = \core_course\customfield\course_handler::create();
        foreach ($handler->get_instance_data($course->id, true) as $data) {
            if ($data->get_field()->get('shortname') === self::SUBLINE_FIELD) {
                $value = trim(strip_tags((string) $data->export_value()));
                if ($value !== '') {
                    return $value;
                }
            }
        }
        $teacher = '';
        foreach ((new \core_course_list_element($course))->get_course_contacts() as $contact) {
            $teacher = $contact['username'];
            break;
        }
        [$first, $last] = $this->class_dates($course);
        $dates = $this->format_range($first, $last);
        if ($teacher === '' || $dates === '') {
            return $generic;
        }
        return get_string('subline_live', 'certificateelement_hikmah', ['teacher' => $teacher, 'dates' => $dates]);
    }

    /**
     * First and last live class of the course (BigBlueButton opening times), else the course start and end dates.
     *
     * @param \stdClass $course
     * @return int[] [first, last]
     */
    protected function class_dates(\stdClass $course): array {
        global $DB;
        $range = $DB->get_record_sql('SELECT MIN(openingtime) AS first, MAX(openingtime) AS last FROM {bigbluebuttonbn}
            WHERE course = ? AND openingtime > 0', [$course->id]);
        if ($range && (int) $range->first > 0) {
            return [(int) $range->first, (int) $range->last];
        }
        return [(int) $course->startdate, (int) $course->enddate];
    }

    /**
     * A date like 3 December 2026 (no leading zero).
     *
     * @param int $time
     * @return string
     */
    protected function format_date(int $time): string {
        $tz = \core_date::get_server_timezone();
        return (int) userdate($time, '%d', $tz) . ' ' . userdate($time, '%B %Y', $tz);
    }

    /**
     * A date range like 7–9 December 2026, 28 November – 2 December 2026 or 3 December 2026.
     *
     * @param int $start
     * @param int $end 0 when not set
     * @return string empty when there is no start date
     */
    protected function format_range(int $start, int $end): string {
        if ($start <= 0) {
            return '';
        }
        $tz = \core_date::get_server_timezone();
        $day = function (int $t) use ($tz): int {
            return (int) userdate($t, '%d', $tz);
        };
        if ($end <= $start || userdate($start, '%Y%m%d', $tz) === userdate($end, '%Y%m%d', $tz)) {
            return $this->format_date($start);
        }
        $sameyear = userdate($start, '%Y', $tz) === userdate($end, '%Y', $tz);
        if ($sameyear && userdate($start, '%m', $tz) === userdate($end, '%m', $tz)) {
            return $day($start) . '–' . $day($end) . ' ' . userdate($end, '%B %Y', $tz);
        }
        if ($sameyear) {
            return $day($start) . ' ' . userdate($start, '%B', $tz) . ' – ' . $this->format_date($end);
        }
        return $this->format_date($start) . ' – ' . $this->format_date($end);
    }
}
