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
 * Shows plain multi-line text that people typed (abstracts, long-text answers) as HTML.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text {
    /**
     * Plain text as real paragraphs: each run of text between blank lines is a <p> and a single
     * newline inside one is a <br />, so paragraph styles (such as an accessibility line-width
     * limit on p) apply to it (owner, 2026-12-13). The text is escaped exactly once; it never
     * passes through as HTML. Blank text gives ''.
     *
     * @param string $text The typed text, any line endings
     * @return string Safe HTML
     */
    public static function paragraphs(string $text): string {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $paragraphs = [];
        foreach (preg_split('/\n[ \t]*(?:\n[ \t]*)+/', $text) as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph !== '') {
                $paragraphs[] = '<p>' . nl2br(s($paragraph)) . '</p>';
            }
        }
        return implode("\n", $paragraphs);
    }
}
