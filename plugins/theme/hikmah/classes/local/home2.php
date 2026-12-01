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
 * Template context for the home page (v2, from the "Hikmah Online homepage v2" design canvas), used by
 * the front page layout and the admin preview at /theme/hikmah/home2.php.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class home2 {
    /** @var string[] Topic keys: strings home2_topic_<key>[_text|_tag1|_tag2|_alt] and pix/home2/topics/<key>.jpg. */
    private const TOPICS = ['seerah', 'faith', 'sharia', 'self', 'politics', 'psychology', 'history', 'science', 'family'];

    /** @var string A URL in the "Topic links" setting: a site path starting with / or an http(s) address. */
    private const LINK_PATTERN = '~^(/(?!/)[^\s"\'<>]*|https?://[^\s"\'<>/]+[^\s"\'<>]*)$~i';

    /** @var string idnumber of the cohort "Featured teachers": its members are the home page teachers. */
    public const COHORT = 'hikmah-featured-teachers';

    /**
     * @var array Fallback teachers, shown only while the "Featured teachers" cohort has no members, in reading order
     * (phones show them in this order): key => [photo file or '' for the outline, credential lines, big card, lift px,
     * place on wider screens]. Wider screens put the two co-founders in the middle of the arc: Faheem, Faaiz, Khizer,
     * Shahzaib, Jawwad, Maaz.
     */
    public const TEACHERS = [
        'khizer' => ['khizer-khalid.webp', 2, true, 0, 3],
        'faaiz' => ['faaiz-hassan.jpg', 1, false, 12, 2],
        'shahzaib' => ['shahzaib-aijaz.webp', 2, true, 0, 4],
        'jawwad' => ['jawwad-mehmood.webp', 2, false, 12, 5],
        'faheem' => ['faheem-vohra.webp', 1, false, 36, 1],
        'maaz' => ['', 1, false, 36, 6],
    ];

    /** @var int[] Lift in px of each ring of the arc, from the middle outwards; outer rings keep the last value. */
    private const LIFTS = [0, 12, 36];

    /** @var array Line icons as SVG path data on a 24px grid. */
    private const ICONS = [
        'book' => ['M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2z', 'M22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z'],
        'bulb' => [
            'M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5',
            'M9 18h6',
            'M10 22h4',
        ],
        'globe' => ['M12 2a10 10 0 1 0 0 20 10 10 0 1 0 0-20z', 'M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20', 'M2 12h20'],
        'award' => [
            'M12 2a6 6 0 1 0 0 12 6 6 0 1 0 0-12z',
            'm15.48 12.89 1.51 8.53a.5.5 0 0 1-.81.47l-3.58-2.69a1 1 0 0 0-1.2 0l-3.58 2.69a.5.5 0 0 1-.81-.47l1.51-8.53',
        ],
        'video' => ['M6 6h6a3 3 0 0 1 3 3v6a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V9a3 3 0 0 1 3-3z', 'm15 10 6-3v10l-6-3'],
        'clock' => ['M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18z', 'M12 7v5l3 2'],
        'layers' => ['m12 3 9 5-9 5-9-5 9-5z', 'm3 13 9 5 9-5'],
        'heart' => ['M12 21s-7-4.4-7-10.2A4.8 4.8 0 0 1 12 7a4.8 4.8 0 0 1 7 3.8C19 16.6 12 21 12 21z'],
    ];

    /**
     * Export the page context. Courses come from the live catalog; everything else is copy.
     *
     * @return array
     */
    public static function export(): array {
        $data = home::export();
        $catalog = $data['catalogurl'];
        $pix = (new moodle_url('/theme/hikmah/pix/home2/'))->out(false);

        $data['pix'] = $pix;
        $data['primaryurl'] = $data['cansignup'] ? $data['signupurl'] : $catalog;
        $data['featured'] = featured::export();
        // Until the guide video is ready, its card leads back to the home page.
        $data['homeurl'] = (new moodle_url('/', ['redirect' => 0]))->out(false);
        $data['whatsappurl'] = footer::whatsapp_url();

        $data['promises'] = self::with_icons(self::numbered('promise', 4), ['book', 'bulb', 'globe', 'award']);
        $data['steps'] = self::numbered('step', 4);
        $data['ways'] = self::with_icons(self::numbered('way', 3), ['video', 'clock', 'layers']);
        $data['points'] = self::numbered('point', 3);
        $data['faqs'] = self::faqs();

        $links = self::topic_links();
        $data['topics'] = [];
        foreach (self::TOPICS as $key) {
            $name = get_string("home2_topic_{$key}", 'theme_hikmah');
            $data['topics'][] = [
                'name' => $name,
                'text' => get_string("home2_topic_{$key}_text", 'theme_hikmah'),
                'tag1' => get_string("home2_topic_{$key}_tag1", 'theme_hikmah'),
                'tag2' => get_string("home2_topic_{$key}_tag2", 'theme_hikmah'),
                'alt' => get_string("home2_topic_{$key}_alt", 'theme_hikmah'),
                'image' => $pix . "topics/{$key}.jpg",
                'url' => $links[\core_text::strtolower(trim($name))] ?? $catalog,
            ];
        }

        $data['teachers'] = self::teachers();
        return $data;
    }

    /**
     * Questions on the home page: the first "Show on home page" items of the FAQ setting, or the home2_faq strings
     * while the FAQ setting has never been saved.
     *
     * @return array list of {title, text, lines, open}; the first one is open
     */
    private static function faqs(): array {
        if (faq::is_set()) {
            $items = [];
            foreach (array_slice(faq::items(), 0, faq::home_count()) as $item) {
                $items[] = ['title' => $item['question'], 'text' => $item['answer'], 'lines' => $item['lines']];
            }
        } else {
            $items = [];
            foreach (self::numbered('faq', 5) as $item) {
                $items[] = ['title' => $item['title'], 'text' => $item['text'], 'lines' => faq::lines($item['text'])];
            }
        }
        if ($items) {
            $items[0]['open'] = true;
        }
        return $items;
    }

    /**
     * Topic links from the "Topic links" setting: topic name (lower case) => URL of the catalog filtered by a
     * category, or the given URL.
     *
     * @return array
     */
    public static function topic_links(): array {
        $text = get_config('theme_hikmah', 'topiclinks');
        return $text === false ? [] : self::parse_topic_links((string) $text)['links'];
    }

    /**
     * Parse the "Topic links" setting. Each line is "Topic name|category id" (the catalog filtered by that category)
     * or "Topic name|URL" (a site path starting with / or an http(s) address). The topic name must be one of the home
     * page topics, compared ignoring case.
     *
     * @param string $text
     * @param string[]|null $names topic names to accept; null for the names in the current language
     * @return array ['links' => topic name (lower case) => URL, 'errors' => list of bad line numbers]
     */
    public static function parse_topic_links(string $text, ?array $names = null): array {
        $names ??= array_map(fn($key) => get_string("home2_topic_{$key}", 'theme_hikmah'), self::TOPICS);
        $known = [];
        foreach ($names as $name) {
            $known[\core_text::strtolower(trim($name))] = true;
        }
        $catalog = new moodle_url('/theme/hikmah/catalog.php');
        $links = [];
        $errors = [];
        foreach (preg_split('/\R/u', $text) as $i => $raw) {
            $line = trim($raw);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $key = \core_text::strtolower($parts[0]);
            if (count($parts) !== 2 || $parts[0] === '' || empty($known[$key])) {
                $errors[] = $i + 1;
                continue;
            }
            if (ctype_digit($parts[1]) && (int) $parts[1] > 0) {
                $url = (new moodle_url($catalog, ['category' => (int) $parts[1]]))->out(false);
            } else if (preg_match(self::LINK_PATTERN, $parts[1])) {
                $url = str_starts_with($parts[1], '/') ? (new moodle_url($parts[1]))->out(false) : $parts[1];
            } else {
                $errors[] = $i + 1;
                continue;
            }
            $links[$key] = $url;
        }
        return ['links' => $links, 'errors' => $errors];
    }

    /**
     * Teachers in reading order for the home and about pages: the members of the "Featured teachers" cohort, or the
     * fallback list (TEACHERS) while the cohort has no members.
     *
     * @return array list of {name, photo, initials, big, lift, order, creds}
     */
    public static function teachers(): array {
        return self::cohort_teachers() ?: self::fallback_teachers();
    }

    /**
     * Members of the "Featured teachers" cohort (not deleted or suspended), ordered by their "Home page order"
     * profile field (empty last) and then by name. Photo = profile picture, else initials; credentials = the
     * "Credentials" profile field. Card size and lift follow the place in the arc.
     *
     * @return array list of {name, photo, initials, big, lift, order, creds}; empty when the cohort has no members
     */
    private static function cohort_teachers(): array {
        global $DB, $PAGE;

        $cohortid = $DB->get_field('cohort', 'id', ['idnumber' => self::COHORT]);
        if (!$cohortid) {
            return [];
        }
        $users = $DB->get_records_sql('SELECT u.*
                                         FROM {user} u
                                         JOIN {cohort_members} cm ON cm.userid = u.id
                                        WHERE cm.cohortid = ? AND u.deleted = 0 AND u.suspended = 0', [$cohortid]);
        if (!$users) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($users));
        $sql = "SELECT d.id, d.userid, f.shortname, d.data
                  FROM {user_info_data} d
                  JOIN {user_info_field} f ON f.id = d.fieldid
                 WHERE f.shortname IN ('hkteacherorder', 'hkcredentials') AND d.userid $insql";
        $rows = $DB->get_recordset_sql($sql, $params);
        $profile = [];
        foreach ($rows as $row) {
            $profile[$row->userid][$row->shortname] = trim((string) $row->data);
        }
        $rows->close();

        $list = [];
        foreach ($users as $user) {
            $order = $profile[$user->id]['hkteacherorder'] ?? '';
            $list[] = [
                'user' => $user,
                'sort' => is_numeric($order) ? (float) $order : PHP_FLOAT_MAX,
                'name' => fullname($user),
                'creds' => self::credential_lines($profile[$user->id]['hkcredentials'] ?? ''),
            ];
        }
        $key = fn($item) => [$item['sort'], \core_text::strtolower($item['name'])];
        usort($list, fn($a, $b) => $key($a) <=> $key($b));

        $teachers = [];
        $count = count($list);
        foreach ($list as $i => $item) {
            $user = $item['user'];
            $photo = '';
            if ($user->picture) {
                $picture = new \user_picture($user);
                $picture->size = 512;
                $photo = $picture->get_url($PAGE)->out(false);
            }
            $teachers[] = [
                'name' => $item['name'],
                'photo' => $photo,
                'initials' => \core_text::strtoupper(
                    \core_text::substr($user->firstname, 0, 1) . \core_text::substr($user->lastname, 0, 1)
                ),
                'creds' => array_map(fn($text) => ['text' => $text], $item['creds']),
            ] + self::arc($i, $count);
        }
        return $teachers;
    }

    /**
     * Where the teacher at a reading position sits in the arc: the first ones in the middle, then outwards, left
     * and right in turn. The middle card (two for an even count) is big; each ring outwards sits lower.
     *
     * @param int $index reading position, from 0
     * @param int $count number of teachers
     * @return array {big, lift, order}; order = place on wider screens, from 1
     */
    public static function arc(int $index, int $count): array {
        $centre = intdiv($count - 1, 2);
        $step = intdiv($index + 1, 2);
        $slot = $index % 2 ? $centre + $step : $centre - $step;
        $ring = (int) floor(abs($slot - ($count - 1) / 2));
        return [
            'big' => $ring === 0,
            'lift' => self::LIFTS[min($ring, count(self::LIFTS) - 1)],
            'order' => $slot + 1,
        ];
    }

    /**
     * Up to two credential lines from the "Credentials" profile field: one per line when it has line breaks,
     * otherwise split at the first " · " only (so "A · B · C" reads "A", then "B · C").
     *
     * @param string $text
     * @return string[]
     */
    public static function credential_lines(string $text): array {
        $text = trim(strip_tags($text));
        if ($text === '') {
            return [];
        }
        $lines = preg_match('/\R/u', $text) ? preg_split('/\R/u', $text) : explode(' · ', $text, 2);
        $lines = array_values(array_filter(array_map('trim', $lines), fn($line) => $line !== ''));
        return array_slice($lines, 0, 2);
    }

    /**
     * The fallback teachers (TEACHERS) with their photo (or none, for the outline) and credential lines from the
     * language strings.
     *
     * @return array list of {name, photo, initials, big, lift, order, creds}
     */
    public static function fallback_teachers(): array {
        $teachers = [];
        foreach (self::TEACHERS as $key => [, , $big, $lift, $order]) {
            $teachers[] = [
                'name' => get_string("home2_teacher_{$key}", 'theme_hikmah'),
                'photo' => self::photo_url($key),
                'initials' => '',
                'big' => $big,
                'lift' => $lift,
                'order' => $order,
                'creds' => array_map(fn($text) => ['text' => $text], self::fallback_credentials($key)),
            ];
        }
        return $teachers;
    }

    /**
     * Credential lines of a fallback teacher from the language strings. A credential still in square brackets is a
     * placeholder waiting for real text, so it is left out.
     *
     * @param string $key key in TEACHERS
     * @return string[]
     */
    public static function fallback_credentials(string $key): array {
        $lines = [];
        for ($i = 1; $i <= (self::TEACHERS[$key][1] ?? 0); $i++) {
            $text = get_string("home2_teacher_{$key}_cred{$i}", 'theme_hikmah');
            if (!str_starts_with($text, '[')) {
                $lines[] = $text;
            }
        }
        return $lines;
    }

    /**
     * Where a teacher's photo lives on the server. Photos are kept in moodledata, not in the public code
     * repository; a teacher without one (or whose file is missing) gets the outline instead.
     *
     * @param string $key teacher key
     * @return string full path, or '' when there is no photo
     */
    public static function photo_path(string $key): string {
        global $CFG;
        $file = self::TEACHERS[$key][0] ?? '';
        $path = $CFG->dataroot . '/hikmah-media/teachers/' . $file;
        return ($file !== '' && is_readable($path)) ? $path : '';
    }

    /**
     * URL of a teacher's photo, served by home2_photo.php, or '' for the outline.
     *
     * @param string $key teacher key
     * @return string
     */
    private static function photo_url(string $key): string {
        return self::photo_path($key) ? (new moodle_url('/theme/hikmah/home2_photo.php', ['name' => $key]))->out(false) : '';
    }

    /**
     * Adds a line icon (SVG path data, 24px grid) to each item, in order.
     *
     * @param array $items
     * @param string[] $names keys of ICONS
     * @return array
     */
    public static function with_icons(array $items, array $names): array {
        foreach ($items as $i => &$item) {
            $item['icon'] = self::ICONS[$names[$i]];
        }
        return $items;
    }

    /**
     * Title/text pairs from numbered language strings (home2_<prefix>_<n> and home2_<prefix>_<n>_text).
     *
     * @param string $prefix
     * @param int $count
     * @return array list of {title, text}
     */
    public static function numbered(string $prefix, int $count): array {
        $items = [];
        for ($i = 1; $i <= $count; $i++) {
            $items[] = [
                'title' => get_string("home2_{$prefix}_{$i}", 'theme_hikmah'),
                'text' => get_string("home2_{$prefix}_{$i}_text", 'theme_hikmah'),
            ];
        }
        return $items;
    }
}
