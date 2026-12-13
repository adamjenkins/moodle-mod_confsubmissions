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

namespace mod_confsubmissions\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The privacy provider and user overrides of the dates: a user with only an override has
 * data in the activity; it is exported and deleted; group overrides are left alone.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class override_provider_test extends provider_testcase {
    /** @var \stdClass The activity. */
    private \stdClass $instance;

    /** @var \context_module Its context. */
    private \context_module $context;

    /** @var \stdClass A user with an override and nothing else. */
    private \stdClass $alice;

    /** @var \stdClass Another user with an override. */
    private \stdClass $bob;

    /** @var int The closing date of Alice's override. */
    private int $aliceclose;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['summary' => '']);
        $this->instance = $gen->create_module('confsubmissions', ['course' => $course->id, 'timeclose' => time()]);
        $this->context = \context_module::instance((int) $this->instance->cmid);
        $this->alice = $gen->create_and_enrol($course, 'student');
        $this->bob = $gen->create_and_enrol($course, 'student');
        $group = $gen->create_group(['courseid' => $course->id]);

        $plugin = $gen->get_plugin_generator('mod_confsubmissions');
        $this->aliceclose = time() + DAYSECS;
        $plugin->create_override([
            'confsubmissionsid' => $this->instance->id,
            'userid' => $this->alice->id,
            'timeclose' => $this->aliceclose,
        ]);
        $plugin->create_override(['confsubmissionsid' => $this->instance->id, 'userid' => $this->bob->id, 'timeopen' => 0]);
        $plugin->create_override(['confsubmissionsid' => $this->instance->id, 'groupid' => $group->id, 'timeclose' => 0]);
    }

    /**
     * The override table is declared.
     */
    public function test_metadata_declares_overrides(): void {
        $tables = [];
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('mod_confsubmissions'));
        foreach ($collection->get_collection() as $item) {
            $tables[] = $item->get_name();
        }
        $this->assertContains('confsubmissions_override', $tables);
    }

    /**
     * A user whose only data is an override is found by context and by user list.
     */
    public function test_override_alone_is_found(): void {
        $this->assertContains(
            (int) $this->context->id,
            array_map('intval', provider::get_contexts_for_userid((int) $this->alice->id)->get_contextids())
        );

        $userlist = new userlist($this->context, 'mod_confsubmissions');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
            [(int) $this->alice->id, (int) $this->bob->id],
            array_map('intval', $userlist->get_userids())
        );
    }

    /**
     * The export carries the user's own override dates.
     */
    public function test_export_carries_the_override(): void {
        $this->export_context_data_for_user((int) $this->alice->id, $this->context, 'mod_confsubmissions');
        $data = writer::with_context($this->context)->get_data(['override']);
        $this->assertSame(
            \core_privacy\local\request\transform::datetime($this->aliceclose),
            $data->timeclose
        );
        $this->assertObjectNotHasProperty('timeopen', $data);
    }

    /**
     * Deleting one user's data removes their override (and its calendar event) only.
     */
    public function test_delete_for_user_removes_their_override(): void {
        global $DB;
        provider::delete_data_for_user(new approved_contextlist($this->alice, 'mod_confsubmissions', [$this->context->id]));
        $this->assertFalse($DB->record_exists('confsubmissions_override', ['userid' => $this->alice->id]));
        $this->assertFalse($DB->record_exists('event', ['modulename' => 'confsubmissions', 'userid' => $this->alice->id]));
        $this->assertTrue($DB->record_exists('confsubmissions_override', ['userid' => $this->bob->id]));
    }

    /**
     * Deleting a list of users removes theirs; deleting everyone keeps group overrides.
     */
    public function test_delete_for_users_and_all_users(): void {
        global $DB;
        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_confsubmissions', [(int) $this->bob->id]));
        $this->assertFalse($DB->record_exists('confsubmissions_override', ['userid' => $this->bob->id]));
        $this->assertTrue($DB->record_exists('confsubmissions_override', ['userid' => $this->alice->id]));

        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertFalse($DB->record_exists_select('confsubmissions_override', 'userid IS NOT NULL'));
        $this->assertTrue($DB->record_exists_select('confsubmissions_override', 'groupid IS NOT NULL'));
    }
}
