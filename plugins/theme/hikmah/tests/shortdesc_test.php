<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace theme_hikmah;

use theme_hikmah\local\catalog;

/**
 * Tests for the course short description shown in the course page hero and on cards.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\catalog::limit_words
 */
final class shortdesc_test extends \basic_testcase {
    public function test_short_text_is_kept(): void {
        $this->assertSame('How Islamic law is derived.', catalog::limit_words("  How  Islamic\nlaw is derived.  ", 30));
        $this->assertSame('', catalog::limit_words('', 30));
    }

    public function test_long_text_is_cut_at_the_word_limit(): void {
        $text = implode(' ', array_map(fn($i) => "w$i", range(1, 40)));
        $cut = catalog::limit_words($text, 30);
        $this->assertSame(30, count(explode(' ', $cut)));
        $this->assertStringEndsWith("w30\u{2026}", $cut);
        // Punctuation before the cut is dropped so the ellipsis reads cleanly.
        $this->assertSame("one two\u{2026}", catalog::limit_words('one two, three', 2));
    }
}
