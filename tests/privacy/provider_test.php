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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use mod_confsubmissions\api;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Behavioural tests for the mod_confsubmissions privacy provider, run against
 * generated rows (2026-10-28 audit F7): a submitter's own submission with its
 * speakers, field answers and preferred days, and a co-speaker on someone else's
 * submission.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The confsubmissions instance. */
    private \stdClass $instance;

    /** @var \context_module The instance's module context. */
    private \context_module $context;

    /** @var \stdClass The user who owns the submission. */
    private \stdClass $submitter;

    /** @var \stdClass A user attached as co-speaker on the submitter's submission. */
    private \stdClass $cospeaker;

    /** @var \stdClass An enrolled user with no data. */
    private \stdClass $bystander;

    /** @var int The submitter's submission id. */
    private int $submissionid;

    /**
     * Creates a course with one instance, a track, a submission type, a field and one
     * submission owned by $submitter with $cospeaker attached as co-speaker.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['summary' => '']);
        $this->instance = $generator->create_module('confsubmissions', [
            'course'              => $this->course->id,
            'conferencestart'     => strtotime('2026-09-03 09:00:00'),
            'conferenceend'       => strtotime('2026-09-04 17:00:00'),
            'offerpreferreddates' => 1,
        ]);
        $this->context = \context_module::instance($this->instance->cmid);

        $this->submitter = $generator->create_and_enrol($this->course, 'student');
        $this->cospeaker = $generator->create_and_enrol($this->course, 'student');
        $this->bystander = $generator->create_and_enrol($this->course, 'student');

        $trackid = api::add_track((int) $this->instance->id, 'Security');
        $typeid = api::add_submission_type((int) $this->instance->id, 'Lightning talk', 15);
        $fieldid = api::add_field((int) $this->instance->id, 'Equipment needed', 'text', null, false);

        $this->submissionid = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions'  => $this->instance->id,
            'userid'           => $this->submitter->id,
            'title'            => 'My talk',
            'abstract'         => 'My abstract',
            'trackid'          => $trackid,
            'submissiontypeid' => $typeid,
            'status'           => 'submitted',
            'timecreated'      => time(),
            'timemodified'     => time(),
        ]);
        api::sync_speakers($this->submissionid, [
            ['userid' => $this->submitter->id],
            ['userid' => $this->cospeaker->id],
            ['name' => 'External Guest', 'email' => 'guest@example.com'],
        ]);
        api::sync_optional_fields($this->submissionid, [$fieldid => 'A projector']);
        api::sync_date_preferences($this->submissionid, [usergetmidnight(strtotime('2026-09-03 09:00:00'))]);
    }

    /**
     * Every personal-data table is declared in the metadata.
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('mod_confsubmissions'))->get_collection();
        $tables = array_map(fn($item) => $item->get_name(), $items);
        foreach (
            ['confsubmissions_submission', 'confsubmissions_speaker', 'confsubmissions_fieldval',
                'confsubmissions_datepref', 'confsubmissions_typeaccess'] as $table
        ) {
            $this->assertContains($table, $tables);
        }
        $this->assertContains('core_message', $tables);
    }

    /**
     * A user a type is restricted to has data here; deleting it leaves the type restricted.
     */
    public function test_type_access(): void {
        global $DB;

        $type = $DB->get_record('confsubmissions_submissiontype', ['confsubmissions' => $this->instance->id]);
        $userid = (int) $this->bystander->id;
        \mod_confsubmissions\local\typeaccess::save((int) $type->id, true, 0, true, [$userid]);

        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid($userid)->get_contextids());
        $userlist = new \core_privacy\local\request\userlist($this->context, 'mod_confsubmissions');
        provider::get_users_in_context($userlist);
        $this->assertContains($userid, array_map('intval', $userlist->get_userids()));

        $contexts = new \core_privacy\local\request\approved_contextlist(
            $this->bystander,
            'mod_confsubmissions',
            [$this->context->id]
        );
        provider::export_user_data($contexts);
        $data = writer::with_context($this->context)->get_data(['submissiontypes']);
        $this->assertSame(['Lightning talk'], $data->submissiontypes);

        provider::delete_data_for_user($contexts);
        $this->assertSame(0, $DB->count_records('confsubmissions_typeaccess'));
        $this->assertEquals(1, $DB->get_field('confsubmissions_submissiontype', 'restricted', ['id' => $type->id]));

        \mod_confsubmissions\local\typeaccess::save((int) $type->id, true, 0, true, [$userid]);
        provider::delete_data_for_users(new \core_privacy\local\request\approved_userlist(
            $this->context,
            'mod_confsubmissions',
            [$userid]
        ));
        $this->assertSame(0, $DB->count_records('confsubmissions_typeaccess'));

        \mod_confsubmissions\local\typeaccess::save((int) $type->id, true, 0, true, [$userid]);
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertSame(0, $DB->count_records('confsubmissions_typeaccess'));
    }

    /**
     * Both the owner and a co-speaker have data in the module context; a user with
     * none does not.
     */
    public function test_get_contexts_for_userid(): void {
        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid((int) $this->submitter->id)->get_contextids());
        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid((int) $this->cospeaker->id)->get_contextids());
        $this->assertEmpty(provider::get_contexts_for_userid((int) $this->bystander->id)->get_contextids());
    }

    /**
     * get_users_in_context() lists the owner and the co-speaker only.
     */
    public function test_get_users_in_context(): void {
        $userlist = new userlist($this->context, 'mod_confsubmissions');
        provider::get_users_in_context($userlist);
        $userids = $userlist->get_userids();
        sort($userids);
        $expected = [(int) $this->submitter->id, (int) $this->cospeaker->id];
        sort($expected);
        $this->assertSame($expected, array_map('intval', $userids));
    }

    /**
     * The owner's export carries the submission with its track, type, speakers, field
     * answers and preferred days; the co-speaker's export carries only their role on it.
     */
    public function test_export_user_data(): void {
        $this->export_context_data_for_user((int) $this->submitter->id, $this->context, 'mod_confsubmissions');
        $writer = writer::with_context($this->context);
        $this->assertTrue($writer->has_any_data());
        $data = $writer->get_data(['submission_' . $this->submissionid]);
        $this->assertSame('My talk', $data->title);
        $this->assertSame('submitted', $data->status);
        $this->assertSame('Security', $data->track);
        $this->assertSame('Lightning talk', $data->submissiontype);
        $this->assertCount(3, $data->speakers);
        $this->assertSame('A projector', $data->fields[0]->value);
        $this->assertCount(1, $data->preferreddates);

        writer::reset();
        $this->export_context_data_for_user((int) $this->cospeaker->id, $this->context, 'mod_confsubmissions');
        $writer = writer::with_context($this->context);
        $data = $writer->get_data(['speaker_on_submission_' . $this->submissionid]);
        $this->assertSame('My talk', $data->submissiontitle);
        $this->assertEmpty($writer->get_data(['submission_' . $this->submissionid]));
    }

    /**
     * Deleting the co-speaker removes only their speaker row; deleting the owner
     * removes the submission and everything attached to it.
     */
    public function test_delete_data_for_user(): void {
        global $DB;

        provider::delete_data_for_user(new approved_contextlist($this->cospeaker, 'mod_confsubmissions', [$this->context->id]));
        $this->assertTrue($DB->record_exists('confsubmissions_submission', ['id' => $this->submissionid]));
        $this->assertFalse($DB->record_exists('confsubmissions_speaker', ['userid' => $this->cospeaker->id]));
        $this->assertSame(2, $DB->count_records('confsubmissions_speaker', ['submissionid' => $this->submissionid]));

        provider::delete_data_for_user(new approved_contextlist($this->submitter, 'mod_confsubmissions', [$this->context->id]));
        $this->assertFalse($DB->record_exists('confsubmissions_submission', ['id' => $this->submissionid]));
        $this->assertSame(0, $DB->count_records('confsubmissions_speaker', ['submissionid' => $this->submissionid]));
        $this->assertSame(0, $DB->count_records('confsubmissions_fieldval', ['submissionid' => $this->submissionid]));
        $this->assertSame(0, $DB->count_records('confsubmissions_datepref', ['submissionid' => $this->submissionid]));
    }

    /**
     * delete_data_for_users() with only the co-speaker leaves the owner's submission;
     * with the owner it removes it.
     */
    public function test_delete_data_for_users(): void {
        global $DB;

        provider::delete_data_for_users(
            new approved_userlist($this->context, 'mod_confsubmissions', [(int) $this->cospeaker->id])
        );
        $this->assertTrue($DB->record_exists('confsubmissions_submission', ['id' => $this->submissionid]));
        $this->assertFalse($DB->record_exists('confsubmissions_speaker', ['userid' => $this->cospeaker->id]));

        provider::delete_data_for_users(
            new approved_userlist($this->context, 'mod_confsubmissions', [(int) $this->submitter->id])
        );
        $this->assertFalse($DB->record_exists('confsubmissions_submission', ['id' => $this->submissionid]));
        $this->assertSame(0, $DB->count_records('confsubmissions_fieldval', ['submissionid' => $this->submissionid]));
    }

    /**
     * delete_data_for_all_users_in_context() removes every submission and attached row
     * of that instance, and nothing of another instance.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;

        $other = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $this->course->id]);
        $otherid = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $other->id,
            'userid'          => $this->bystander->id,
            'title'           => 'Other talk',
            'abstract'        => '',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        provider::delete_data_for_all_users_in_context($this->context);

        $this->assertSame(0, $DB->count_records('confsubmissions_submission', ['confsubmissions' => $this->instance->id]));
        $this->assertSame(0, $DB->count_records('confsubmissions_speaker', ['submissionid' => $this->submissionid]));
        $this->assertTrue($DB->record_exists('confsubmissions_submission', ['id' => $otherid]));
    }
}
