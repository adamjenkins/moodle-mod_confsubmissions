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

namespace mod_confsubmissions\backup;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/phpunit/classes/restore_date_testcase.php');
require_once($CFG->dirroot . '/mod/confsubmissions/backup/moodle2/restore_confsubmissions_stepslib.php');
// The backup includes do not load backup_activity_structure_step (backup/moodle2/backup_stepslib.php); the plan
// builder does. Without it, loading this file alone (as CI does) fails before any test runs.
require_once($CFG->dirroot . '/backup/moodle2/backup_plan_builder.class.php');
require_once($CFG->dirroot . '/mod/confsubmissions/backup/moodle2/backup_confsubmissions_stepslib.php');

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Backup and restore of the user and group overrides of the dates.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\restore_confsubmissions_activity_structure_step::class)]
#[CoversClass(\backup_confsubmissions_activity_structure_step::class)]
final class override_restore_test extends \restore_date_testcase {
    /**
     * Builds a course whose activity has one user and one group override.
     *
     * @return array [course, instance, user, group]
     */
    private function course_with_overrides(): array {
        [$course, $instance] = $this->create_course_and_module('confsubmissions', [
            'timeopen' => $this->startdate,
            'timeclose' => $this->startdate + 10 * DAYSECS,
        ]);
        $gen = $this->getDataGenerator();
        $user = $gen->create_and_enrol($course, 'student');
        $group = $gen->create_group(['courseid' => $course->id, 'name' => 'Late reviewers']);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        $plugin = $gen->get_plugin_generator('mod_confsubmissions');
        $plugin->create_override([
            'confsubmissionsid' => $instance->id,
            'userid' => $user->id,
            'timeclose' => $this->startdate + 20 * DAYSECS,
        ]);
        $plugin->create_override([
            'confsubmissionsid' => $instance->id,
            'groupid' => $group->id,
            'timeopen' => 0,
            'timeclose' => $this->startdate + 15 * DAYSECS,
        ]);
        return [$course, $instance, $user, $group];
    }

    /**
     * With user data both overrides come across: the user kept, the group remapped to the
     * new course's copy, dates moved with the course start and "no date" (0) left alone.
     */
    public function test_overrides_round_trip_with_user_data(): void {
        global $DB;

        [$course, , $user] = $this->course_with_overrides();
        $newcourseid = $this->backup_and_restore($course);
        $offset = $this->restorestartdate - $this->startdate;

        $newinstance = $DB->get_record('confsubmissions', ['course' => $newcourseid], '*', MUST_EXIST);
        $newgroup = $DB->get_record('groups', ['courseid' => $newcourseid, 'name' => 'Late reviewers'], '*', MUST_EXIST);

        $useroverride = $DB->get_record(
            'confsubmissions_override',
            ['confsubmissions' => $newinstance->id, 'userid' => $user->id],
            '*',
            MUST_EXIST
        );
        $this->assertNull($useroverride->timeopen);
        $this->assertEquals($this->startdate + 20 * DAYSECS + $offset, $useroverride->timeclose);

        $groupoverride = $DB->get_record(
            'confsubmissions_override',
            ['confsubmissions' => $newinstance->id, 'groupid' => $newgroup->id],
            '*',
            MUST_EXIST
        );
        $this->assertEquals(0, $groupoverride->timeopen);
        $this->assertEquals($this->startdate + 15 * DAYSECS + $offset, $groupoverride->timeclose);
        $this->assertEquals(2, $DB->count_records('confsubmissions_override', ['confsubmissions' => $newinstance->id]));
    }

    /**
     * Without user data the user override stays behind; the group override still comes.
     */
    public function test_user_overrides_need_user_data(): void {
        global $DB, $USER, $CFG;

        [$course] = $this->course_with_overrides();

        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(false);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $file->extract_to_pathname(
            get_file_packer('application/vnd.moodle.backup'),
            $CFG->dataroot . '/temp/backup/test-restore-overrides-nouserinfo'
        );
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course($course->fullname, $course->shortname . '_nu', $course->category);
        $rc = new \restore_controller(
            'test-restore-overrides-nouserinfo',
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $newinstance = $DB->get_record('confsubmissions', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertFalse($DB->record_exists_select(
            'confsubmissions_override',
            'confsubmissions = ? AND userid IS NOT NULL',
            [$newinstance->id]
        ));
        $this->assertTrue($DB->record_exists_select(
            'confsubmissions_override',
            'confsubmissions = ? AND groupid IS NOT NULL',
            [$newinstance->id]
        ));
    }
}
