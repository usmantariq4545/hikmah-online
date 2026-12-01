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

use theme_hikmah\local\home2;

/**
 * Tests for the "Topic links" setting: parsing, line numbers on bad lines and the link each home page topic gets.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\home2
 */
final class topic_links_test extends \advanced_testcase {
    /** @var string[] Topic names used by the parser tests. */
    private const NAMES = ['Seerah', 'Faith'];

    public function test_category_id_links_to_filtered_catalog(): void {
        $result = home2::parse_topic_links("Seerah|3", self::NAMES);
        $this->assertSame([], $result['errors']);
        $this->assertStringContainsString('/theme/hikmah/catalog.php', $result['links']['seerah']);
        $this->assertStringContainsString('category=3', $result['links']['seerah']);
    }

    public function test_url_is_kept_and_names_match_ignoring_case(): void {
        $result = home2::parse_topic_links("  faith | /theme/hikmah/catalog.php?mode=live \n\n", self::NAMES);
        $this->assertSame([], $result['errors']);
        $this->assertStringEndsWith('/theme/hikmah/catalog.php?mode=live', $result['links']['faith']);

        $result = home2::parse_topic_links("Faith|https://example.org/path", self::NAMES);
        $this->assertSame('https://example.org/path', $result['links']['faith']);
    }

    public function test_bad_lines_report_their_line_numbers(): void {
        $text = "Seerah|3\n\nUnknown topic|3\nFaith\nFaith|0\nFaith|javascript:alert(1)\nSeerah|2";
        $result = home2::parse_topic_links($text, self::NAMES);
        $this->assertSame([3, 4, 5, 6], $result['errors']);
        // The valid lines are still read, the last one winning for a repeated topic.
        $this->assertStringContainsString('category=2', $result['links']['seerah']);
        $this->assertArrayNotHasKey('faith', $result['links']);
    }

    public function test_topic_without_line_keeps_full_catalog(): void {
        $this->resetAfterTest(true);
        unset_config('topiclinks', 'theme_hikmah');
        $this->assertSame([], home2::topic_links());

        $catalog = (new \moodle_url('/theme/hikmah/catalog.php'))->out(false);
        $topics = home2::export()['topics'];
        foreach ($topics as $topic) {
            $this->assertSame($catalog, $topic['url']);
        }
    }

    public function test_export_uses_configured_link_for_matching_topic(): void {
        $this->resetAfterTest(true);
        $faith = get_string('home2_topic_faith', 'theme_hikmah');
        set_config('topiclinks', "{$faith}|2\nNot a topic|5", 'theme_hikmah');
        $catalog = (new \moodle_url('/theme/hikmah/catalog.php'))->out(false);

        $urls = [];
        foreach (home2::export()['topics'] as $topic) {
            $urls[$topic['name']] = $topic['url'];
        }
        $this->assertStringContainsString('category=2', $urls[$faith]);
        $this->assertSame($catalog, $urls[get_string('home2_topic_seerah', 'theme_hikmah')]);
    }
}
