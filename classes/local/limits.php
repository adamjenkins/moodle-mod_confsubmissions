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

namespace mod_confsubmissions\local;

/**
 * Character/word counting and limit-checking helper.
 *
 * This is the single source of truth for how "length" is measured for the
 * title/abstract limits; amd/src/limitcounter.js mirrors it for the live counter so
 * that what the presenter sees while typing matches what
 * \mod_confsubmissions\form\submission_form::validation() enforces. If either side
 * changes, the other must be updated to match (same ZENKAKU ranges).
 *
 * The two limits measure different scripts, so a bilingual call can set both:
 * - the character limit counts full-width (Zenkaku) characters only: kanji, kana,
 *   full-width punctuation, letters and digits, and the ideographic space (Unicode
 *   East Asian Width W/F). Half-width English text does not count towards it;
 * - the word limit counts words of half-width text (English, romaji): full-width
 *   characters are treated as separators, and a token counts only if it has a letter
 *   or digit, so Japanese text and stray punctuation never count as words.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class limits {
    /** @var string Count length in characters. */
    const TYPE_CHARS = 'chars';

    /** @var string Count length in words. */
    const TYPE_WORDS = 'words';

    /**
     * @var string PCRE class body of the full-width (Zenkaku) characters: Hangul Jamo,
     * CJK radicals/symbols/punctuation (incl. U+3000), kana, CJK ideographs (and
     * extensions), Yi, Hangul syllables, CJK compatibility forms, full-width ASCII
     * variants and signs. Half-width katakana (U+FF61-FF9F) is deliberately excluded.
     */
    const ZENKAKU = '\\x{1100}-\\x{115F}\\x{2E80}-\\x{303E}\\x{3041}-\\x{33FF}\\x{3400}-\\x{4DBF}\\x{4E00}-\\x{9FFF}'
        . '\\x{A000}-\\x{A4CF}\\x{AC00}-\\x{D7A3}\\x{F900}-\\x{FAFF}\\x{FE30}-\\x{FE4F}\\x{FF01}-\\x{FF60}'
        . '\\x{FFE0}-\\x{FFE6}\\x{20000}-\\x{3FFFD}';

    /**
     * Counts the length of a value: full-width characters, or half-width words.
     *
     * @param string $value The text to measure
     * @param string $type Either self::TYPE_CHARS or self::TYPE_WORDS
     * @return int The character or word count
     */
    public static function count(string $value, string $type): int {
        if ($type === self::TYPE_WORDS) {
            $halfwidth = preg_replace('/[' . self::ZENKAKU . ']/u', ' ', $value);
            $parts = preg_split('/\s+/u', trim((string) $halfwidth));
            return count(array_filter($parts, fn($part) => preg_match('/[\p{L}\p{N}]/u', $part) === 1));
        }

        return (int) preg_match_all('/[' . self::ZENKAKU . ']/u', $value);
    }

    /**
     * Checks whether a value exceeds a configured limit.
     *
     * A limit of 0 means unlimited, so this always returns false in that case.
     *
     * @param string $value The text to check
     * @param int $limit The configured limit; 0 means unlimited
     * @param string $type Either self::TYPE_CHARS or self::TYPE_WORDS
     * @return bool True if the value exceeds the limit
     */
    public static function exceeds(string $value, int $limit, string $type): bool {
        if ($limit <= 0) {
            return false;
        }

        return self::count($value, $type) > $limit;
    }
}
