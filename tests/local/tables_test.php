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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Every list table sorts by its data columns, both ways, and never by an action column
 * (owner, 2026-12-05: "Sortable columns, man. It's the way").
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(tables::class)]
#[CoversClass(sortable_table::class)]
final class tables_test extends advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The activity instance. */
    private \stdClass $instance;

    /** @var \moodle_url The view page. */
    private \moodle_url $url;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/confsubmissions/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['summary' => '']);
        $this->instance = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $this->course->id]);
        $this->url = new \moodle_url('/mod/confsubmissions/view.php', ['id' => $this->instance->cmid]);
    }

    protected function tearDown(): void {
        foreach (array_keys($_GET) as $name) {
            if (str_starts_with($name, 'tsort_') || str_starts_with($name, 'tdir_')) {
                unset($_GET[$name]);
            }
        }
        parent::tearDown();
    }

    /**
     * Asks for a sort the way a header click does.
     *
     * @param string $key The table's key
     * @param string $column The column
     * @param int $direction SORT_ASC or SORT_DESC
     */
    private function sort_by(string $key, string $column, int $direction): void {
        global $SESSION;
        unset($SESSION->flextable);
        $_GET['tsort_' . $key] = $column;
        $_GET['tdir_' . $key] = $direction;
    }

    /**
     * One column's text, row by row, in display order.
     *
     * @param sortable_table $table
     * @param string $column
     * @return string[]
     */
    private function column(sortable_table $table, string $column): array {
        return array_map(
            static fn(array $row) => trim(strip_tags((string) ($row['cells'][$column] ?? ''))),
            $table->sorted_rows()
        );
    }

    /**
     * Adds one submission.
     *
     * @param string $title
     * @param int|null $trackid
     * @param int|null $typeid
     * @param string $status
     * @param int $time
     * @param int|null $userid
     * @return \stdClass
     */
    private function add(string $title, ?int $trackid, ?int $typeid, string $status, int $time, ?int $userid = null): \stdClass {
        global $DB, $USER;
        $id = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions'  => $this->instance->id,
            'userid'           => $userid ?? $USER->id,
            'title'            => $title,
            'abstract'         => '',
            'trackid'          => $trackid,
            'submissiontypeid' => $typeid,
            'status'           => $status,
            'timecreated'      => $time,
            'timemodified'     => $time,
        ]);
        return api::get_submission((int) $id);
    }

    /**
     * The helper: the first sort column decides, later ones break ties, equal rows keep
     * their order, numbers sort as numbers and text in natural, case-insensitive order.
     */
    public function test_sort_rows(): void {
        $rows = [
            ['cells' => ['name' => 'Room 10', 'n' => '9'], 'keys' => [], 'class' => ''],
            ['cells' => ['name' => 'room 2', 'n' => '10'], 'keys' => [], 'class' => ''],
            ['cells' => ['name' => '<b>Hall</b>', 'n' => '10'], 'keys' => [], 'class' => ''],
        ];
        $names = static fn(array $sorted) => array_map(static fn($row) => $row['cells']['name'], $sorted);

        $this->assertSame(['<b>Hall</b>', 'room 2', 'Room 10'], $names(sortable_table::sort_rows($rows, ['name' => SORT_ASC])));
        $this->assertSame(['Room 10', 'room 2', '<b>Hall</b>'], $names(sortable_table::sort_rows($rows, ['name' => SORT_DESC])));
        $this->assertSame(['room 2', '<b>Hall</b>', 'Room 10'], $names(sortable_table::sort_rows($rows, ['n' => SORT_DESC])));
        $this->assertSame(
            ['<b>Hall</b>', 'room 2', 'Room 10'],
            $names(sortable_table::sort_rows($rows, ['n' => SORT_DESC, 'name' => SORT_ASC]))
        );
        $this->assertSame($rows, sortable_table::sort_rows($rows, []));
    }

    /**
     * All submissions sorts by title, track, presentation type, status and date both ways;
     * the headers are sort links except on the action columns, and the sort links keep
     * the page's filters.
     */
    public function test_all_submissions(): void {
        $iid = (int) $this->instance->id;
        $tracks = [api::add_track($iid, 'Security') => 'Security', api::add_track($iid, 'Agile') => 'Agile'];
        [$security, $agile] = array_keys($tracks);
        $types = [
            api::add_submission_type($iid, 'Workshop', 90) => 'Workshop',
            api::add_submission_type($iid, 'Lecture', 30) => 'Lecture',
        ];
        [$workshop, $lecture] = array_keys($types);
        $all = [];
        foreach (
            [
                $this->add('Zebra talk', $security, $lecture, 'submitted', 300),
                $this->add('apple talk', $agile, $workshop, 'accepted', 100),
                $this->add('Mango talk', null, null, 'rejected', 200),
            ] as $submission
        ) {
            $all[$submission->id] = $submission;
        }
        $cm = get_coursemodule_from_instance('confsubmissions', $iid);
        $url = new \moodle_url($this->url, ['status' => 'submitted']);
        $build = fn() => tables::all_submissions($url, $cm, $all, $tracks, $types, true, true);

        $this->assertSame(['Zebra talk', 'apple talk', 'Mango talk'], $this->column($build(), 'title'));

        $this->sort_by('all', 'title', SORT_ASC);
        $this->assertSame(['apple talk', 'Mango talk', 'Zebra talk'], $this->column($build(), 'title'));
        $this->sort_by('all', 'title', SORT_DESC);
        $this->assertSame(['Zebra talk', 'Mango talk', 'apple talk'], $this->column($build(), 'title'));

        $this->sort_by('all', 'track', SORT_ASC);
        $this->assertSame(['Agile', 'No track', 'Security'], $this->column($build(), 'track'));
        $this->sort_by('all', 'track', SORT_DESC);
        $this->assertSame(['Security', 'No track', 'Agile'], $this->column($build(), 'track'));

        $this->sort_by('all', 'type', SORT_ASC);
        $this->assertSame(['Lecture', 'No presentation type', 'Workshop'], $this->column($build(), 'type'));

        $this->sort_by('all', 'status', SORT_ASC);
        $this->assertSame(['Accepted', 'Rejected', 'Submitted'], $this->column($build(), 'status'));

        $this->sort_by('all', 'timecreated', SORT_ASC);
        $this->assertSame(['apple talk', 'Mango talk', 'Zebra talk'], $this->column($build(), 'title'));
        $this->sort_by('all', 'timecreated', SORT_DESC);
        $this->assertSame(['Zebra talk', 'Mango talk', 'apple talk'], $this->column($build(), 'title'));

        // An action column is not sortable: asking for it leaves the page order.
        $this->sort_by('all', 'deleteactions', SORT_ASC);
        $this->assertSame(['Zebra talk', 'apple talk', 'Mango talk'], $this->column($build(), 'title'));

        ob_start();
        $build()->print();
        $html = ob_get_clean();
        $this->assertStringContainsString('data-sortby="title"', $html);
        $this->assertStringContainsString('data-sortby="track"', $html);
        $this->assertStringContainsString('data-sortby="type"', $html);
        $this->assertStringNotContainsString('data-sortby="editactions"', $html);
        $this->assertStringNotContainsString('data-sortby="deleteactions"', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*status=submitted[^"]*tsort_all=title/', $html);
    }

    /**
     * My submissions sorts by title, track, status and last modified.
     */
    public function test_my_submissions(): void {
        $iid = (int) $this->instance->id;
        $tracks = [api::add_track($iid, 'Beta') => 'Beta', api::add_track($iid, 'Alpha') => 'Alpha'];
        [$beta, $alpha] = array_keys($tracks);
        $mine = [
            $this->add('Second', $beta, null, 'submitted', 200),
            $this->add('First', $alpha, null, 'withdrawn', 100),
        ];
        $cm = get_coursemodule_from_instance('confsubmissions', $iid);
        $context = \context_module::instance($cm->id);
        $build = fn() => tables::my_submissions($this->url, $cm, $context, $mine, $tracks, true);

        $this->sort_by('mine', 'track', SORT_ASC);
        $this->assertSame(['Alpha', 'Beta'], $this->column($build(), 'track'));
        $this->sort_by('mine', 'timemodified', SORT_DESC);
        $this->assertSame(['Second', 'First'], $this->column($build(), 'title'));
        $this->sort_by('mine', 'status', SORT_DESC);
        $this->assertSame(['Withdrawn', 'Submitted'], $this->column($build(), 'status'));
    }

    /**
     * The tracks, submission types and fields lists sort by their data columns; the
     * types list sorts durations as numbers, not text.
     */
    public function test_configuration_lists(): void {
        global $DB;
        $iid = (int) $this->instance->id;
        api::add_track($iid, 'Zeta', '#ff0000');
        api::add_track($iid, 'Alpha', '#00ff00');
        $tracks = api::get_tracks((int) $this->instance->cmid);
        $this->sort_by('tracks', 'name', SORT_ASC);
        $this->assertSame(['Alpha', 'Zeta'], $this->column(tables::tracks($this->url, $tracks), 'name'));
        $this->sort_by('tracks', 'colour', SORT_ASC);
        $this->assertSame(['Alpha', 'Zeta'], $this->column(tables::tracks($this->url, $tracks), 'name'));

        api::add_submission_type($iid, 'Long', 120);
        api::add_submission_type($iid, 'Short', 15);
        api::add_submission_type($iid, 'Medium', 45);
        $types = api::get_submission_types((int) $this->instance->cmid);
        $build = fn() => tables::submission_types($this->url, (int) $this->course->id, $types);
        $this->sort_by('types', 'duration', SORT_ASC);
        $this->assertSame(['Short', 'Medium', 'Long'], $this->column($build(), 'name'));
        $this->sort_by('types', 'name', SORT_DESC);
        $this->assertSame(['Short', 'Medium', 'Long'], $this->column($build(), 'name'));

        api::add_field($iid, 'Notes', 'text', null, false);
        api::add_field($iid, 'Audience', 'menu', "A\nB", true);
        $fields = api::get_fields($iid);
        $this->sort_by('fields', 'name', SORT_ASC);
        $this->assertSame(['Audience', 'Notes'], $this->column(tables::fields($this->url, $fields), 'name'));
        $this->sort_by('fields', 'required', SORT_ASC);
        $this->assertSame(['No', 'Yes'], $this->column(tables::fields($this->url, $fields), 'required'));
        $this->assertSame(2, $DB->count_records('confsubmissions_field', ['confsubmissions' => $iid]));
    }

    /**
     * The course's index of activities sorts by name and by dates.
     */
    public function test_index(): void {
        $instances = [
            (object) ['cmid' => 1, 'name' => 'Call B', 'timeopen' => 200, 'timeclose' => 0],
            (object) ['cmid' => 2, 'name' => 'Call A', 'timeopen' => 100, 'timeclose' => 0],
        ];
        $url = new \moodle_url('/mod/confsubmissions/index.php', ['id' => $this->course->id]);
        $this->sort_by('index', 'name', SORT_ASC);
        $this->assertSame(['Call A', 'Call B'], $this->column(tables::index($url, $instances), 'name'));
        $this->sort_by('index', 'timeopen', SORT_DESC);
        $this->assertSame(['Call B', 'Call A'], $this->column(tables::index($url, $instances), 'name'));
    }

    /**
     * Stored names reach the new table cells escaped, and a tampered sort request (an
     * unknown or action column, a column name with punctuation, an odd direction, another
     * table's parameter) never changes the order or reaches anything but the PHP sort
     * (2026-12-06 preflight 5a).
     */
    public function test_cells_are_escaped_and_hostile_sort_parameters_are_ignored(): void {
        $iid = (int) $this->instance->id;
        $payload = 'R&D <b>bold</b>';
        $trackid = api::add_track($iid, $payload);
        $typeid = api::add_submission_type($iid, $payload, 30);
        $tracks = [$trackid => format_string($payload)];
        $types = [$typeid => format_string($payload)];
        $first = $this->add($payload, $trackid, $typeid, 'submitted', 200);
        $second = $this->add('Plain', null, null, 'submitted', 100);
        api::sync_speakers((int) $first->id, [['name' => $payload, 'email' => 'x@example.com']]);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Theo & B', 'lastname' => 'R&D']);
        api::sync_speakers((int) $second->id, [['userid' => (int) $user->id]]);
        $all = [$first->id => $first, $second->id => $second];
        $cm = get_coursemodule_from_instance('confsubmissions', $iid);
        $context = \context_module::instance($cm->id);

        $html = '';
        ob_start();
        tables::all_submissions($this->url, $cm, $all, $tracks, $types, true, true)->print();
        tables::my_submissions($this->url, $cm, $context, array_values($all), $tracks, true)->print();
        tables::tracks($this->url, api::get_tracks((int) $cm->id))->print();
        tables::fields($this->url, [])->print();
        overview::table([$trackid => ['submitted' => 1]], $tracks, 'Track', 'None', 'Caption', 'bytrack', $this->url)->print();
        $html .= ob_get_clean();
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('R&amp;D', $html);
        $this->assertStringNotContainsString('R&D', $html);

        // A restricted type lists its users through s(fullname()).
        \mod_confsubmissions\local\typeaccess::save($typeid, true, 0, true, [(int) $user->id]);
        ob_start();
        tables::submission_types($this->url, (int) $this->course->id, api::get_submission_types((int) $cm->id))->print();
        $html = ob_get_clean();
        $this->assertStringContainsString('Theo &amp; B R&amp;D', $html);
        $this->assertStringNotContainsString('<b>', $html);

        $build = fn() => tables::all_submissions($this->url, $cm, $all, $tracks, $types, true, true);
        $default = ['R&amp;D bold', 'Plain'];
        foreach (["title'; DROP TABLE x", 'nosuchcolumn', 'editactions', 'deleteactions', ''] as $column) {
            $this->sort_by('all', $column, SORT_DESC);
            $this->assertSame($default, $this->column($build(), 'title'), "tsort_all={$column}");
        }
        // Another table's parameter leaves this table alone.
        $this->sort_by('mine', 'title', SORT_ASC);
        $this->assertSame($default, $this->column($build(), 'title'));
        // Any direction other than SORT_DESC sorts ascending.
        $this->sort_by('all', 'timecreated', 999);
        $this->assertSame(['Plain', 'R&amp;D bold'], $this->column($build(), 'title'));
    }
}
