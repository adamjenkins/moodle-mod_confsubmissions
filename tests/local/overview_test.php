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

declare(strict_types=1);

namespace mod_confsubmissions\local;

use advanced_testcase;
use mod_confsubmissions\api;
use mod_confsubmissions\output\submission_detail;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the "All submissions" overview counts, the folded description wrapper and
 * the presentation type row on the submission detail page.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(overview::class)]
#[CoversClass(intro::class)]
#[CoversClass(submission_detail::class)]
final class overview_test extends advanced_testcase {
    /**
     * Adds one submission row.
     *
     * @param int $instanceid
     * @param string $status
     * @param int|null $trackid
     * @param int|null $typeid
     * @return int
     */
    private function add(int $instanceid, string $status, ?int $trackid, ?int $typeid): int {
        global $DB;
        return (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $instanceid,
            'userid' => 2,
            'title' => 'Talk',
            'abstract' => 'Abstract',
            'trackid' => $trackid,
            'submissiontypeid' => $typeid,
            'status' => $status,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Rows' cell values as plain arrays, in display order.
     *
     * @param sortable_table $table
     * @return array
     */
    private function rows(sortable_table $table): array {
        return array_map(static fn(array $row) => array_values($row['cells']), $table->sorted_rows());
    }

    /**
     * counts() groups by track and status for one instance only; table() lists every
     * configured track (even at zero), folds no-track and deleted-track submissions into
     * the "none" row and totals each column.
     */
    public function test_counts_and_table(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $other = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $a = api::add_track((int) $instance->id, 'Track A');
        $b = api::add_track((int) $instance->id, 'Track B');
        $empty = api::add_track((int) $instance->id, 'Track C');
        $workshop = api::add_submission_type((int) $instance->id, 'Workshop', 90);

        $this->add((int) $instance->id, 'submitted', $a, $workshop);
        $this->add((int) $instance->id, 'submitted', $a, null);
        $this->add((int) $instance->id, 'accepted', $b, $workshop);
        $this->add((int) $instance->id, 'withdrawn', null, null);
        $this->add((int) $instance->id, 'rejected', 99999, null);
        $this->add((int) $other->id, 'submitted', $a, null);

        $counts = overview::counts((int) $instance->id, 'trackid');
        $this->assertEquals([
            $a => ['submitted' => 2],
            $b => ['accepted' => 1],
            0 => ['withdrawn' => 1],
            99999 => ['rejected' => 1],
        ], $counts);
        $this->assertSame(5, array_sum(array_map('array_sum', $counts)));

        $url = new \moodle_url('/mod/confsubmissions/view.php', ['id' => $instance->cmid]);
        $names = [$a => 'Track A', $b => 'Track B', $empty => 'Track C'];
        $table = overview::table($counts, $names, 'Track', 'No track', 'By track', 'bytrack', $url);
        $this->assertEquals([
            ['Track A', 2, 0, 0, 0, 2],
            ['Track B', 0, 1, 0, 0, 1],
            ['Track C', 0, 0, 0, 0, 0],
            ['No track', 0, 0, 1, 1, 2],
            [get_string('total'), 2, 1, 1, 1, 5],
        ], $this->rows($table));

        // Sorted by total, largest first: the total row stays last; equal totals keep their order.
        $_GET['tsort_bytrack'] = 'total';
        $_GET['tdir_bytrack'] = SORT_DESC;
        $sorted = $this->rows(overview::table($counts, $names, 'Track', 'No track', 'By track', 'bytrack', $url));
        unset($_GET['tsort_bytrack'], $_GET['tdir_bytrack']);
        $this->assertSame(['Track A', 'No track', 'Track B', 'Track C', get_string('total')], array_column($sorted, 0));

        $bytype = overview::counts((int) $instance->id, 'submissiontypeid');
        $this->assertEquals([$workshop => 2, 0 => 3], array_map('array_sum', $bytype));

        $this->expectException(\coding_exception::class);
        overview::counts((int) $instance->id, 'status');
    }

    /**
     * collapsible() wraps a description for the fold module and returns '' for an empty one.
     */
    public function test_intro_collapsible(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id,
            'intro' => '<p>Call for papers</p>',
        ]);
        $cm = get_coursemodule_from_instance('confsubmissions', $instance->id);
        $html = intro::collapsible($instance, $cm);
        $this->assertStringContainsString('data-region="mod_confsubmissions-intro"', $html);
        $this->assertStringContainsString('Call for papers', $html);

        $instance->intro = '  ';
        $this->assertSame('', intro::collapsible($instance, $cm));
    }

    /**
     * The detail page shows the presentation type when given one and leaves the row out
     * when given null.
     */
    public function test_detail_presentation_type(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/');
        $submission = (object) [
            'title' => 'Talk', 'abstract' => 'A', 'status' => 'submitted',
            'timecreated' => time(), 'timemodified' => time(),
        ];
        $output = $PAGE->get_renderer('core');

        $data = (new submission_detail($submission, [], [], [], null, false, null, 'Workshop'))->export_for_template($output);
        $this->assertTrue($data['hastypename']);
        $html = $output->render_from_template('mod_confsubmissions/submission_detail', $data);
        $this->assertStringContainsString(get_string('submissiontype', 'mod_confsubmissions'), $html);
        $this->assertStringContainsString('Workshop', $html);

        $data = (new submission_detail($submission, [], [], [], null, false, null))->export_for_template($output);
        $html = $output->render_from_template('mod_confsubmissions/submission_detail', $data);
        $this->assertStringNotContainsString(get_string('submissiontype', 'mod_confsubmissions'), $html);
    }
}
