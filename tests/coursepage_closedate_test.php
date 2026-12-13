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

namespace mod_confsubmissions;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * Tests for the close date shown above and below the description on the course page.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('confsubmissions_cm_info_view')]
final class coursepage_closedate_test extends advanced_testcase {
    /** @var string The CSS class of one close date line. */
    private const LINE = 'mod_confsubmissions-coursepage-closedate';

    /** @var string The description text. */
    private const INTRO = 'Propose a paper for the conference.';

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var int Now, for the tests' dates. */
    private int $now;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->now = time();
        $this->course = $this->getDataGenerator()->create_course(['summary' => '']);
    }

    /**
     * Creates the activity.
     *
     * @param int $showdescription The "Display description on course page" setting
     * @param int $timeclose The activity's close date
     * @param string $intro The description
     * @return \stdClass
     */
    private function activity(int $showdescription, int $timeclose, string $intro = self::INTRO): \stdClass {
        return $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $this->course->id,
            'intro' => $intro,
            'introformat' => FORMAT_HTML,
            'showdescription' => $showdescription,
            'timeopen' => $this->now - 10 * DAYSECS,
            'timeclose' => $timeclose,
        ]);
    }

    /**
     * The course page content of the activity as one user sees it.
     *
     * @param \stdClass $instance The activity
     * @param int $userid The viewer
     * @return string
     */
    private function content_for(\stdClass $instance, int $userid): string {
        return get_fast_modinfo($this->course->id, $userid)->get_cm($instance->cmid)->get_formatted_content();
    }

    /**
     * Asserts the date line appears once above and once below the description, with this label and date.
     *
     * @param string $content The course page content
     * @param string $labelkey activitydate:closes or activitydate:closed
     * @param int $timeclose The date that should be shown
     */
    private function assert_date_around_intro(string $content, string $labelkey, int $timeclose): void {
        $date = userdate($timeclose, get_string('strftimedaydatetime', 'langconfig'));
        $this->assertSame(2, substr_count($content, self::LINE), $content);
        $this->assertSame(2, substr_count($content, $date), $content);
        $this->assertSame(2, substr_count($content, get_string($labelkey, 'core_course')), $content);
        $this->assertSame(1, substr_count($content, self::INTRO), 'The description is shown once: ' . $content);
        $intro = strpos($content, self::INTRO);
        $this->assertLessThan($intro, strpos($content, $date), 'A date line is above the description.');
        $this->assertGreaterThan($intro, strrpos($content, $date), 'A date line is below the description.');
    }

    /**
     * With no override the viewer sees the activity's own (past) close date as "Closed:".
     */
    public function test_no_override_shows_activity_close_date(): void {
        $instance = $this->activity(1, $this->now - DAYSECS);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $content = $this->content_for($instance, (int) $student->id);
        $this->assert_date_around_intro($content, 'activitydate:closed', $this->now - DAYSECS);
    }

    /**
     * A user override replaces the date for that user only, shown as "Closes:" while it is ahead.
     */
    public function test_user_override_shows_own_close_date(): void {
        $instance = $this->activity(1, $this->now - DAYSECS);
        $gen = $this->getDataGenerator();
        $student = $gen->create_and_enrol($this->course, 'student');
        $other = $gen->create_and_enrol($this->course, 'student');
        $gen->get_plugin_generator('mod_confsubmissions')->create_override([
            'confsubmissionsid' => $instance->id,
            'userid' => $student->id,
            'timeclose' => $this->now + 30 * DAYSECS,
        ]);

        $content = $this->content_for($instance, (int) $student->id);
        $this->assert_date_around_intro($content, 'activitydate:closes', $this->now + 30 * DAYSECS);
        $content = $this->content_for($instance, (int) $other->id);
        $this->assert_date_around_intro($content, 'activitydate:closed', $this->now - DAYSECS);
    }

    /**
     * A group override gives the group's members the group's date.
     */
    public function test_group_override_shows_group_close_date(): void {
        $instance = $this->activity(1, $this->now - DAYSECS);
        $gen = $this->getDataGenerator();
        $member = $gen->create_and_enrol($this->course, 'student');
        $group = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Late speakers']);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        $gen->get_plugin_generator('mod_confsubmissions')->create_override([
            'confsubmissionsid' => $instance->id,
            'groupid' => $group->id,
            'timeclose' => $this->now + 20 * DAYSECS,
        ]);

        $content = $this->content_for($instance, (int) $member->id);
        $this->assert_date_around_intro($content, 'activitydate:closes', $this->now + 20 * DAYSECS);
    }

    /**
     * With the description not shown on the course page nothing is added.
     */
    public function test_showdescription_off_adds_nothing(): void {
        $instance = $this->activity(0, $this->now + DAYSECS);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $this->assertSame('', $this->content_for($instance, (int) $student->id));
    }

    /**
     * With no close date only the description is shown.
     */
    public function test_no_close_date_adds_nothing(): void {
        $instance = $this->activity(1, 0);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $content = $this->content_for($instance, (int) $student->id);
        $this->assertStringContainsString(self::INTRO, $content);
        $this->assertStringNotContainsString(self::LINE, $content);
    }

    /**
     * With an empty description the date is shown once, not twice in a row.
     */
    public function test_empty_description_shows_date_once(): void {
        global $DB;
        // The generator replaces an empty intro with "Test confsubmissions N", so it is blanked afterwards.
        $instance = $this->activity(1, $this->now + DAYSECS, '<p></p>');
        $DB->set_field('confsubmissions', 'intro', '<p></p>', ['id' => $instance->id]);
        rebuild_course_cache((int) $this->course->id, true);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $this->assertSame(1, substr_count($this->content_for($instance, (int) $student->id), self::LINE));
    }
}
