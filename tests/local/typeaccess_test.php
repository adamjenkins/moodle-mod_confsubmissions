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
use mod_confsubmissions\form\submission_form;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the submission types' on/off switch, restriction and minimum speakers.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(typeaccess::class)]
#[CoversClass(submission_form::class)]
final class typeaccess_test extends advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The instance. */
    private \stdClass $instance;

    /** @var int A type. */
    private int $typeid;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['summary' => '']);
        $this->instance = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $this->course->id]);
        $this->typeid = api::add_submission_type((int) $this->instance->id, 'Roundtable', 60);
    }

    /**
     * Builds the form for the current user and validates one submission.
     *
     * @param int $typeid The chosen type
     * @param string[] $names Manually entered speakers
     * @param array $customdata Extra form data
     * @return array The errors
     */
    private function validate(int $typeid, array $names, array $customdata = []): array {
        $form = new submission_form(null, $customdata + [
            'cmid'            => $this->instance->cmid,
            'confsubmissions' => $this->instance,
            'speakers'        => [],
        ]);
        return $form->validation([
            'title'            => 'A title',
            'abstract'         => 'An abstract',
            'trackid'          => 0,
            'submissiontypeid' => $typeid,
            'speakerrepeats'   => count($names),
            'speakermanual'    => array_fill(0, count($names), 1),
            'speakername'      => $names,
            'speakeremail'     => array_fill(0, count($names), ''),
        ], []);
    }

    /**
     * A disabled type cannot be chosen for a new submission, even when it is the only one,
     * but a submission that already has it keeps it and an organiser can choose it.
     */
    public function test_disabled_type(): void {
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($user);

        $this->assertSame([], $this->validate($this->typeid, ['A']));
        typeaccess::set_enabled($this->typeid, false);
        $this->assertSame([], typeaccess::available($this->instance->cmid, (int) $user->id));
        $this->assertArrayHasKey('submissiontypeid', $this->validate($this->typeid, ['A']));
        $this->assertSame([], $this->validate($this->typeid, ['A'], ['existing' => true, 'currenttypeid' => $this->typeid]));
        $this->assertSame([], $this->validate($this->typeid, ['A'], ['existing' => true, 'alltypes' => true]));
        // A saved submission with no type, and none to choose, can still be saved.
        $this->assertSame([], $this->validate(0, ['A'], ['existing' => true]));
        typeaccess::set_enabled($this->typeid, true);
        $this->assertSame([], $this->validate($this->typeid, ['A']));
    }

    /**
     * A restricted type is open to its users and its groups' members only, and to nobody
     * when its list is empty.
     */
    public function test_restricted_type(): void {
        $generator = $this->getDataGenerator();
        $named = $generator->create_and_enrol($this->course, 'student');
        $member = $generator->create_and_enrol($this->course, 'student');
        $other = $generator->create_and_enrol($this->course, 'student');
        $group = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($group, $member);

        typeaccess::save($this->typeid, true, 0, true, [$named->id], [$group->id]);
        $can = fn(\stdClass $user): bool => (bool) typeaccess::available($this->instance->cmid, (int) $user->id);
        $this->assertTrue($can($named));
        $this->assertTrue($can($member));
        $this->assertFalse($can($other));

        $this->setUser($other);
        $this->assertArrayHasKey('submissiontypeid', $this->validate($this->typeid, ['A']));
        $this->setUser($member);
        $this->assertSame([], $this->validate($this->typeid, ['A']));

        typeaccess::save($this->typeid, true, 0, true);
        $this->assertFalse($can($named));
        typeaccess::save($this->typeid, true, 0, false);
        $this->assertTrue($can($other));
    }

    /**
     * The minimum counts different people, and does not stop an organiser's edit.
     */
    public function test_minimum_speakers(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        typeaccess::save($this->typeid, true, 3, false);

        $errors = $this->validate($this->typeid, ['A', 'B']);
        $this->assertStringContainsString('at least 3', $errors['submissiontypeid']);
        $this->assertArrayHasKey('submissiontypeid', $this->validate($this->typeid, ['A', 'B', 'b']));
        $this->assertSame([], $this->validate($this->typeid, ['A', 'B', 'C']));
        $this->assertArrayHasKey('submissiontypeid', $this->validate(
            $this->typeid,
            ['A', 'B'],
            ['existing' => true, 'currenttypeid' => $this->typeid]
        ));
        $this->assertSame([], $this->validate($this->typeid, ['A'], ['existing' => true, 'alltypes' => true]));
    }

    /**
     * Deleting a type, or the activity, deletes its access rows.
     */
    public function test_deletion(): void {
        global $DB;

        typeaccess::save($this->typeid, true, 0, true, [2]);
        api::delete_submission_type($this->typeid);
        $this->assertSame(0, $DB->count_records('confsubmissions_typeaccess'));

        $typeid = api::add_submission_type((int) $this->instance->id, 'Other', 60);
        typeaccess::save($typeid, true, 0, true, [2]);
        confsubmissions_delete_instance($this->instance->id);
        $this->assertSame(0, $DB->count_records('confsubmissions_typeaccess'));
    }
}
