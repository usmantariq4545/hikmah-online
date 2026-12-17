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

use theme_hikmah\admin\setting_lines;
use theme_hikmah\local\featured;
use theme_hikmah\local\footer;

/**
 * Tests for the theme settings page: class time zones, footer links, social links and the featured topic chip.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\featured
 * @covers     \theme_hikmah\local\footer
 * @covers     \theme_hikmah\admin\setting_lines
 */
final class settings_test extends \advanced_testcase {
    public function test_parse_zones(): void {
        $parsed = featured::parse_zones(
            "Pakistan|Asia/Karachi\r\n\n  India | Asia/Kolkata \nMars|Mars/Olympus\nNo zone\n|UTC\nMumbai|+05:30"
        );
        $this->assertSame([['Pakistan', 'Asia/Karachi'], ['India', 'Asia/Kolkata']], $parsed['zones']);
        // Unknown zone, no "|", empty label, and an offset that is not a zone name.
        $this->assertSame([4, 5, 6, 7], $parsed['errors']);

        $default = featured::parse_zones(featured::DEFAULT_ZONES);
        $this->assertSame([], $default['errors']);
        $this->assertCount(4, $default['zones']);
    }

    public function test_zone_label(): void {
        $winter = gmmktime(15, 0, 0, 12, 1, 2026);
        $summer = gmmktime(15, 0, 0, 7, 1, 2026);
        $this->assertSame("PKT \u{00b7} GMT+5", featured::zone_label($winter, 'Asia/Karachi'));
        $this->assertSame("EST \u{00b7} GMT\u{2212}5", featured::zone_label($winter, 'America/New_York'));
        $this->assertSame("EDT \u{00b7} GMT\u{2212}4", featured::zone_label($summer, 'America/New_York'));
        // Numeric abbreviations ("+03") are left out; half and quarter hours keep their minutes.
        $this->assertSame('GMT+3', featured::zone_label($winter, 'Asia/Riyadh'));
        $this->assertSame("IST \u{00b7} GMT+5:30", featured::zone_label($winter, 'Asia/Kolkata'));
        $this->assertSame('GMT+5:45', featured::zone_label($winter, 'Asia/Kathmandu'));
        $this->assertSame("UTC \u{00b7} GMT+0", featured::zone_label($winter, 'UTC'));
    }

    public function test_class_times_follow_setting(): void {
        $this->resetAfterTest();
        $start = gmmktime(15, 0, 0, 12, 1, 2026);

        set_config('classzones', featured::DEFAULT_ZONES, 'theme_hikmah');
        $times = featured::class_times($start, $start + 5400);
        $this->assertSame(['Pakistan', 'Saudi Arabia', 'UAE', 'USA Eastern'], array_column($times, 'title'));
        $this->assertSame("8:00\u{2013}9:30 PM", $times[0]['text']);
        $this->assertSame("EST \u{00b7} GMT\u{2212}5", $times[3]['zone']);

        // A bad line stored by hand is skipped rather than breaking the page.
        set_config('classzones', "UK|Europe/London\nBad|Not/AZone", 'theme_hikmah');
        $times = featured::class_times($start, $start + 5400);
        $this->assertCount(1, $times);
        $this->assertSame("3:00\u{2013}4:30 PM", $times[0]['text']);

        set_config('classzones', '', 'theme_hikmah');
        $this->assertSame([], featured::class_times($start, $start + 5400));
    }

