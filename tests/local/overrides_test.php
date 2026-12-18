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
use mod_confsubmissions\api;
use mod_confsubmissions\form\override_form;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * User and group overrides of the call's opening and closing dates.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(overrides::class)]
#[CoversClass(api::class)]
#[CoversClass(override_form::class)]
#[CoversClass(\mod_confsubmissions\observer::class)]
#[CoversClass(\mod_confsubmissions\dates::class)]
final class overrides_test extends advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The activity (closed: it closed a day ago). */
    private \stdClass $instance;

    /** @var \cm_info Its course module. */
    private \cm_info $cm;

    /** @var \context_module Its context. */
    private \context_module $context;

    /** @var \stdClass An editing teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student in groups 1 and 2. */
    private \stdClass $alice;

    /** @var \stdClass Student in group 2 only. */
    private \stdClass $bob;

    /** @var \stdClass Student in no group. */
    private \stdClass $carol;

    /** @var \stdClass Group 1. */
    private \stdClass $group1;

    /** @var \stdClass Group 2. */
    private \stdClass $group2;

    /** @var int Now, for the tests' dates. */
    private int $now;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $this->now = time();
        $this->course = $gen->create_course(['summary' => '']);
        $this->instance = $gen->create_module('confsubmissions', [
            'course' => $this->course->id,
            'timeopen' => $this->now - 10 * DAYSECS,
            'timeclose' => $this->now - DAYSECS,
        ]);
        $this->cm = get_fast_modinfo($this->course)->get_cm($this->instance->cmid);
        $this->context = \context_module::instance($this->instance->cmid);

        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->alice = $gen->create_and_enrol($this->course, 'student');
        $this->bob = $gen->create_and_enrol($this->course, 'student');
        $this->carol = $gen->create_and_enrol($this->course, 'student');
        $this->group1 = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Group 1']);
        $this->group2 = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Group 2']);
        $gen->create_group_member(['groupid' => $this->group1->id, 'userid' => $this->alice->id]);
        $gen->create_group_member(['groupid' => $this->group2->id, 'userid' => $this->alice->id]);
        $gen->create_group_member(['groupid' => $this->group2->id, 'userid' => $this->bob->id]);
    }

    /**
     * The activity's record as the pages read it.
     *
     * @return \stdClass
     */
    private function instance(): \stdClass {
        global $DB;
        return $DB->get_record('confsubmissions', ['id' => $this->instance->id], '*', MUST_EXIST);
    }

    /**
     * Creates an override through the generator.
     *
     * @param array $record userid or groupid, timeopen, timeclose
     * @return int
     */
    private function override(array $record): int {
        return $this->getDataGenerator()->get_plugin_generator('mod_confsubmissions')
            ->create_override(['confsubmissionsid' => $this->instance->id] + $record);
    }

    /**
     * A second course with its own activity, user and group, for the cross-course ids.
     *
     * @return array [course, instance, user, group]
     */
    private function other_course(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['summary' => '']);
        $instance = $gen->create_module('confsubmissions', ['course' => $course->id]);
        $user = $gen->create_and_enrol($course, 'student');
        $group = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        return [$course, $instance, $user, $group];
    }

    /**
     * A user override beats every group override, date by date.
     */
    public function test_resolve_user_override_beats_group_overrides(): void {
        $user = (object) ['timeopen' => 500, 'timeclose' => null];
        $groups = [(object) ['timeopen' => 100, 'timeclose' => 9000]];
        $this->assertSame(
            ['timeopen' => 500, 'timeclose' => 9000],
            overrides::resolve(1000, 2000, $user, $groups)
        );
    }

    /**
     * Among several groups the earliest opening and the latest closing win, and "no closing
     * date" (0) beats any date.
     */
    public function test_resolve_several_groups_earliest_open_latest_close(): void {
        $groups = [
            (object) ['timeopen' => 300, 'timeclose' => 5000],
            (object) ['timeopen' => 200, 'timeclose' => 7000],
            (object) ['timeopen' => null, 'timeclose' => 6000],
        ];
        $this->assertSame(['timeopen' => 200, 'timeclose' => 7000], overrides::resolve(1000, 2000, null, $groups));

        $groups[] = (object) ['timeopen' => null, 'timeclose' => 0];
        $this->assertSame(['timeopen' => 200, 'timeclose' => 0], overrides::resolve(1000, 2000, null, $groups));
    }

    /**
     * A date no override sets falls back to the activity's own.
     */
    public function test_resolve_falls_back_to_the_activity(): void {
        $this->assertSame(['timeopen' => 1000, 'timeclose' => 2000], overrides::resolve(1000, 2000, null, []));
        $user = (object) ['timeopen' => null, 'timeclose' => 3000];
        $this->assertSame(['timeopen' => 1000, 'timeclose' => 3000], overrides::resolve(1000, 2000, $user, []));
    }

    /**
     * effective_dates() reads the user's own override and those of their groups only.
     */
    public function test_effective_dates_reads_the_users_own_overrides(): void {
        $this->override(['groupid' => $this->group1->id, 'timeclose' => $this->now + DAYSECS]);
        $this->override(['groupid' => $this->group2->id, 'timeclose' => $this->now + 2 * DAYSECS]);
        $this->override(['userid' => $this->bob->id, 'timeclose' => $this->now + 3 * DAYSECS]);

        $instance = $this->instance();
        $this->assertSame($this->now + 2 * DAYSECS, overrides::effective_dates($instance, (int) $this->alice->id)['timeclose']);
        $this->assertSame($this->now + 3 * DAYSECS, overrides::effective_dates($instance, (int) $this->bob->id)['timeclose']);
        $this->assertSame($this->now - DAYSECS, overrides::effective_dates($instance, (int) $this->carol->id)['timeclose']);
        $this->assertSame($this->now - 10 * DAYSECS, overrides::effective_dates($instance, (int) $this->alice->id)['timeopen']);
    }

    /**
     * After the close a student without an override cannot submit; one with a user or a group
     * override still can.
     */
    public function test_can_submit_now_uses_each_users_dates(): void {
        $this->override(['userid' => $this->bob->id, 'timeclose' => $this->now + DAYSECS]);
        $this->override(['groupid' => $this->group1->id, 'timeclose' => $this->now + DAYSECS]);
        $instance = $this->instance();

        $this->assertFalse(api::can_submit_now($instance, $this->context, (int) $this->carol->id));
        $this->assertTrue(api::can_submit_now($instance, $this->context, (int) $this->bob->id));
        $this->assertTrue(api::can_submit_now($instance, $this->context, (int) $this->alice->id));

        // An override can also keep a user out longer: Bob's call opens tomorrow.
        global $DB;
        $DB->set_field('confsubmissions', 'timeclose', 0, ['id' => $instance->id]);
        $DB->set_field(overrides::TABLE, 'timeopen', $this->now + DAYSECS, ['userid' => $this->bob->id]);
        $DB->set_field(overrides::TABLE, 'timeclose', null, ['userid' => $this->bob->id]);
        $instance = $this->instance();
        $this->assertTrue(api::can_submit_now($instance, $this->context, (int) $this->carol->id));
        $this->assertFalse(api::can_submit_now($instance, $this->context, (int) $this->bob->id));
    }

    /**
     * After the close an owner edits only with an override of their own; an editany holder
     * edits someone else's submission regardless of the dates.
     */
    public function test_can_edit_now_uses_the_editors_dates(): void {
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_confsubmissions');
        $bobsub = $gen->create_submission(['confsubmissionsid' => $this->instance->id, 'userid' => $this->bob->id, 'title' => 'B']);
        $carolsub = $gen->create_submission([
            'confsubmissionsid' => $this->instance->id,
            'userid' => $this->carol->id,
            'title' => 'C',
        ]);
        $this->override(['userid' => $this->bob->id, 'timeclose' => $this->now + DAYSECS]);
        $instance = $this->instance();
        $bobsub = api::get_submission($bobsub);
        $carolsub = api::get_submission($carolsub);

        $this->assertTrue(api::can_edit_now($bobsub, $instance, $this->context, (int) $this->bob->id));
        $this->assertFalse(api::can_edit_now($carolsub, $instance, $this->context, (int) $this->carol->id));
        $this->assertTrue(api::can_edit_now($carolsub, $instance, $this->context, (int) $this->teacher->id));
    }

    /**
     * The course page's and the header's dates (classes/dates.php) are the user's own.
     */
    public function test_activity_dates_show_the_users_own_close(): void {
        $this->override(['userid' => $this->bob->id, 'timeclose' => $this->now + DAYSECS]);
        $cm = get_fast_modinfo($this->course)->get_cm($this->instance->cmid);

        $closes = function (int $userid) use ($cm): int {
            foreach (\core\activity_dates::get_dates_for_module($cm, $userid) as $date) {
                if ($date['dataid'] === 'timeclose') {
                    return (int) $date['timestamp'];
                }
            }
            return 0;
        };
        $this->assertSame($this->now + DAYSECS, $closes((int) $this->bob->id));
        $this->assertSame($this->now - DAYSECS, $closes((int) $this->carol->id));
    }

    /**
     * An override id from another course's activity is refused by get_override() and
     * delete(), and cannot be edited through save().
     */
    public function test_override_id_from_another_course_is_refused(): void {
        [, $otherinstance, $otheruser] = $this->other_course();
        $foreignid = $this->getDataGenerator()->get_plugin_generator('mod_confsubmissions')->create_override([
            'confsubmissionsid' => $otherinstance->id,
            'userid' => $otheruser->id,
            'timeclose' => $this->now + DAYSECS,
        ]);
        $this->setUser($this->teacher);
        $instance = $this->instance();

        try {
            overrides::get_override($instance, $foreignid);
            $this->fail('get_override() returned another activity\'s override');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
        }

        try {
            overrides::save($instance, $this->cm, $this->context, (object) ['id' => $foreignid, 'timeclose' => $this->now]);
            $this->fail('save() edited another activity\'s override');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
        }

        global $DB;
        $foreign = $DB->get_record(overrides::TABLE, ['id' => $foreignid]);
        try {
            overrides::delete($instance, $this->context, $foreign);
            $this->fail('delete() removed another activity\'s override');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
        }
        $this->assertTrue($DB->record_exists(overrides::TABLE, ['id' => $foreignid]));
    }

    /**
     * A user from another course cannot be given an override here.
     */
    public function test_userid_from_another_course_is_refused(): void {
        [, , $otheruser] = $this->other_course();
        $this->setUser($this->teacher);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:overrideuser', 'mod_confsubmissions'));
        overrides::save($this->instance(), $this->cm, $this->context, (object) [
            'userid' => $otheruser->id,
            'timeclose' => $this->now + DAYSECS,
        ]);
    }

    /**
     * A group from another course cannot be given an override here.
     */
    public function test_groupid_from_another_course_is_refused(): void {
        [, , , $othergroup] = $this->other_course();
        $this->setUser($this->teacher);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:overridegroup', 'mod_confsubmissions'));
        overrides::save($this->instance(), $this->cm, $this->context, (object) [
            'groupid' => $othergroup->id,
            'timeclose' => $this->now + DAYSECS,
        ]);
    }

    /**
     * Only users who can submit here are offered and accepted.
     */
    public function test_user_who_cannot_submit_is_refused(): void {
        $dave = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $roleid = $this->getDataGenerator()->create_role(['shortname' => 'nosubmit']);
        assign_capability('mod/confsubmissions:submit', CAP_PROHIBIT, $roleid, \context_system::instance()->id);
        role_assign($roleid, $dave->id, \context_course::instance($this->course->id)->id);

        $this->setUser($this->teacher);
        $this->assertArrayNotHasKey($dave->id, overrides::allowed_users($this->cm, $this->context));
        $this->assertArrayHasKey($this->carol->id, overrides::allowed_users($this->cm, $this->context));

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:overrideuser', 'mod_confsubmissions'));
        overrides::save($this->instance(), $this->cm, $this->context, (object) [
            'userid' => $dave->id,
            'timeclose' => $this->now + DAYSECS,
        ]);
    }

    /**
     * Without moodle/site:accessallgroups in a separate-groups activity, an organiser sees and
     * overrides only their own groups and those groups' members.
     */
    public function test_separate_groups_limit_the_targets(): void {
        global $DB;

        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->instance->cmid]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $this->context->id, true);
        $this->getDataGenerator()->create_group_member(['groupid' => $this->group1->id, 'userid' => $this->teacher->id]);
        rebuild_course_cache($this->course->id, true);
        $cm = get_fast_modinfo($this->course)->get_cm($this->instance->cmid);
        $this->setUser($this->teacher);

        $groups = array_map('intval', array_keys(overrides::allowed_groups($cm, $this->context)));
        $this->assertSame([(int) $this->group1->id], $groups);
        $users = overrides::allowed_users($cm, $this->context);
        $this->assertArrayHasKey($this->alice->id, $users);
        $this->assertArrayNotHasKey($this->bob->id, $users);

        try {
            overrides::save($this->instance(), $cm, $this->context, (object) [
                'groupid' => $this->group2->id,
                'timeclose' => $this->now + DAYSECS,
            ]);
            $this->fail('A group the organiser cannot see was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:overridegroup', $e->errorcode);
        }
        try {
            overrides::save($this->instance(), $cm, $this->context, (object) [
                'userid' => $this->bob->id,
                'timeclose' => $this->now + DAYSECS,
            ]);
            $this->fail('A user outside the organiser\'s groups was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:overrideuser', $e->errorcode);
        }
    }

    /**
     * A group override applies to the group's members even when the group's membership is
     * hidden from them (Group membership visibility "Membership is hidden"): the student, as
     * the viewer, gets the override's close date and may submit (production report, 2026-12-18).
     */
    public function test_group_override_applies_when_membership_is_hidden(): void {
        $gen = $this->getDataGenerator();
        $hidden = $gen->create_group([
            'courseid' => $this->course->id,
            'name' => 'Estonians',
            'visibility' => GROUPS_VISIBILITY_NONE,
        ]);
        $close = $this->now + 10 * DAYSECS;
        $this->override(['groupid' => $hidden->id, 'timeclose' => $close]);
        // The member joins after the override exists, as on production.
        $gen->create_group_member(['groupid' => $hidden->id, 'userid' => $this->carol->id]);

        $this->setUser($this->carol);
        $dates = overrides::effective_dates($this->instance(), (int) $this->carol->id);
        $this->assertSame($close, $dates['timeclose']);
        $this->assertTrue(api::can_submit_now($this->instance(), $this->context));
    }

    /**
     * Without moodle/site:accessallgroups in a separate-groups activity, an organiser cannot
     * delete the override of a group they do not see, or of a user outside their groups, by
     * sending its id (the list does not show it; the edit page already refused it).
     */
    public function test_separate_groups_limit_delete(): void {
        global $DB;

        $groupoverride = $this->override(['groupid' => $this->group2->id, 'timeclose' => $this->now + DAYSECS]);
        $useroverride = $this->override(['userid' => $this->bob->id, 'timeclose' => $this->now + DAYSECS]);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->instance->cmid]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $this->context->id, true);
        $this->getDataGenerator()->create_group_member(['groupid' => $this->group1->id, 'userid' => $this->teacher->id]);
        rebuild_course_cache($this->course->id, true);
        $this->setUser($this->teacher);

        foreach ([$groupoverride => 'error:overridegroup', $useroverride => 'error:overrideuser'] as $id => $errorcode) {
            try {
                overrides::delete($this->instance(), $this->context, overrides::get_override($this->instance(), $id));
                $this->fail("Override $id of a group or user the organiser cannot see was deleted");
            } catch (\moodle_exception $e) {
                $this->assertSame($errorcode, $e->errorcode);
            }
            $this->assertTrue($DB->record_exists(overrides::TABLE, ['id' => $id]));
        }
    }

    /**
     * Saving needs mod/confsubmissions:manageoverrides.
     */
    public function test_save_needs_the_capability(): void {
        $this->setUser($this->alice);
        $this->expectException(\required_capability_exception::class);
        overrides::save($this->instance(), $this->cm, $this->context, (object) [
            'userid' => $this->alice->id,
            'timeclose' => $this->now + DAYSECS,
        ]);
    }

    /**
     * save() refuses a duplicate target, dates in the wrong order and an override that
     * changes nothing, and stores dates equal to the activity's as "not overridden".
     */
    public function test_save_validates_and_normalises(): void {
        global $DB;
        $this->setUser($this->teacher);
        $instance = $this->instance();

        $id = overrides::save($instance, $this->cm, $this->context, (object) [
            'userid' => $this->alice->id,
            'timeopen' => $instance->timeopen,
            'timeclose' => $this->now + DAYSECS,
        ]);
        $record = $DB->get_record(overrides::TABLE, ['id' => $id]);
        $this->assertNull($record->timeopen);
        $this->assertEquals($this->now + DAYSECS, $record->timeclose);

        $cases = [
            'error:overrideexists' => ['userid' => $this->alice->id, 'timeclose' => $this->now + 2 * DAYSECS],
            'error:closebeforeopen' => ['userid' => $this->bob->id, 'timeopen' => $this->now, 'timeclose' => $this->now - 5],
            'error:overridenochange' => [
                'userid' => $this->bob->id,
                'timeopen' => $instance->timeopen,
                'timeclose' => $instance->timeclose,
            ],
            'error:overridetarget' => [
                'userid' => $this->bob->id,
                'groupid' => $this->group1->id,
                'timeclose' => $this->now + DAYSECS,
            ],
        ];
        foreach ($cases as $code => $data) {
            try {
                overrides::save($instance, $this->cm, $this->context, (object) $data);
                $this->fail("No $code");
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode);
            }
        }
    }

    /**
     * Creating, updating and deleting log the matching user and group override events.
     */
    public function test_events_are_triggered(): void {
        $this->setUser($this->teacher);
        $instance = $this->instance();
        $sink = $this->redirectEvents();

        $userid = overrides::save($instance, $this->cm, $this->context, (object) [
            'userid' => $this->alice->id,
            'timeclose' => $this->now + DAYSECS,
        ]);
        overrides::save($instance, $this->cm, $this->context, (object) ['id' => $userid, 'timeclose' => $this->now + 2 * DAYSECS]);
        overrides::delete($instance, $this->context, overrides::get_override($instance, $userid));
        $groupid = overrides::save($instance, $this->cm, $this->context, (object) [
            'groupid' => $this->group1->id,
            'timeclose' => $this->now + DAYSECS,
        ]);
        overrides::save($instance, $this->cm, $this->context, (object) ['id' => $groupid, 'timeclose' => $this->now + 2 * DAYSECS]);
        overrides::delete($instance, $this->context, overrides::get_override($instance, $groupid));

        $classes = [];
        foreach ($sink->get_events() as $event) {
            if (str_starts_with(get_class($event), 'mod_confsubmissions\\event\\')) {
                $classes[] = get_class($event);
                $this->assertEquals($instance->id, $event->other['confsubmissionsid']);
                $this->assertEquals($this->context->id, $event->contextid);
            }
        }
        $sink->close();
        $this->assertSame([
            \mod_confsubmissions\event\user_override_created::class,
            \mod_confsubmissions\event\user_override_updated::class,
            \mod_confsubmissions\event\user_override_deleted::class,
            \mod_confsubmissions\event\group_override_created::class,
            \mod_confsubmissions\event\group_override_updated::class,
            \mod_confsubmissions\event\group_override_deleted::class,
        ], $classes);
    }

    /**
     * Each override date gets a calendar event for its user or group; deleting the override
     * or changing the activity refreshes them.
     */
    public function test_calendar_events_follow_the_overrides(): void {
        global $DB;
        $this->setUser($this->teacher);
        $instance = $this->instance();
        $events = fn() => $DB->get_records(
            'event',
            ['modulename' => 'confsubmissions', 'instance' => $instance->id],
            'eventtype, userid, groupid'
        );

        // The activity's own opening and closing.
        $this->assertCount(2, $events());

        $userid = overrides::save($instance, $this->cm, $this->context, (object) [
            'userid' => $this->alice->id,
            'timeclose' => $this->now + DAYSECS,
        ]);
        overrides::save($instance, $this->cm, $this->context, (object) [
            'groupid' => $this->group1->id,
            'timeopen' => $this->now - 20 * DAYSECS,
            'timeclose' => $this->now + 2 * DAYSECS,
        ]);
        $all = $events();
        $this->assertCount(5, $all);

        $user = array_values(array_filter($all, fn($e) => (int) $e->userid === (int) $this->alice->id));
        $this->assertCount(1, $user);
        $this->assertSame('close', $user[0]->eventtype);
        $this->assertEquals(0, $user[0]->courseid);
        $this->assertEquals(CALENDAR_EVENT_USER_OVERRIDE_PRIORITY, $user[0]->priority);
        $this->assertEquals($this->now + DAYSECS, $user[0]->timestart);

        $group = array_filter($all, fn($e) => (int) $e->groupid === (int) $this->group1->id);
        $this->assertCount(2, $group);
        foreach ($group as $event) {
            $this->assertEquals(1, $event->priority);
            $this->assertEquals($this->course->id, $event->courseid);
        }

        overrides::delete($instance, $this->context, overrides::get_override($instance, $userid));
        $this->assertCount(4, $events());

        // The activity loses its closing date: its close event goes, the group's stays.
        $DB->set_field('confsubmissions', 'timeclose', 0, ['id' => $instance->id]);
        confsubmissions_refresh_events($this->course->id);
        $closes = array_filter($events(), fn($e) => $e->eventtype === 'close');
        $this->assertCount(1, $closes);
        $this->assertEquals($this->group1->id, reset($closes)->groupid);
    }

    /**
     * Deleting a group deletes its overrides; deleting a user, or their last enrolment in the
     * course, deletes theirs.
     */
    public function test_observers_remove_orphaned_overrides(): void {
        global $DB;
        $this->override(['groupid' => $this->group1->id, 'timeclose' => $this->now + DAYSECS]);
        $this->override(['userid' => $this->alice->id, 'timeclose' => $this->now + DAYSECS]);
        $this->override(['userid' => $this->bob->id, 'timeclose' => $this->now + DAYSECS]);

        groups_delete_group($this->group1->id);
        $this->assertFalse($DB->record_exists(overrides::TABLE, ['groupid' => $this->group1->id]));
        $this->assertFalse($DB->record_exists('event', ['modulename' => 'confsubmissions', 'groupid' => $this->group1->id]));

        delete_user($this->alice);
        $this->assertFalse($DB->record_exists(overrides::TABLE, ['userid' => $this->alice->id]));

        $manual = enrol_get_plugin('manual');
        $enrol = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $manual->unenrol_user($enrol, $this->bob->id);
        $this->assertFalse($DB->record_exists(overrides::TABLE, ['userid' => $this->bob->id]));
        $this->assertFalse($DB->record_exists('event', ['modulename' => 'confsubmissions', 'userid' => $this->bob->id]));
    }

    /**
     * Course reset with "Delete all user and group overrides" removes them; a date shift
     * moves the overrides' dates with the activity's.
     */
    public function test_reset_removes_or_shifts_overrides(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/confsubmissions/lib.php');

        $id = $this->override(['userid' => $this->alice->id, 'timeopen' => 0, 'timeclose' => $this->now + DAYSECS]);
        $data = (object) [
            'courseid' => $this->course->id,
            'reset_confsubmissions_overrides' => 0,
            'reset_confsubmissions_submissions' => 0,
            'timeshift' => 7 * DAYSECS,
        ];
        confsubmissions_reset_userdata($data);
        $record = $DB->get_record(overrides::TABLE, ['id' => $id]);
        $this->assertEquals(0, $record->timeopen);
        $this->assertEquals($this->now + 8 * DAYSECS, $record->timeclose);
        $this->assertTrue($DB->record_exists('event', [
            'modulename' => 'confsubmissions',
            'userid' => $this->alice->id,
            'timestart' => $this->now + 8 * DAYSECS,
        ]));

        $data->reset_confsubmissions_overrides = 1;
        $data->timeshift = 0;
        confsubmissions_reset_userdata($data);
        $this->assertFalse($DB->record_exists(overrides::TABLE, ['confsubmissions' => $this->instance->id]));
        $this->assertEquals(1, confsubmissions_reset_course_form_defaults($this->course)['reset_confsubmissions_overrides']);
    }

    /**
     * The form builds for both modes and refuses a target outside its list or already taken.
     */
    public function test_override_form_validation(): void {
        global $CFG;
        require_once($CFG->libdir . '/formslib.php');
        $this->setUser($this->teacher);
        $instance = $this->instance();

        $form = new override_form(null, [
            'mode' => 'user',
            'instance' => $instance,
            'targets' => [(int) $this->alice->id => 'Alice', (int) $this->bob->id => 'Bob'],
            'taken' => [(int) $this->bob->id],
        ]);
        $base = ['timeopen' => 0, 'timeclose' => $this->now + DAYSECS];
        $this->assertArrayHasKey('userid', $form->validation(['userid' => $this->carol->id] + $base, []));
        $this->assertSame(
            get_string('error:overrideexists', 'mod_confsubmissions'),
            $form->validation(['userid' => $this->bob->id] + $base, [])['userid']
        );
        $this->assertSame([], $form->validation(['userid' => $this->alice->id] + $base, []));

        $form = new override_form(null, [
            'mode' => 'group',
            'instance' => $instance,
            'targets' => [(int) $this->group1->id => 'Group 1'],
            'taken' => [],
        ]);
        $errors = $form->validation([
            'groupid' => $this->group1->id,
            'timeopen' => $instance->timeopen,
            'timeclose' => $instance->timeclose,
        ], []);
        $this->assertArrayHasKey('timeopen', $errors);
    }
}
