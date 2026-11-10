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

namespace mod_confsubmissions\external;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the speaker-picker search (2026-10-28 audit F1): suspended enrolments are
 * not listed, and a caller who may not view participants, including an ordinary user
 * on a front-page instance, is offered only themselves.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(search_course_users::class)]
final class search_course_users_test extends \advanced_testcase {
    /**
     * Runs the external function and returns the ids it lists.
     *
     * @param int $cmid
     * @param string $query
     * @return int[]
     */
    private function search_ids(int $cmid, string $query = ''): array {
        $result = search_course_users::execute($cmid, $query);
        $result = external_api::clean_returnvalue(search_course_users::execute_returns(), $result);
        $ids = array_map(fn($row) => (int) $row['id'], $result);
        sort($ids);
        return $ids;
    }

    /**
     * In a normal course a student sees active participants but not suspended ones,
     * and only themselves once moodle/course:viewparticipants is taken away.
     */
    public function test_course_instance_lists_active_participants_only(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $suspended = $this->getDataGenerator()->create_and_enrol(
            $course,
            'student',
            null,
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );
        $this->getDataGenerator()->create_user();

        $this->setUser($student);
        $ids = $this->search_ids((int) $instance->cmid);
        $this->assertContains((int) $student->id, $ids);
        $this->assertContains((int) $other->id, $ids);
        $this->assertNotContains((int) $suspended->id, $ids);

        $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability(
            'moodle/course:viewparticipants',
            CAP_PROHIBIT,
            $studentrole,
            \context_course::instance($course->id)->id,
            true
        );
        $this->assertSame([(int) $student->id], $this->search_ids((int) $instance->cmid));
    }

    /**
     * On a front-page instance an ordinary logged-in user is offered only themselves,
     * not every site account; an admin still gets the full list.
     */
    public function test_frontpage_instance_does_not_list_every_site_user(): void {
        $this->resetAfterTest();

        $instance = $this->getDataGenerator()->create_module('confsubmissions', ['course' => SITEID]);
        $user = $this->getDataGenerator()->create_user();
        $someone = $this->getDataGenerator()->create_user();

        $this->setUser($user);
        $this->assertSame([(int) $user->id], $this->search_ids((int) $instance->cmid));

        $this->setAdminUser();
        $this->assertContains((int) $someone->id, $this->search_ids((int) $instance->cmid));
    }
}
