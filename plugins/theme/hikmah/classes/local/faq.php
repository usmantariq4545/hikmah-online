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

/**
 * Frequently asked questions. Staff edit them in Site administration > Appearance > Themes > Hikmah > FAQ, one block
 * per question: a line "Q: question", then one or more answer lines, blocks separated by a blank line. Until the
 * setting has been saved, the questions come from the language strings faq_q1..8 and faq_a1..8.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class faq {
    /** @var int Number of question/answer pairs defined in the language file. */
    private const COUNT = 8;

    /** @var int Default of the "Show on home page" setting. */
    public const HOME_COUNT = 5;

    /**
     * Whether the "Questions" setting has been saved or written by the configuration scripts.
     *
     * @return bool
     */
    public static function is_set(): bool {
        return get_config('theme_hikmah', 'faqquestions') !== false;
    }

    /**
     * All FAQ items: the questions of the setting, or the language strings when the setting is empty or has no
     * valid block.
     *
     * @return array list of {question, answer, lines}; lines is the answer split for output (see lines())
     */
    public static function items(): array {
        $text = get_config('theme_hikmah', 'faqquestions');
        $items = $text === false ? [] : self::parse((string) $text)['items'];
        if (!$items) {
            return self::lang_items();
        }
        return array_map(fn($item) => $item + ['lines' => self::lines($item['answer'])], $items);
    }

    /**
     * How many FAQ items the home page shows, from the "Show on home page" setting (0 to 8).
     *
     * @return int
     */
    public static function home_count(): int {
        $value = get_config('theme_hikmah', 'faqhomecount');
        $count = $value === false ? self::HOME_COUNT : (int) $value;
        return max(0, min(self::COUNT, $count));
    }

    /**
     * Default text of the "Questions" setting, built from the language strings.
     *
     * @return string
     */
    public static function default_text(): string {
        $blocks = [];
        foreach (self::lang_items() as $item) {
            $blocks[] = "Q: {$item['question']}\n{$item['answer']}";
        }
        return implode("\n\n", $blocks);
    }

    /**
     * Split an answer into the lines a template prints. Each line is escaped by the template; br is true when a line
     * break follows it.
     *
     * @param string $answer answer text, lines separated by new lines
     * @return array list of {line, br}
     */
    public static function lines(string $answer): array {
        $lines = explode("\n", $answer);
        $last = count($lines) - 1;
        $out = [];
        foreach ($lines as $i => $line) {
            $out[] = ['line' => $line, 'br' => $i < $last];
        }
        return $out;
    }

    /**
     * Parse the "Questions" setting. A block starts with a line "Q: question"; the lines after it, up to a blank line,
     * are its answer. Every block needs a question and at least one answer line.
     *
     * @param string $text
     * @return array ['items' => list of {question, answer}, 'errors' => list of bad line numbers]
     */
    public static function parse(string $text): array {
        $items = [];
        $errors = [];
        $block = null;
        $flush = function () use (&$items, &$errors, &$block): void {
            if ($block === null) {
                return;
            }
            if ($block['answer'] === []) {
                $errors[] = $block['line'];
            } else {
                $items[] = ['question' => $block['question'], 'answer' => implode("\n", $block['answer'])];
            }
            $block = null;
        };

        foreach (preg_split('/\R/u', $text) as $i => $raw) {
            $line = trim($raw);
            $number = $i + 1;
            if ($line === '') {
                $flush();
                continue;
            }
            if (preg_match('/^Q:\s*(.*)$/u', $line, $match)) {
                $flush();
                $question = trim($match[1]);
                if ($question === '') {
                    $errors[] = $number;
                    continue;
                }
                $block = ['question' => $question, 'answer' => [], 'line' => $number];
                continue;
            }
            if ($block === null) {
                // An answer line with no question above it, or below a question left empty.
                $errors[] = $number;
                continue;
            }
            $block['answer'][] = $line;
        }
        $flush();
        sort($errors);
        return ['items' => $items, 'errors' => $errors];
    }

    /**
     * The FAQ items from the language strings.
     *
     * @return array list of {question, answer, lines}
     */
    private static function lang_items(): array {
        $items = [];
        for ($i = 1; $i <= self::COUNT; $i++) {
            $answer = get_string("faq_a$i", 'theme_hikmah');
            $items[] = [
                'question' => get_string("faq_q$i", 'theme_hikmah'),
                'answer' => $answer,
                'lines' => self::lines($answer),
            ];
        }
        return $items;
    }
}
