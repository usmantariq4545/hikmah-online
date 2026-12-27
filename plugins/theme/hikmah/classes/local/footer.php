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

use moodle_url;

/**
 * Template context for the site footer (theme_hikmah/footer_site), shown on every page.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class footer {
    /** @var string WhatsApp chat link for Hikmah Online (+92 331 2755374). */
    public const WHATSAPP = 'https://wa.me/923312755374';

    /** @var string Instagram page. */
    public const INSTAGRAM = 'https://www.instagram.com/online.hikmah/';

    /** @var string Facebook page. */
    public const FACEBOOK = 'https://www.facebook.com/online.hikmah/';

    /** @var string A footer link: a site path ("/..." but not "//"), an anchor, or an http(s) address. */
    private const URL_PATTERN = '~^(/(?!/)[^\s"\'<>]*|#[^\s"\'<>]*|https?://[^\s"\'<>/]+[^\s"\'<>]*)$~i';

    /** @var string Default of the "WhatsApp number" setting (the number behind WHATSAPP). */
    public const DEFAULT_WHATSAPP_NUMBER = '+92 331 2755374';

    /**
     * @var string Default of the "Footer links" setting: a line without "|" starts a column with that heading,
     * then one "Label|URL" per line. Site links are kept with ".php" so clean-link rewriting still applies.
     */
    public const DEFAULT_LINKS = "Explore\n" .
        "All Courses|/theme/hikmah/catalog.php\n" .
        "Browse by Topic|/?redirect=0#hk2-topics\n" .
        "Upcoming Courses|/theme/hikmah/catalog.php?mode=live\n" .
        "Free Courses|/theme/hikmah/catalog.php?price=free\n" .
        "About Us\n" .
        "About Hikmah Online|/theme/hikmah/about.php\n" .
        "Hikmah Institute|https://hikmahinstitute.org.pk/\n" .
        "Our Faculty|/?redirect=0#hk2-teachers\n" .
        "Student Support\n" .
        "Frequently Asked Questions|/theme/hikmah/faq.php\n" .
        "Contact Us|/theme/hikmah/contact.php\n" .
        "Verify Certificate|/theme/hikmah/verify.php\n" .
        "Log In|/login/index.php\n" .
        "Policies\n" .
        "Privacy Policy|/theme/hikmah/privacy.php\n" .
        "Terms of Use|/theme/hikmah/terms.php\n" .
        "Refund Policy|/theme/hikmah/refund.php";

    /**
     * Export the footer context.
     *
     * @return array
     */
    public static function export(): array {
        global $OUTPUT, $PAGE, $SITE;
        $groups = self::links();
        if ($groups) {
            $groups[count($groups) - 1]['last'] = true;
        }
        return [
            'logo' => $OUTPUT->image_url('logo-light', 'theme_hikmah')->out(false),
            'sitename' => format_string($SITE->fullname, true, ['context' => \context_system::instance()]),
            'year' => userdate(time(), '%Y'),
            'newsurl' => (new moodle_url('/local/hikmahaccess/news_subscribe.php'))->out(false),
            'sesskey' => sesskey(),
            'returnurl' => $PAGE->has_set_url() ? $PAGE->url->out_as_local_url(false) : '/',
            'groups' => $groups,
            'cookiesettings' => (string) get_config('theme_hikmah', 'posthogkey') !== '',
            'whatsappurl' => self::whatsapp_url(),
            'instagramurl' => self::instagram_url(),
            'facebookurl' => self::facebook_url(),
        ];
    }

    /**
     * A theme setting, or its default while it has never been saved.
     *
     * @param string $name
     * @param string $default
     * @return string
     */
    private static function setting(string $name, string $default): string {
        $value = get_config('theme_hikmah', $name);
        return $value === false ? $default : trim((string) $value);
    }

    /**
     * The WhatsApp number as staff typed it ("+92 331 2755374"), '' when hidden.
     *
     * @return string
     */
    public static function whatsapp_number(): string {
        return self::setting('whatsapp', self::DEFAULT_WHATSAPP_NUMBER);
    }

    /**
     * WhatsApp chat link built from the number's digits, '' when hidden.
     *
     * @return string
     */
    public static function whatsapp_url(): string {
        $digits = preg_replace('/\D/', '', self::whatsapp_number());
        return $digits === '' ? '' : 'https://wa.me/' . $digits;
    }

    /**
     * Instagram page, '' when hidden.
     *
     * @return string
     */
    public static function instagram_url(): string {
        return self::setting('instagram', self::INSTAGRAM);
    }

    /**
     * Facebook page, '' when hidden.
     *
     * @return string
     */
    public static function facebook_url(): string {
        return self::setting('facebook', self::FACEBOOK);
    }

    /**
     * Footer link columns from the "Footer links" setting, with site links resolved to full URLs.
     *
     * @return array list of {heading, label, links: list of {label, url}}
     */
    public static function links(): array {
        $groups = [];
        foreach (self::parse_links(self::setting('footerlinks', self::DEFAULT_LINKS))['groups'] as $group) {
            if (!$group['links']) {
                continue;
            }
            $links = [];
            foreach ($group['links'] as [$label, $url]) {
                if (str_starts_with($url, '/login/') && isloggedin() && !isguestuser()) {
                    continue;
                }
                $links[] = [
                    'label' => self::text($label),
                    'url' => str_starts_with($url, '/') ? (new moodle_url($url))->out(false) : $url,
                ];
            }
            if (!$links) {
                continue;
            }
            $heading = self::text($group['heading']);
            $groups[] = [
                'heading' => $heading,
                'label' => $heading !== '' ? $heading : get_string('footer_links', 'theme_hikmah'),
                'links' => $links,
            ];
        }
        return $groups;
    }

    /**
     * Parse the "Footer links" setting. A line without "|" starts a new column with that heading; every other
     * line is "Label|URL", where the URL is a site path ("/..."), an anchor ("#...") or an http(s) address.
     *
     * @param string $text
     * @return array ['groups' => list of {heading, links: list of [label, url]}, 'errors' => list of bad line numbers]
     */
    public static function parse_links(string $text): array {
        $groups = [];
        $errors = [];
        foreach (preg_split('/\R/', $text) as $i => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (!str_contains($line, '|')) {
                $groups[] = ['heading' => $line, 'links' => []];
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) !== 2 || $parts[0] === '' || !preg_match(self::URL_PATTERN, $parts[1])) {
                $errors[] = $i + 1;
                continue;
            }
            if (!$groups) {
                $groups[] = ['heading' => '', 'links' => []];
            }
            $groups[count($groups) - 1]['links'][] = $parts;
        }
        return ['groups' => $groups, 'errors' => $errors];
    }

    /**
     * Staff-entered text as plain text (multi-language tags work); templates escape it.
     *
     * @param string $text
     * @return string
     */
    private static function text(string $text): string {
        return format_string($text, true, ['context' => \context_system::instance(), 'escape' => false]);
    }
}
