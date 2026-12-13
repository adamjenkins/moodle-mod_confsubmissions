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

use advanced_testcase;
use mod_confsubmissions\output\submission_detail;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Typed multi-line text shown as real paragraphs, so the accessibility line-width setting
 * applies to it (owner, 2026-12-13: abstracts "are appearing in a div, but they're not
 * appearing with the paragraphs in p tags").
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(text::class)]
#[CoversClass(submission_detail::class)]
final class text_test extends advanced_testcase {
    /**
     * Blank lines (with any line endings or stray spaces) separate paragraphs; a single
     * newline is a line break inside one.
     */
    public function test_paragraphs_split_on_blank_lines(): void {
        $this->assertSame(
            "<p>First one<br />\nstill first</p>\n<p>Second</p>\n<p>Third</p>",
            text::paragraphs("First one\r\nstill first\r\n\r\n\r\nSecond\n \nThird\r\r")
        );
    }

    /**
     * Typed text is escaped exactly once and never passed through as HTML.
     */
    public function test_paragraphs_escape_once(): void {
        $this->assertSame("<p>D&#039;Arcy &amp; &lt;b&gt;</p>", text::paragraphs("D'Arcy & <b>"));
    }

    /**
     * Empty or blank text prints nothing.
     */
    public function test_paragraphs_empty(): void {
        $this->assertSame('', text::paragraphs(''));
        $this->assertSame('', text::paragraphs(" \r\n\n "));
    }

    /**
     * The submission page shows the abstract and a long-text answer as paragraphs.
     */
    public function test_submission_page_shows_paragraphs(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/');

        $submission = (object) [
            'id' => 1,
            'title' => 'Talk',
            'abstract' => "Opening paragraph.\n\nSecond paragraph & more.",
            'status' => 'submitted',
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $field = (object) ['id' => 7, 'name' => 'Notes for the reviewers', 'type' => 'textarea'];
        $output = $PAGE->get_renderer('core');
        $data = (new submission_detail($submission, [], [7 => $field], [7 => "Line one\n\nLine two"], null, false, null))
            ->export_for_template($output);
        $html = $output->render_from_template('mod_confsubmissions/submission_detail', $data);

        $this->assertStringContainsString(
            '<dd class="col-sm-9"><p>Opening paragraph.</p>' . "\n" . '<p>Second paragraph &amp; more.</p></dd>',
            $html
        );
        $this->assertStringContainsString('<p>Line one</p>' . "\n" . '<p>Line two</p>', $html);
    }
}
