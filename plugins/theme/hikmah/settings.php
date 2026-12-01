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

/**
 * Theme settings: Site administration > Appearance > Themes > Hikmah, tabs "Home page", "FAQ" and "Footer".
 *
 * The same defaults are written by config/settings/120-theme.php on a fresh server. Nothing caches the
 * featured course, the FAQ or the footer, so a saved change shows on the next page load without purging caches.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use theme_hikmah\admin\setting_lines;
use theme_hikmah\local\faq;
use theme_hikmah\local\featured;
use theme_hikmah\local\footer;
use theme_hikmah\local\home2;

if ($ADMIN->fulltree) {
    $settings = new theme_boost_admin_settingspage_tabs('themesettinghikmah', get_string('configtitle', 'theme_hikmah'));

    $page = new admin_settingpage('theme_hikmah_home', get_string('settings_home', 'theme_hikmah'));
    $page->add(new admin_setting_configselect(
        'theme_hikmah/featuredcourseid',
        get_string('settings_featuredcourse', 'theme_hikmah'),
        get_string('settings_featuredcourse_desc', 'theme_hikmah'),
        0,
        featured::course_choices()
    ));
    $page->add(new setting_lines(
        'theme_hikmah/classzones',
        get_string('settings_classzones', 'theme_hikmah'),
        get_string('settings_classzones_desc', 'theme_hikmah'),
        featured::DEFAULT_ZONES,
        [featured::class, 'parse_zones'],
        'settings_classzones_error'
    ));
    $page->add(new setting_lines(
        'theme_hikmah/topiclinks',
        get_string('settings_topiclinks', 'theme_hikmah'),
        get_string('settings_topiclinks_desc', 'theme_hikmah'),
        '',
        [home2::class, 'parse_topic_links'],
        'settings_topiclinks_error'
    ));
    $settings->add($page);

    $page = new admin_settingpage('theme_hikmah_faq', get_string('settings_faq', 'theme_hikmah'));
    $page->add(new setting_lines(
        'theme_hikmah/faqquestions',
        get_string('settings_faqquestions', 'theme_hikmah'),
        get_string('settings_faqquestions_desc', 'theme_hikmah'),
        faq::default_text(),
        [faq::class, 'parse'],
        'settings_faqquestions_error'
    ));
    $page->add(new admin_setting_configselect(
        'theme_hikmah/faqhomecount',
        get_string('settings_faqhomecount', 'theme_hikmah'),
        get_string('settings_faqhomecount_desc', 'theme_hikmah'),
        (string) faq::HOME_COUNT,
        array_combine(array_map('strval', range(0, 8)), array_map('strval', range(0, 8)))
    ));
    $settings->add($page);

    $page = new admin_settingpage('theme_hikmah_footer', get_string('settings_footer', 'theme_hikmah'));
    $page->add(new setting_lines(
        'theme_hikmah/footerlinks',
        get_string('settings_footerlinks', 'theme_hikmah'),
        get_string('settings_footerlinks_desc', 'theme_hikmah'),
        footer::DEFAULT_LINKS,
        [footer::class, 'parse_links'],
        'settings_footerlinks_error'
    ));
    $page->add(new admin_setting_configtext(
        'theme_hikmah/whatsapp',
        get_string('settings_whatsapp', 'theme_hikmah'),
        get_string('settings_whatsapp_desc', 'theme_hikmah'),
        footer::DEFAULT_WHATSAPP_NUMBER,
        '/^\+?[0-9 ()-]*$/'
    ));
    $page->add(new admin_setting_configtext(
        'theme_hikmah/instagram',
        get_string('settings_instagram', 'theme_hikmah'),
        get_string('settings_social_desc', 'theme_hikmah'),
        footer::INSTAGRAM,
        PARAM_URL
    ));
    $page->add(new admin_setting_configtext(
        'theme_hikmah/facebook',
        get_string('settings_facebook', 'theme_hikmah'),
        get_string('settings_social_desc', 'theme_hikmah'),
        footer::FACEBOOK,
        PARAM_URL
    ));
    $settings->add($page);
}
