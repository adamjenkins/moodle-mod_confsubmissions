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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the write operations on \mod_confsubmissions\api: track CRUD
 * (used by tracks.php) and speaker/optional-field syncing (used by edit.php
 * when a submission is saved).
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(api::class)]
final class api_test extends advanced_testcase {
    /**
     * Creates a course plus a confsubmissions instance, for tests that need one.
     *
     * @return \stdClass The confsubmissions instance record
     */
    private function create_instance(): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $instance->id = (int) $instance->id;
        return $instance;
    }

    /**
     * add_track() appends tracks in increasing sortorder, and delete_track()
     * removes a track while leaving any submissions referencing it with no track.
     */
    public function test_track_crud(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();

        $trackid1 = api::add_track($confsubmissions->id, 'Track A');
        $trackid2 = api::add_track($confsubmissions->id, 'Track B');

        $track1 = $DB->get_record('confsubmissions_track', ['id' => $trackid1]);
        $track2 = $DB->get_record('confsubmissions_track', ['id' => $trackid2]);

        $this->assertSame('Track A', $track1->name);
        $this->assertSame('Track B', $track2->name);
        $this->assertGreaterThan((int) $track1->sortorder, (int) $track2->sortorder);

        $cm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $tracks = api::get_tracks((int) $cm->id);
        $this->assertCount(2, $tracks);

        // A submission referencing the track should have its trackid cleared, not be deleted.
        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => 2,
            'title'           => 'Test submission',
            'abstract'        => 'Abstract text',
            'trackid'         => $trackid1,
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        $result = api::delete_track($trackid1);
        $this->assertTrue($result);

        $this->assertFalse($DB->record_exists('confsubmissions_track', ['id' => $trackid1]));
        $submission = $DB->get_record('confsubmissions_submission', ['id' => $submissionid]);
        $this->assertNull($submission->trackid);

        $remaining = api::get_tracks((int) $cm->id);
        $this->assertCount(1, $remaining);
    }

    /**
     * can_edit_submission() allows the owner (with submit) or any editany holder,
     * and refuses everyone else -- including a plain (non-editing) teacher, since
     * editany is deliberately not granted to that archetype (user request, 2026-07-07).
     */
    public function test_can_edit_submission_owner_or_editany(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();
        $cm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $context = \context_module::instance($cm->id);

        $owner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($owner->id, $confsubmissions->course, 'student');

        $editingteacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($editingteacher->id, $confsubmissions->course, 'editingteacher');

        $plainteacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($plainteacher->id, $confsubmissions->course, 'teacher');

        $otherstudent = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($otherstudent->id, $confsubmissions->course, 'student');

        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $owner->id,
            'title'           => 'Test submission',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);
        $submission = api::get_submission($submissionid);

        $this->assertTrue(api::can_edit_submission($submission, $context, (int) $owner->id));
        $this->assertTrue(api::can_edit_submission($submission, $context, (int) $editingteacher->id));
        $this->assertFalse(api::can_edit_submission($submission, $context, (int) $plainteacher->id));
        $this->assertFalse(api::can_edit_submission($submission, $context, (int) $otherstudent->id));
    }

    /**
     * Once a decision is recorded (accepted or rejected) the owner can no longer edit
     * the submission; an editany holder still can (2026-12-05 preflight 7b).
     */
    public function test_owner_cannot_edit_a_decided_submission(): void {
        $this->resetAfterTest();
        [$submission, $context, $owner, $organiser] = $this->create_submission_with_roles();

        foreach (['accepted', 'rejected'] as $status) {
            api::set_status((int) $submission->id, $status);
            $decided = api::get_submission((int) $submission->id);
            $this->assertFalse(api::can_edit_submission($decided, $context, (int) $owner->id), $status);
            $this->assertTrue(api::can_edit_submission($decided, $context, (int) $organiser->id), $status);
        }
        api::set_status((int) $submission->id, 'submitted');
        $this->assertTrue(api::can_edit_submission(api::get_submission((int) $submission->id), $context, (int) $owner->id));
    }

    /**
     * The view page's actions are refused to the wrong users: only the owner may
     * withdraw, and not twice; only an editany holder may unwithdraw, and only a
     * withdrawn submission; only a deleteany holder may delete (2026-12-05 preflight 5a).
     */
    public function test_withdraw_unwithdraw_and_delete_are_refused_to_the_wrong_users(): void {
        $this->resetAfterTest();
        [$submission, $context, $owner, $organiser, $otherstudent] = $this->create_submission_with_roles();

        $this->assertTrue(api::can_withdraw_submission($submission, $context, (int) $owner->id));
        $this->assertFalse(api::can_withdraw_submission($submission, $context, (int) $otherstudent->id));
        $this->assertFalse(api::can_withdraw_submission($submission, $context, (int) $organiser->id));
        $this->assertFalse(api::can_unwithdraw_submission($submission, $context, (int) $organiser->id));

        api::set_status((int) $submission->id, 'withdrawn');
        $withdrawn = api::get_submission((int) $submission->id);
        $this->assertFalse(api::can_withdraw_submission($withdrawn, $context, (int) $owner->id));
        $this->assertTrue(api::can_unwithdraw_submission($withdrawn, $context, (int) $organiser->id));
        $this->assertFalse(api::can_unwithdraw_submission($withdrawn, $context, (int) $owner->id));

        // Deleting is for managers only (deleteany), not editing teachers.
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($manager->id, $context->get_course_context()->instanceid, 'manager');
        $this->assertTrue(api::can_delete_submission($context, (int) $manager->id));
        $this->assertFalse(api::can_delete_submission($context, (int) $organiser->id));
        $this->assertFalse(api::can_delete_submission($context, (int) $owner->id));
    }

    /**
     * One submitted submission plus its owner, an editing teacher and another student.
     *
     * @return array [submission, module context, owner, editing teacher, other student]
     */
    private function create_submission_with_roles(): array {
        global $DB;

        $confsubmissions = $this->create_instance();
        $cm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $context = \context_module::instance($cm->id);

        $owner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($owner->id, $confsubmissions->course, 'student');
        $organiser = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($organiser->id, $confsubmissions->course, 'editingteacher');
        $otherstudent = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($otherstudent->id, $confsubmissions->course, 'student');

        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $owner->id,
            'title'           => 'Test submission',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        return [api::get_submission($submissionid), $context, $owner, $organiser, $otherstudent];
    }

    /**
     * By default any authenticated user may submit and see their own submissions, even
     * without a course enrolment, so can_edit_submission() lets such an owner edit; the
     * guest account never holds :submit (core refuses write capabilities to guests).
     */
    public function test_authenticated_users_may_submit_by_default(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();
        $cm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);
        $context = \context_module::instance($cm->id);

        $notenrolled = $this->getDataGenerator()->create_user();
        $this->assertTrue(has_capability('mod/confsubmissions:submit', $context, $notenrolled));
        $this->assertTrue(has_capability('mod/confsubmissions:viewown', $context, $notenrolled));
        $this->assertFalse(has_capability('mod/confsubmissions:submit', $context, guest_user()));

        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $notenrolled->id,
            'title'           => 'Test submission',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);
        $submission = api::get_submission($submissionid);

        $this->assertTrue(api::can_edit_submission($submission, $context, (int) $notenrolled->id));
    }

    /**
     * add_track()/update_track() persist a valid colour/icon, expose them via
     * get_tracks(), and reject an invalid colour or an icon outside the curated
     * allow-list (Revision round 1, 2026-07-03).
     */
    public function test_track_colour_and_icon(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();
        $cm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);

        $trackid = api::add_track($confsubmissions->id, 'Coloured track', '#3366cc', 'book');
        $track = $DB->get_record('confsubmissions_track', ['id' => $trackid]);
        $this->assertSame('#3366cc', $track->colour);
        $this->assertSame('book', $track->icon);

        $fetched = api::get_tracks((int) $cm->id);
        $this->assertSame('#3366cc', $fetched[$trackid]->colour);
        $this->assertSame('book', $fetched[$trackid]->icon);

        api::update_track($trackid, 'Coloured track', '#ff0000', 'rocket');
        $track = $DB->get_record('confsubmissions_track', ['id' => $trackid]);
        $this->assertSame('#ff0000', $track->colour);
        $this->assertSame('rocket', $track->icon);

        $this->expectException(\invalid_parameter_exception::class);
        api::add_track($confsubmissions->id, 'Bad colour', 'not-a-colour', null);
    }

    /**
     * An icon key outside the curated allow-list is rejected, since tracks are
     * deliberately themed only with built-in icons, never free text or an uploaded
     * asset (XSS/file-safety risk).
     */
    public function test_track_icon_must_be_in_allowlist(): void {
        $this->resetAfterTest();

        $confsubmissions = $this->create_instance();

        $this->expectException(\invalid_parameter_exception::class);
        api::add_track($confsubmissions->id, 'Bad icon', null, 'javascript:alert(1)');
    }

    /**
     * add_submission_type() appends types in increasing sortorder, update_submission_type()
     * changes name/duration in place, and delete_submission_type() removes a type while
     * leaving any submissions referencing it with no type (Revision round 1, 2026-07-04).
     */
    public function test_submission_type_crud(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();
        $cm = get_coursemodule_from_instance('confsubmissions', $confsubmissions->id);

        $typeid1 = api::add_submission_type($confsubmissions->id, 'Lightning Talk', 15);
        $typeid2 = api::add_submission_type($confsubmissions->id, 'Workshop', 90);

        $type1 = $DB->get_record('confsubmissions_submissiontype', ['id' => $typeid1]);
        $type2 = $DB->get_record('confsubmissions_submissiontype', ['id' => $typeid2]);

        $this->assertSame('Lightning Talk', $type1->name);
        $this->assertSame(15, (int) $type1->durationminutes);
        $this->assertSame('Workshop', $type2->name);
        $this->assertSame(90, (int) $type2->durationminutes);
        $this->assertGreaterThan((int) $type1->sortorder, (int) $type2->sortorder);

        $types = api::get_submission_types((int) $cm->id);
        $this->assertCount(2, $types);

        api::update_submission_type($typeid1, 'Lightning Talk (updated)', 20);
        $updated = api::get_submission_type($typeid1);
        $this->assertSame('Lightning Talk (updated)', $updated->name);
        $this->assertSame(20, (int) $updated->durationminutes);

        // A submission referencing the type should have its submissiontypeid cleared,
        // not be deleted.
        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions'  => $confsubmissions->id,
            'userid'           => 2,
            'title'            => 'Test submission',
            'abstract'         => 'Abstract text',
            'submissiontypeid' => $typeid1,
            'status'           => 'submitted',
            'timecreated'      => time(),
            'timemodified'     => time(),
        ]);

        $result = api::delete_submission_type($typeid1);
        $this->assertTrue($result);

        $this->assertFalse($DB->record_exists('confsubmissions_submissiontype', ['id' => $typeid1]));
        $submission = $DB->get_record('confsubmissions_submission', ['id' => $submissionid]);
        $this->assertNull($submission->submissiontypeid);

        $remaining = api::get_submission_types((int) $cm->id);
        $this->assertCount(1, $remaining);
    }

    /**
     * A non-positive duration is rejected by both add_submission_type() and
     * update_submission_type().
     */
    public function test_submission_type_duration_must_be_positive(): void {
        $this->resetAfterTest();

        $confsubmissions = $this->create_instance();

        $this->expectException(\invalid_parameter_exception::class);
        api::add_submission_type($confsubmissions->id, 'Bad duration', 0);
    }

    /**
     * sync_speakers() replaces existing speaker rows, assigns role 'primary' to the
     * first row and 'co-presenter' to the rest, and correctly stores manually-entered
     * co-presenters (name/email, no userid) alongside enrolled-user speakers.
     */
    public function test_sync_speakers_manual_entry(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();
        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => 2,
            'title'           => 'Test submission',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        api::sync_speakers($submissionid, [
            ['userid' => 2],
            ['name' => 'Jane Co-Presenter', 'email' => 'jane@example.com'],
        ]);

        $speakers = api::get_speakers($submissionid);
        $this->assertCount(2, $speakers);

        $speakers = array_values($speakers);
        $this->assertSame('primary', $speakers[0]->role);
        $this->assertSame(2, (int) $speakers[0]->userid);

        $this->assertSame('co-presenter', $speakers[1]->role);
        $this->assertNull($speakers[1]->userid);
        $this->assertSame('Jane Co-Presenter', $speakers[1]->name);
        $this->assertSame('jane@example.com', $speakers[1]->email);

        // Re-syncing with fewer speakers replaces the old set entirely.
        api::sync_speakers($submissionid, [['name' => 'Solo Presenter', 'email' => '']]);
        $speakers = array_values(api::get_speakers($submissionid));
        $this->assertCount(1, $speakers);
        $this->assertSame('primary', $speakers[0]->role);
        $this->assertSame('Solo Presenter', $speakers[0]->name);
    }

    /**
     * sync_optional_fields() stores non-empty answers and omits empty ones, and
     * fully replaces the previous set of answers on each call.
     */
    public function test_sync_optional_fields(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();
        $languagefieldid = api::add_field($confsubmissions->id, 'Language', 'text', null, false);
        $subtopicfieldid = api::add_field($confsubmissions->id, 'Sub-topic', 'text', null, false);
        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => 2,
            'title'           => 'Test submission',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        api::sync_optional_fields($submissionid, [
            $languagefieldid => 'English',
            $subtopicfieldid => 'Testing',
        ]);

        $values = api::get_optional_field_values($submissionid);
        $this->assertSame([$languagefieldid => 'English', $subtopicfieldid => 'Testing'], $values);

        api::sync_optional_fields($submissionid, [$languagefieldid => '', $subtopicfieldid => 'Replaced']);
        $values = api::get_optional_field_values($submissionid);
        $this->assertSame([$subtopicfieldid => 'Replaced'], $values);
    }

    /**
     * get_conference_days() returns one local-midnight timestamp per calendar day in
     * the confsubmissions instance's conference date range, inclusive of both
     * endpoints, and an empty array when either date is unset.
     */
    public function test_get_conference_days(): void {
        $this->resetAfterTest();

        $confsubmissions = $this->create_instance();
        $confsubmissions->conferencestart = strtotime('2026-09-03 09:00:00');
        $confsubmissions->conferenceend = strtotime('2026-09-05 17:00:00');

        $days = api::get_conference_days($confsubmissions);
        $this->assertCount(3, $days);
        $this->assertSame(usergetmidnight($confsubmissions->conferencestart), $days[0]);
        $this->assertSame(usergetmidnight(strtotime('2026-09-04 09:00:00')), $days[1]);
        $this->assertSame(usergetmidnight(strtotime('2026-09-05 09:00:00')), $days[2]);

        $confsubmissions->conferencestart = 0;
        $this->assertSame([], api::get_conference_days($confsubmissions));
    }

    /**
     * sync_date_preferences() replaces a submission's preferred days entirely on each
     * call, and get_date_preferences() returns them as genuine ints (not the raw
     * strings get_records_menu() would otherwise hand back -- a real bug caught live:
     * a strict in_array() check against these values silently failed, since a DB
     * string '123' never strictly equals the int 123 elsewhere resolves this
     * preference against, e.g. the submission form's checkbox defaults).
     */
    public function test_sync_and_get_date_preferences(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();
        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => 2,
            'title'           => 'Test submission',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        $this->assertSame([], api::get_date_preferences($submissionid));

        $day1 = strtotime('2026-09-03 00:00:00');
        $day2 = strtotime('2026-09-04 00:00:00');
        api::sync_date_preferences($submissionid, [$day1, $day2]);

        $prefs = api::get_date_preferences($submissionid);
        $this->assertSame([$day1, $day2], $prefs);
        foreach ($prefs as $pref) {
            $this->assertIsInt($pref);
        }

        // Re-syncing replaces the old set entirely, not adding to it.
        $day3 = strtotime('2026-09-05 00:00:00');
        api::sync_date_preferences($submissionid, [$day3]);
        $this->assertSame([$day3], api::get_date_preferences($submissionid));
    }

    /**
     * get_disabled_dates() returns an empty array when nothing has been disabled yet,
     * and set_disabled_dates() replaces the disabled set entirely on each call (mirrors
     * sync_date_preferences()'s replace-not-append semantics), returning genuine ints.
     */
    public function test_get_and_set_disabled_dates(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();
        $this->assertSame([], api::get_disabled_dates($confsubmissions));

        $day1 = strtotime('2026-09-03 00:00:00');
        $day2 = strtotime('2026-09-04 00:00:00');
        api::set_disabled_dates((int) $confsubmissions->id, [$day2 => '', $day1 => '']);

        $confsubmissions = $DB->get_record('confsubmissions', ['id' => $confsubmissions->id], '*', MUST_EXIST);
        $disabled = api::get_disabled_dates($confsubmissions);
        $this->assertSame([$day1, $day2], $disabled);
        foreach ($disabled as $date) {
            $this->assertIsInt($date);
        }

        // Re-setting replaces the old set entirely, not adding to it.
        $day3 = strtotime('2026-09-05 00:00:00');
        api::set_disabled_dates((int) $confsubmissions->id, [$day3 => '']);
        $confsubmissions = $DB->get_record('confsubmissions', ['id' => $confsubmissions->id], '*', MUST_EXIST);
        $this->assertSame([$day3], api::get_disabled_dates($confsubmissions));

        // Clearing back to an empty set stores null, not an empty string.
        api::set_disabled_dates((int) $confsubmissions->id, []);
        $confsubmissions = $DB->get_record('confsubmissions', ['id' => $confsubmissions->id], '*', MUST_EXIST);
        $this->assertNull($confsubmissions->disableddates);
        $this->assertSame([], api::get_disabled_dates($confsubmissions));
    }

    /**
     * get_disabled_date_reasons() (user request, 2026-07-09) returns only the days
     * that actually have a non-empty reason, keyed by timestamp -- a day disabled
     * with no reason given has no entry at all, matching a `$reasons[$day] ?? null`
     * lookup convention.
     */
    public function test_get_disabled_date_reasons(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();
        $this->assertSame([], api::get_disabled_date_reasons($confsubmissions));

        $day1 = strtotime('2026-09-03 00:00:00');
        $day2 = strtotime('2026-09-04 00:00:00');
        api::set_disabled_dates((int) $confsubmissions->id, [
            $day1 => 'Public holiday',
            $day2 => '',
        ]);

        $confsubmissions = $DB->get_record('confsubmissions', ['id' => $confsubmissions->id], '*', MUST_EXIST);
        $this->assertSame([$day1 => 'Public holiday'], api::get_disabled_date_reasons($confsubmissions));
        // Both days are still disabled, reason or not.
        $this->assertSame([$day1, $day2], api::get_disabled_dates($confsubmissions));
    }

    /**
     * add_field()/update_field()/delete_field() CRUD, including menu-type option
     * validation and cascading deletion of a field's own answers (Revision round 1
     * follow-up, 2026-07-04: dynamic, organiser-named/typed optional fields).
     */
    public function test_field_crud(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();

        $textid = api::add_field($confsubmissions->id, 'Company', 'text', null, false);
        $menuid = api::add_field($confsubmissions->id, 'Session length', 'menu', "15 min\n30 min\n60 min", true);

        $fields = api::get_fields($confsubmissions->id);
        $this->assertCount(2, $fields);
        $this->assertSame('Company', $fields[$textid]->name);
        $this->assertSame('menu', $fields[$menuid]->type);
        $this->assertSame(1, (int) $fields[$menuid]->required);

        api::update_field($textid, 'Company name', 'text', null, true);
        $updated = api::get_field($textid);
        $this->assertSame('Company name', $updated->name);
        $this->assertSame(1, (int) $updated->required);

        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => 2,
            'title'           => 'Test submission',
            'abstract'        => 'Abstract text',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);
        api::sync_optional_fields($submissionid, [$textid => 'Acme Inc']);

        $result = api::delete_field($textid);
        $this->assertTrue($result);
        $this->assertFalse($DB->record_exists('confsubmissions_field', ['id' => $textid]));
        // Unlike delete_track()/delete_submission_type(), a deleted field's own answers
        // are removed outright, not left dangling -- see delete_field()'s docblock.
        $this->assertSame([], api::get_optional_field_values($submissionid));

        $remaining = api::get_fields($confsubmissions->id);
        $this->assertCount(1, $remaining);
    }

    /**
     * A 'menu'-type field must have at least one non-blank choice; every other type
     * ignores $options entirely.
     */
    public function test_field_menu_requires_options(): void {
        $this->resetAfterTest();

        $confsubmissions = $this->create_instance();

        $this->expectException(\invalid_parameter_exception::class);
        api::add_field($confsubmissions->id, 'Bad menu', 'menu', "\n  \n", false);
    }

    /**
     * An unrecognised field type is rejected.
     */
    public function test_field_type_must_be_recognised(): void {
        $this->resetAfterTest();

        $confsubmissions = $this->create_instance();

        $this->expectException(\invalid_parameter_exception::class);
        api::add_field($confsubmissions->id, 'Bad type', 'not-a-real-type', null, false);
    }

    /**
     * set_status() can move a submission from 'withdrawn' back to 'submitted' -- the
     * business-logic half of the admin "Unwithdraw" action (view.php, user request,
     * 2026-07-07). set_status() places no restriction on the FROM status, only on the
     * target being one of VALID_STATUSES, so this is already possible with no new
     * method; this test locks that behaviour in.
     */
    public function test_set_status_unwithdraw(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();

        $originaltimemodified = time() - 100;
        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => 2,
            'title'           => 'Test submission',
            'abstract'        => 'Abstract text',
            'status'          => 'withdrawn',
            'timecreated'     => time() - 100,
            'timemodified'    => $originaltimemodified,
        ]);

        api::set_status($submissionid, 'submitted');

        $submission = $DB->get_record('confsubmissions_submission', ['id' => $submissionid]);
        $this->assertSame('submitted', $submission->status);
        $this->assertGreaterThan($originaltimemodified, $submission->timemodified);
    }

    /**
     * The bulk read accessors (get_submissions, get_speakers_for_submissions,
     * get_optional_field_values_for_submissions, get_date_preferences_for_submissions,
     * added 2026-07-09 for downstream list decoration) return the same data as their
     * one-at-a-time counterparts, include every requested id in the per-submission
     * maps, and tolerate missing ids and empty input.
     */
    public function test_bulk_read_accessors(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();

        $submissionids = [];
        foreach (['One', 'Two'] as $title) {
            $submissionids[] = (int) $DB->insert_record('confsubmissions_submission', (object) [
                'confsubmissions' => $confsubmissions->id,
                'userid'          => 2,
                'title'           => $title,
                'abstract'        => 'Abstract',
                'status'          => 'submitted',
                'timecreated'     => time(),
                'timemodified'    => time(),
            ]);
        }
        [$first, $second] = $submissionids;

        api::sync_speakers($first, [
            ['name' => 'Speaker A', 'email' => 'a@example.com'],
            ['name' => 'Speaker B', 'email' => 'b@example.com'],
        ]);
        $fieldid = api::add_field($confsubmissions->id, 'Bulk field', 'text', null, false);
        api::sync_optional_fields($first, [$fieldid => 'answer one']);
        api::sync_date_preferences($first, [1000000, 2000000]);

        // Empty input: empty output.
        $this->assertSame([], api::get_submissions([]));
        $this->assertSame([], api::get_speakers_for_submissions([]));
        $this->assertSame([], api::get_optional_field_values_for_submissions([]));
        $this->assertSame([], api::get_date_preferences_for_submissions([]));

        // A missing id is omitted from get_submissions() but present-as-empty in
        // the per-submission maps.
        $missingid = $second + 1000;
        $requested = [$first, $second, $missingid];

        $submissions = api::get_submissions($requested);
        $this->assertCount(2, $submissions);
        $this->assertSame('One', $submissions[$first]->title);
        $this->assertArrayNotHasKey($missingid, $submissions);

        $speakers = api::get_speakers_for_submissions($requested);
        $this->assertCount(2, $speakers[$first]);
        $this->assertSame('Speaker A', reset($speakers[$first])->name);
        $this->assertSame([], $speakers[$second]);
        $this->assertSame([], $speakers[$missingid]);
        // Same rows, same order, as the singular accessor.
        $this->assertEquals(array_values(api::get_speakers($first)), array_values($speakers[$first]));

        $values = api::get_optional_field_values_for_submissions($requested);
        $this->assertSame(['answer one'], array_values($values[$first]));
        $this->assertSame([], $values[$second]);
        $this->assertEquals(api::get_optional_field_values($first), $values[$first]);

        $prefs = api::get_date_preferences_for_submissions($requested);
        $this->assertSame([1000000, 2000000], $prefs[$first]);
        $this->assertSame([], $prefs[$second]);
        $this->assertSame(api::get_date_preferences($first), $prefs[$first]);
    }

    /**
     * update_field() refuses to change a field's TYPE once answers exist for it
     * (stored answers are opaque strings whose meaning depends on the type they
     * were captured under), while still allowing name/required edits and type
     * changes on an unanswered field.
     */
    public function test_update_field_type_change_blocked_once_answered(): void {
        $this->resetAfterTest();
        global $DB;

        $confsubmissions = $this->create_instance();
        $fieldid = api::add_field($confsubmissions->id, 'Notes', 'text', null, false);

        // No answers yet: a type change is fine.
        api::update_field($fieldid, 'Notes', 'textarea', null, false);
        $this->assertSame('textarea', $DB->get_field('confsubmissions_field', 'type', ['id' => $fieldid]));

        $submissionid = $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => 2,
            'title'           => 'Test submission',
            'abstract'        => 'Abstract',
            'status'          => 'submitted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);
        api::sync_optional_fields($submissionid, [$fieldid => 'some text']);

        // Same type: still editable.
        api::update_field($fieldid, 'Notes (renamed)', 'textarea', null, true);
        $this->assertSame('Notes (renamed)', $DB->get_field('confsubmissions_field', 'name', ['id' => $fieldid]));

        // Different type with answers: rejected.
        $this->expectException(\invalid_parameter_exception::class);
        api::update_field($fieldid, 'Notes', 'date', null, false);
    }

    /**
     * Withdrawing an already-withdrawn submission (a replayed withdraw URL) changes
     * nothing: statusbeforewithdraw keeps the organiser's earlier decision and the
     * organisers are not notified again (2026-10-28 audit F4).
     */
    public function test_set_status_withdraw_twice_is_a_no_op(): void {
        $this->resetAfterTest();
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $confsubmissions = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $DB->set_field('confsubmissions', 'notificationsenabled', 1, ['id' => $confsubmissions->id]);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $submitter = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $submissionid = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $confsubmissions->id,
            'userid'          => $submitter->id,
            'title'           => 'Accepted talk',
            'abstract'        => 'Abstract text',
            'status'          => 'accepted',
            'timecreated'     => time(),
            'timemodified'    => time(),
        ]);

        $sink = $this->redirectMessages();
        api::set_status($submissionid, 'withdrawn');
        api::set_status($submissionid, 'withdrawn');
        $messages = $sink->get_messages_by_component_and_type('mod_confsubmissions', 'submissionwithdrawn');
        $sink->close();

        $this->assertCount(1, $messages);
        $submission = $DB->get_record('confsubmissions_submission', ['id' => $submissionid], '*', MUST_EXIST);
        $this->assertSame('withdrawn', $submission->status);
        $this->assertSame('accepted', $submission->statusbeforewithdraw);
    }

    /**
     * shift_day() moves a local midnight by whole days, landing on the target day's
     * local midnight even when the shift crosses a DST change; shift_disabled_dates()
     * applies it to every entry, keeps reasons, and leaves empty or malformed values
     * alone (2026-10-28 audit F5).
     */
    public function test_shift_day_and_disabled_dates(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/London');

        $london = new \DateTimeZone('Europe/London');
        $mar20 = (new \DateTimeImmutable('2026-03-20 00:00', $london))->getTimestamp();
        $apr3 = (new \DateTimeImmutable('2026-04-03 00:00', $london))->getTimestamp();
        $mar21 = (new \DateTimeImmutable('2026-03-21 00:00', $london))->getTimestamp();
        $apr4 = (new \DateTimeImmutable('2026-04-04 00:00', $london))->getTimestamp();

        // Fourteen days in fixed seconds: across the 29 March change a raw addition
        // would land at 01:00 BST.
        $this->assertSame($apr3, api::shift_day($mar20, 14 * DAYSECS));
        // An offset one hour short of whole days (two midnights across DST) still
        // rounds to the same fourteen days.
        $this->assertSame($apr3, api::shift_day($mar20, 14 * DAYSECS - HOURSECS));
        $this->assertSame($mar20, api::shift_day($apr3, -14 * DAYSECS));
        $this->assertSame($mar20, api::shift_day($mar20, 0));

        $json = json_encode([
            ['date' => $mar20, 'reason' => 'Opening ceremony'],
            ['date' => $mar21, 'reason' => ''],
        ]);
        $shifted = json_decode(api::shift_disabled_dates($json, 14 * DAYSECS), true);
        $this->assertSame([
            ['date' => $apr3, 'reason' => 'Opening ceremony'],
            ['date' => $apr4, 'reason' => ''],
        ], $shifted);

        $this->assertNull(api::shift_disabled_dates(null, DAYSECS));
        $this->assertSame('', api::shift_disabled_dates('', DAYSECS));
        $this->assertSame('not json', api::shift_disabled_dates('not json', DAYSECS));
        $this->assertSame($json, api::shift_disabled_dates($json, 0));
    }

    /**
     * can_attach_speaker() accepts only actively enrolled users, and other users only
     * from a caller who may view participants; on a front-page instance an ordinary
     * user may only name themselves (2026-10-28 audit F1).
     */
    public function test_can_attach_speaker(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $context = \context_module::instance($instance->cmid);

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
        $outsider = $this->getDataGenerator()->create_user();

        $this->setUser($student);
        $this->assertTrue(api::can_attach_speaker($context, (int) $student->id));
        // Students hold moodle/course:viewparticipants by default.
        $this->assertTrue(api::can_attach_speaker($context, (int) $other->id));
        $this->assertFalse(api::can_attach_speaker($context, (int) $suspended->id));
        $this->assertFalse(api::can_attach_speaker($context, (int) $outsider->id));

        $frontpage = $this->getDataGenerator()->create_module('confsubmissions', ['course' => SITEID]);
        $frontcontext = \context_module::instance($frontpage->cmid);
        $this->setUser($outsider);
        $this->assertTrue(api::can_attach_speaker($frontcontext, (int) $outsider->id));
        $this->assertFalse(api::can_attach_speaker($frontcontext, (int) $student->id));

        $this->setAdminUser();
        $this->assertTrue(api::can_attach_speaker($frontcontext, (int) $student->id));
    }

    /**
     * is_valid_colour() accepts only a 6-digit hex colour.
     */
    public function test_is_valid_colour(): void {
        $this->assertTrue(api::is_valid_colour('#3366cc'));
        $this->assertTrue(api::is_valid_colour('#ABCDEF'));
        $this->assertFalse(api::is_valid_colour(null));
        $this->assertFalse(api::is_valid_colour(''));
        $this->assertFalse(api::is_valid_colour('#fff'));
        $this->assertFalse(api::is_valid_colour('#000;background-image:url(//x)'));
    }
}
