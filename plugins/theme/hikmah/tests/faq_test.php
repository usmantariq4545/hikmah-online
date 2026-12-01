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

namespace theme_hikmah;

use theme_hikmah\local\faq;

/**
 * Tests for the editable FAQ: the "Questions" parser, the fallback to the language strings and the home page count.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\faq
 */
final class faq_test extends \advanced_testcase {
    public function test_blocks_separated_by_blank_line(): void {
        $result = faq::parse("Q: First?\nAnswer one.\nAnswer two.\n\nQ: Second?\nAnswer.\n");
        $this->assertSame([], $result['errors']);
        $this->assertCount(2, $result['items']);
        $this->assertSame('First?', $result['items'][0]['question']);
        $this->assertSame("Answer one.\nAnswer two.", $result['items'][0]['answer']);
        $this->assertSame('Second?', $result['items'][1]['question']);
        $this->assertSame('Answer.', $result['items'][1]['answer']);
    }

    public function test_extra_blank_lines_and_spaces_are_ignored(): void {
        $result = faq::parse("\n\n  Q:   Spaced?  \n  line  \n\n\n\nQ: Next?\nx");
        $this->assertSame([], $result['errors']);
        $this->assertCount(2, $result['items']);
        $this->assertSame('Spaced?', $result['items'][0]['question']);
        $this->assertSame('line', $result['items'][0]['answer']);
    }

    public function test_answer_without_question_reports_its_line(): void {
        $result = faq::parse("Answer without question\n\nQ: Ok?\nyes");
        $this->assertSame([1], $result['errors']);
        $this->assertCount(1, $result['items']);
        $this->assertSame('Ok?', $result['items'][0]['question']);
    }

    public function test_question_without_answer_reports_its_line(): void {
        $result = faq::parse("Q: Lonely?\n\nQ: Fine?\nyes");
        $this->assertSame([1], $result['errors']);
        $this->assertCount(1, $result['items']);
        $this->assertSame('Fine?', $result['items'][0]['question']);
    }

    public function test_empty_question_is_an_error(): void {
        $result = faq::parse("Q:\nanswer");
        $this->assertSame([1, 2], $result['errors']);
        $this->assertSame([], $result['items']);
    }

    public function test_lines_mark_line_breaks(): void {
        $this->assertSame(
            [['line' => 'a', 'br' => true], ['line' => 'b', 'br' => false]],
            faq::lines("a\nb")
        );
    }

    public function test_items_read_the_setting(): void {
        $this->resetAfterTest(true);
        set_config('faqquestions', "Q: Custom?\nCustom answer.", 'theme_hikmah');
        $items = faq::items();
        $this->assertCount(1, $items);
        $this->assertSame('Custom?', $items[0]['question']);
        $this->assertSame('Custom answer.', $items[0]['answer']);
    }

    public function test_unset_setting_falls_back_to_language_strings(): void {
        $this->resetAfterTest(true);
        unset_config('faqquestions', 'theme_hikmah');
        $this->assertFalse(faq::is_set());
        $this->assertSame(get_string('faq_q1', 'theme_hikmah'), faq::items()[0]['question']);
        $this->assertCount(8, faq::items());
    }

    public function test_empty_setting_falls_back_to_language_strings(): void {
        $this->resetAfterTest(true);
        set_config('faqquestions', '', 'theme_hikmah');
        $this->assertTrue(faq::is_set());
        $this->assertCount(8, faq::items());
    }

    public function test_setting_with_no_valid_block_falls_back(): void {
        $this->resetAfterTest(true);
        set_config('faqquestions', "just an answer", 'theme_hikmah');
        $this->assertCount(8, faq::items());
    }

    public function test_default_text_gives_today_questions(): void {
        $expected = [];
        for ($i = 1; $i <= 8; $i++) {
            $expected[] = [
                'question' => get_string("faq_q$i", 'theme_hikmah'),
                'answer' => get_string("faq_a$i", 'theme_hikmah'),
            ];
        }
        $parsed = faq::parse(faq::default_text());
        $this->assertSame([], $parsed['errors']);
        $this->assertSame($expected, $parsed['items']);
    }

    public function test_home_count_defaults_and_limits(): void {
        $this->resetAfterTest(true);
        unset_config('faqhomecount', 'theme_hikmah');
        $this->assertSame(5, faq::home_count());
        set_config('faqhomecount', '0', 'theme_hikmah');
        $this->assertSame(0, faq::home_count());
        set_config('faqhomecount', '12', 'theme_hikmah');
        $this->assertSame(8, faq::home_count());
    }
}
