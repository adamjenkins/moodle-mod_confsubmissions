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
 * How the activity description is shown on this activity's pages.
 *
 * Core's activity header prints the full description on every page of the activity
 * (\core\output\activity_header::__construct()). A call for papers can carry a long
 * description, so the pages a submitter uses (view, edit, submission) show it folded
 * to its first lines with a "Show all" toggle (amd/src/intro_collapse.js), and the
 * organiser's management pages don't show it at all.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class intro {
    /**
     * The formatted description, wrapped so the collapse module can fold it.
     *
     * Without JavaScript the description is shown in full.
     *
     * @param \stdClass $instance The confsubmissions record
     * @param \stdClass|\cm_info $cm The course module
     * @return string HTML, or '' when the description is empty
     */
    public static function collapsible(\stdClass $instance, $cm): string {
        global $PAGE;

        if (trim((string) ($instance->intro ?? '')) === '') {
            return '';
        }
        $PAGE->requires->js_call_amd('mod_confsubmissions/intro_collapse', 'init');
        return \html_writer::div(
            format_module_intro('confsubmissions', $instance, $cm->id),
            'mod_confsubmissions-intro',
            ['id' => \html_writer::random_id('mod_confsubmissions-intro'), 'data-region' => 'mod_confsubmissions-intro']
        );
    }

    /**
     * Shows the description in the activity header in its collapsible form.
     *
     * @param \moodle_page $page The page, before its header is printed
     * @param \stdClass $instance The confsubmissions record
     * @param \stdClass|\cm_info $cm The course module
     */
    public static function collapse_in_header(\moodle_page $page, \stdClass $instance, $cm): void {
        $page->activityheader->set_description(self::collapsible($instance, $cm));
    }

    /**
     * Leaves the description out of the activity header (management pages).
     *
     * @param \moodle_page $page The page, before its header is printed
     */
    public static function hide_in_header(\moodle_page $page): void {
        $page->activityheader->set_description('');
    }
}