    public function test_parse_links(): void {
        $parsed = footer::parse_links(
            "Top|/theme/hikmah/faq.php\nLearn\nAll|/theme/hikmah/catalog.php?price=free\nSite|https://example.org/x\n" .
            "Bad|javascript:alert(1)\nAlso bad|//evil.example\nNo label|\n|/x\nAnchor|#top\nHelp\nEmpty"
        );
        $this->assertSame([5, 6, 7, 8], $parsed['errors']);
        $this->assertSame([
            ['heading' => '', 'links' => [['Top', '/theme/hikmah/faq.php']]],
            ['heading' => 'Learn', 'links' => [
                ['All', '/theme/hikmah/catalog.php?price=free'],
                ['Site', 'https://example.org/x'],
                ['Anchor', '#top'],
            ]],
            ['heading' => 'Help', 'links' => []],
            ['heading' => 'Empty', 'links' => []],
        ], $parsed['groups']);

        $default = footer::parse_links(footer::DEFAULT_LINKS);
        $this->assertSame([], $default['errors']);
        $this->assertSame(['Explore', 'About Us', 'Student Support', 'Policies'], array_column($default['groups'], 'heading'));
    }

    public function test_links_resolve_site_paths(): void {
        global $CFG;
        $this->resetAfterTest();
        $text = "Learn\nFree|/theme/hikmah/catalog.php?price=free\nOut|https://example.org/\nNone";
        set_config('footerlinks', $text, 'theme_hikmah');
        $groups = footer::links();
        // Columns without links are dropped.
        $this->assertCount(1, $groups);
        $this->assertSame('Learn', $groups[0]['heading']);
        $this->assertStringStartsWith($CFG->wwwroot . '/', $groups[0]['links'][0]['url']);
        $this->assertStringContainsString('price=free', $groups[0]['links'][0]['url']);
        $this->assertSame('https://example.org/', $groups[0]['links'][1]['url']);

        // Links before any heading get a column without a heading, labelled for screen readers.
        set_config('footerlinks', 'FAQ|/theme/hikmah/faq.php', 'theme_hikmah');
        $groups = footer::links();
        $this->assertSame('', $groups[0]['heading']);
        $this->assertSame(get_string('footer_links', 'theme_hikmah'), $groups[0]['label']);
    }

    public function test_social_links(): void {
        $this->resetAfterTest();
        unset_config('whatsapp', 'theme_hikmah');
        unset_config('instagram', 'theme_hikmah');
        $this->assertSame(footer::WHATSAPP, footer::whatsapp_url());
        $this->assertSame(footer::INSTAGRAM, footer::instagram_url());

        set_config('whatsapp', '+44 (20) 7946-0000', 'theme_hikmah');
        $this->assertSame('https://wa.me/442079460000', footer::whatsapp_url());
        $this->assertSame('+44 (20) 7946-0000', footer::whatsapp_number());

        // Empty hides the link.
        set_config('whatsapp', '', 'theme_hikmah');
        set_config('facebook', '', 'theme_hikmah');
        $this->assertSame('', footer::whatsapp_url());
        $this->assertSame('', footer::facebook_url());
    }

    public function test_featured_topic_is_category_name(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category(['name' => 'Sharia & Ethics']);
        // Plain text: the template escapes it once.
        $this->assertSame('Sharia & Ethics', featured::topic((int) $category->id));
        $this->assertSame('', featured::topic(999999));
    }

    public function test_setting_rejects_bad_lines(): void {
        $this->resetAfterTest();
        $setting = new setting_lines(
            'theme_hikmah/classzones',
            'Zones',
            '',
            featured::DEFAULT_ZONES,
            [featured::class, 'parse_zones'],
            'settings_classzones_error'
        );
        $this->assertTrue($setting->validate(featured::DEFAULT_ZONES));
        $this->assertSame(
            get_string('settings_classzones_error', 'theme_hikmah', '2'),
            $setting->validate("Pakistan|Asia/Karachi\nMars|Mars/Olympus")
        );

        $setting = new setting_lines(
            'theme_hikmah/footerlinks',
            'Links',
            '',
            footer::DEFAULT_LINKS,
            [footer::class, 'parse_links'],
            'settings_footerlinks_error'
        );
        $this->assertTrue($setting->validate(footer::DEFAULT_LINKS));
        $this->assertSame(
            get_string('settings_footerlinks_error', 'theme_hikmah', '1, 2'),
            $setting->validate("X|javascript:void(0)\nY|ftp://a")
        );
    }
}
