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

namespace mod_confsubmissions\form;

use advanced_testcase;
use mod_confsubmissions\api;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for \mod_confsubmissions\form\submission_form: server-side title/abstract
 * limit enforcement (the authoritative check; the AMD live counter is UX-only),
 * in both character and word counting modes.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(submission_form::class)]
final class submission_form_test extends advanced_testcase {
    /**
     * Builds a submission_form instance for the given instance limits.
     *
     * @param \stdClass $confsubmissions The confsubmissions instance record (limits only matter)
     * @return submission_form
     */
    private function build_form(\stdClass $confsubmissions): submission_form {
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', array_merge(
            ['course' => $course->id],
            (array) $confsubmissions
        ));
        $cm = get_coursemodule_from_instance('confsubmissions', $instance->id);

        return new submission_form(null, [
            'cmid'            => $cm->id,
            'confsubmissions' => $instance,
            'speakers'        => [],
        ]);
    }

    /**
     * A minimal, otherwise-valid submitted-data array with one primary speaker row,
     * so speaker validation always passes and only the limit checks under test can fail.
     *
     * @param string $title
     * @param string $abstract
     * @return array
     */
    private function base_data(string $title, string $abstract): array {
        return [
            'title'          => $title,
            'abstract'       => $abstract,
            'trackid'        => 0,
            'speakerrepeats' => 1,
            'speakermanual'  => [0 => 1],
            'speakername'    => [0 => 'Primary Presenter'],
            'speakeremail'   => [0 => ''],
        ];
    }

    /**
     * A title within a full-width character limit passes; one over it fails, with the
     * error attached to the 'title' field. English letters do not count.
     */
    public function test_title_character_limit_enforced(): void {
        $this->resetAfterTest();

        $form = $this->build_form((object) ['titlemaxchars' => 10]);

        $errors = $form->validation($this->base_data('学会発表の題名', 'Abstract text'), []);
        $this->assertArrayNotHasKey('title', $errors);

        $errors = $form->validation($this->base_data('この題名は十文字よりも長すぎます', 'Abstract text'), []);
        $this->assertArrayHasKey('title', $errors);

        $errors = $form->validation($this->base_data('this title is far too long', 'Abstract text'), []);
        $this->assertArrayNotHasKey('title', $errors);
    }

    /**
     * A title within a word limit passes; one over it fails.
     */
    public function test_title_word_limit_enforced(): void {
        $this->resetAfterTest();

        $form = $this->build_form((object) ['titlemaxwords' => 3]);

        $errors = $form->validation($this->base_data('one two three', 'Abstract text'), []);
        $this->assertArrayNotHasKey('title', $errors);

        $errors = $form->validation($this->base_data('one two three four', 'Abstract text'), []);
        $this->assertArrayHasKey('title', $errors);
    }

    /**
     * A title can have BOTH a word limit and a character limit at once (user
     * request, 2026-07-09), enforced independently: violating either one fails,
     * and violating both at once still produces a single combined error.
     */
    public function test_title_word_and_character_limits_enforced_independently(): void {
        $this->resetAfterTest();

        $form = $this->build_form((object) ['titlemaxwords' => 5, 'titlemaxchars' => 100]);

        // Within both limits.
        $errors = $form->validation($this->base_data('one two three', 'Abstract text'), []);
        $this->assertArrayNotHasKey('title', $errors);

        // Exceeds only the word limit.
        $errors = $form->validation($this->base_data('one two three four five six', 'Abstract text'), []);
        $this->assertArrayHasKey('title', $errors);

        // Exceeds only the character limit: 150 full-width characters, no half-width words.
        $errors = $form->validation($this->base_data(str_repeat('語', 150), 'Abstract text'), []);
        $this->assertArrayHasKey('title', $errors);

        // Exceeds both at once -- still a single error, mentioning both.
        $errors = $form->validation($this->base_data(str_repeat('word 日本語の題名 ', 20), 'Abstract text'), []);
        $this->assertArrayHasKey('title', $errors);
        $this->assertStringContainsString('words', $errors['title']);
        $this->assertStringContainsString('characters', $errors['title']);
    }

    /**
     * An abstract within a full-width character limit passes; one over it fails, with
     * the error attached to the 'abstract' field; English text is not counted. A limit
     * of 0 means unlimited.
     */
    public function test_abstract_character_limit_enforced(): void {
        $this->resetAfterTest();

        $form = $this->build_form((object) ['abstractmaxchars' => 20]);

        $errors = $form->validation($this->base_data('Title', '短いアブストラクトです。'), []);
        $this->assertArrayNotHasKey('abstract', $errors);

        $errors = $form->validation($this->base_data('Title', str_repeat('長', 50)), []);
        $this->assertArrayHasKey('abstract', $errors);

        // Half-width English text never counts towards the full-width character limit.
        $errors = $form->validation($this->base_data('Title', str_repeat('An English sentence. ', 50)), []);
        $this->assertArrayNotHasKey('abstract', $errors);

        $unlimited = $this->build_form((object) ['abstractmaxchars' => 0]);
        $errors = $unlimited->validation($this->base_data('Title', str_repeat('長', 5000)), []);
        $this->assertArrayNotHasKey('abstract', $errors);
    }

    /**
     * An abstract within a word limit passes; one over it fails.
     */
    public function test_abstract_word_limit_enforced(): void {
        $this->resetAfterTest();

        $form = $this->build_form((object) ['abstractmaxwords' => 5]);

        $errors = $form->validation($this->base_data('Title', 'one two three four five'), []);
        $this->assertArrayNotHasKey('abstract', $errors);

        $errors = $form->validation($this->base_data('Title', 'one two three four five six'), []);
        $this->assertArrayHasKey('abstract', $errors);
    }

    /**
     * The reported case: with a word limit for English and a full-width character limit
     * for Japanese on the same abstract, an English abstract is held to the word limit
     * only and a Japanese one to the character limit only.
     */
    public function test_abstract_bilingual_limits_measure_their_own_script(): void {
        $this->resetAfterTest();

        $form = $this->build_form((object) ['abstractmaxwords' => 250, 'abstractmaxchars' => 600]);

        // 200 English words, about 1,300 letters: within the word limit, so it passes.
        $errors = $form->validation($this->base_data('Title', str_repeat('Conference abstract text here. ', 50)), []);
        $this->assertArrayNotHasKey('abstract', $errors);

        // 590 full-width characters: within the character limit and no English words.
        $errors = $form->validation($this->base_data('Title', str_repeat('本研究は、', 118)), []);
        $this->assertArrayNotHasKey('abstract', $errors);

        // 260 English words fail the word limit.
        $errors = $form->validation($this->base_data('Title', str_repeat('word ', 260)), []);
        $this->assertArrayHasKey('abstract', $errors);

        // 610 full-width characters fail the character limit.
        $errors = $form->validation($this->base_data('Title', str_repeat('研', 610)), []);
        $this->assertArrayHasKey('abstract', $errors);
    }

    /**
     * At least one speaker row is required; a submission with every row deleted fails
     * validation even when title/abstract are otherwise valid.
     */
    public function test_needs_at_least_one_speaker(): void {
        $this->resetAfterTest();

        $form = $this->build_form((object) ['titlemaxchars' => 0, 'abstractmaxchars' => 0]);

        $data = $this->base_data('Title', 'Abstract');
        $data['speakermanual'] = [];

        $errors = $form->validation($data, []);
        $this->assertArrayHasKey('speakersheader', $errors);
    }

    /**
     * A speakeruserid naming a user who is NOT enrolled in the submission's course is
     * rejected, even though it passes PARAM_INT typing (regression test: this used to
     * be trusted unchecked, allowing an arbitrary site user's identity to be attached
     * to a submission via a crafted POST).
     */
    public function test_speaker_userid_must_be_enrolled(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', [
            'course'      => $course->id,
            'titlemaxchars'  => 0,
            'abstractmaxchars' => 0,
        ]);
        $cm = get_coursemodule_from_instance('confsubmissions', $instance->id);

        $enrolled = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $notenrolled = $this->getDataGenerator()->create_user();
        // Speakers other than the current user are checked against the participant
        // list the current user may see (api::can_attach_speaker()).
        $this->setAdminUser();

        $form = new submission_form(null, [
            'cmid'            => $cm->id,
            'confsubmissions' => $instance,
            'speakers'        => [],
        ]);

        $data = [
            'title' => 'Title', 'abstract' => 'Abstract', 'trackid' => 0,
            'speakerrepeats' => 1,
            'speakermanual'  => [0 => 0],
            'speakeruserid'  => [0 => $enrolled->id],
        ];
        $errors = $form->validation($data, []);
        $this->assertArrayNotHasKey('speakeruserid[0]', $errors);

        $data['speakeruserid'] = [0 => $notenrolled->id];
        $errors = $form->validation($data, []);
        $this->assertArrayHasKey('speakeruserid[0]', $errors);
    }

    /**
     * A speaker with only a suspended enrolment is rejected (2026-10-28 audit F1), and a
     * caller who may not view the participant list may name only themselves -- or keep
     * a speaker already on the submission being edited.
     */
    public function test_speaker_userid_must_be_active_and_visible(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', [
            'course'           => $course->id,
            'titlemaxchars'    => 0,
            'abstractmaxchars' => 0,
        ]);
        $cm = get_coursemodule_from_instance('confsubmissions', $instance->id);

        $submitter = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $existing = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $suspended = $this->getDataGenerator()->create_and_enrol(
            $course,
            'student',
            null,
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );

        $data = [
            'title' => 'Title', 'abstract' => 'Abstract', 'trackid' => 0,
            'speakerrepeats' => 1,
            'speakermanual'  => [0 => 0],
            'speakeruserid'  => [0 => $suspended->id],
        ];

        // A caller who can view participants: active users pass, suspended do not.
        $this->setAdminUser();
        $form = new submission_form(null, [
            'cmid' => $cm->id, 'confsubmissions' => $instance, 'speakers' => [],
        ]);
        $this->assertArrayHasKey('speakeruserid[0]', $form->validation($data, []));
        $data['speakeruserid'] = [0 => $other->id];
        $this->assertArrayNotHasKey('speakeruserid[0]', $form->validation($data, []));

        // A student whose participant-list view is taken away.
        $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $coursecontext = \context_course::instance($course->id);
        assign_capability('moodle/course:viewparticipants', CAP_PROHIBIT, $studentrole, $coursecontext->id, true);
        $this->setUser($submitter);

        $form = new submission_form(null, [
            'cmid' => $cm->id,
            'confsubmissions' => $instance,
            'speakers' => [(object) ['userid' => $existing->id, 'name' => null, 'email' => null]],
        ]);
        $data['speakeruserid'] = [0 => $other->id];
        $this->assertArrayHasKey('speakeruserid[0]', $form->validation($data, []));
        $data['speakeruserid'] = [0 => $submitter->id];
        $this->assertArrayNotHasKey('speakeruserid[0]', $form->validation($data, []));
        $data['speakeruserid'] = [0 => $existing->id];
        $this->assertArrayNotHasKey('speakeruserid[0]', $form->validation($data, []));
    }

    /**
     * A crafted POST checking an organiser-disabled preferred day is rejected for a
     * regular submitter (2026-10-28 audit F3), but accepted from a showalldays caller.
     */
    public function test_disabled_preferred_day_rejected_server_side(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', [
            'course'              => $course->id,
            'titlemaxchars'       => 0,
            'abstractmaxchars'    => 0,
            'conferencestart'     => strtotime('2026-09-03 09:00:00'),
            'conferenceend'       => strtotime('2026-09-05 17:00:00'),
            'offerpreferreddates' => 1,
        ]);
        $cm = get_coursemodule_from_instance('confsubmissions', $instance->id);

        $day1 = usergetmidnight(strtotime('2026-09-03 09:00:00'));
        $day2 = usergetmidnight(strtotime('2026-09-04 09:00:00'));
        api::set_disabled_dates((int) $instance->id, [$day2 => '']);
        $instance = $DB->get_record('confsubmissions', ['id' => $instance->id], '*', MUST_EXIST);

        $data = $this->base_data('Title', 'Abstract');
        $data['preferreddates'] = [$day1 => 1, $day2 => 1];

        $regularform = new submission_form(null, [
            'cmid' => $cm->id, 'confsubmissions' => $instance, 'speakers' => [],
        ]);
        $errors = $regularform->validation($data, []);
        $this->assertArrayHasKey('preferreddates[' . $day2 . ']', $errors);
        $this->assertArrayNotHasKey('preferreddates[' . $day1 . ']', $errors);

        $data['preferreddates'] = [$day1 => 1, $day2 => 0];
        $this->assertArrayNotHasKey('preferreddates[' . $day2 . ']', $regularform->validation($data, []));

        $privilegedform = new submission_form(null, [
            'cmid' => $cm->id, 'confsubmissions' => $instance, 'speakers' => [], 'showalldays' => true,
        ]);
        $data['preferreddates'] = [$day1 => 1, $day2 => 1];
        $this->assertArrayNotHasKey('preferreddates[' . $day2 . ']', $privilegedform->validation($data, []));
    }

    /**
     * A trackid outside the instance's own track list (e.g. belonging to a different
     * confsubmissions instance entirely) is rejected server-side.
     */
    public function test_trackid_must_belong_to_instance(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id, 'titlemaxchars' => 0, 'abstractmaxchars' => 0,
        ]);
        $cm = get_coursemodule_from_instance('confsubmissions', $instance->id);

        $foreigntrackid = api::add_track($instance->id + 1000, 'Foreign track');

        $form = new submission_form(null, [
            'cmid'            => $cm->id,
            'confsubmissions' => $instance,
            'speakers'        => [],
        ]);

        $data = $this->base_data('Title', 'Abstract');
        $data['trackid'] = $foreigntrackid;

        $errors = $form->validation($data, []);
        $this->assertArrayHasKey('trackid', $errors);
    }

    /**
     * A submission type is required once the instance has at least one configured
     * (Revision round 1, 2026-07-04): omitting it, or submitting one belonging to a
     * different instance, is rejected server-side.
     */
    public function test_submissiontypeid_required_when_types_exist(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id, 'titlemaxchars' => 0, 'abstractmaxchars' => 0,
        ]);
        $cm = get_coursemodule_from_instance('confsubmissions', $instance->id);

        api::add_submission_type((int) $instance->id, 'Lightning Talk', 15);
        $foreigntypeid = api::add_submission_type($instance->id + 1000, 'Foreign type', 15);

        $form = new submission_form(null, [
            'cmid'            => $cm->id,
            'confsubmissions' => $instance,
            'speakers'        => [],
        ]);

        $data = $this->base_data('Title', 'Abstract');
        $errors = $form->validation($data, []);
        $this->assertArrayHasKey('submissiontypeid', $errors);

        $data['submissiontypeid'] = $foreigntypeid;
        $errors = $form->validation($data, []);
        $this->assertArrayHasKey('submissiontypeid', $errors);
    }

    /**
     * An instance with no submission types configured yet does not require one --
     * the field simply is not rendered/validated (matches trackid's own "no tracks
     * configured" degrade path).
     */
    public function test_submissiontypeid_optional_when_none_configured(): void {
        $this->resetAfterTest();

        $form = $this->build_form((object) ['titlemaxchars' => 0, 'abstractmaxchars' => 0]);

        $data = $this->base_data('Title', 'Abstract');
        $errors = $form->validation($data, []);
        $this->assertArrayNotHasKey('submissiontypeid', $errors);
    }

    /**
     * A required optional field is enforced server-side, and a 'menu'-type field
     * rejects a choice outside its own configured options (Revision round 1 follow-up,
     * 2026-07-04: dynamic, organiser-named/typed optional fields).
     */
    public function test_optional_field_required_and_menu_choice_validated(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id, 'titlemaxchars' => 0, 'abstractmaxchars' => 0,
        ]);
        $cm = get_coursemodule_from_instance('confsubmissions', $instance->id);

        $requiredid = api::add_field((int) $instance->id, 'Company', 'text', null, true);
        $menuid = api::add_field((int) $instance->id, 'Length', 'menu', "15 min\n30 min", false);

        $form = new submission_form(null, [
            'cmid'            => $cm->id,
            'confsubmissions' => $instance,
            'speakers'        => [],
        ]);

        $data = $this->base_data('Title', 'Abstract');
        $errors = $form->validation($data, []);
        $this->assertArrayHasKey('field_' . $requiredid, $errors);

        $data['field_' . $requiredid] = 'Acme Inc';
        $data['field_' . $menuid] = '45 min';
        $errors = $form->validation($data, []);
        $this->assertArrayHasKey('field_' . $menuid, $errors);

        $data['field_' . $menuid] = '30 min';
        $errors = $form->validation($data, []);
        $this->assertArrayNotHasKey('field_' . $requiredid, $errors);
        $this->assertArrayNotHasKey('field_' . $menuid, $errors);
    }

    /**
     * More than MAX_SPEAKERS rows fails validation.
     */
    public function test_too_many_speakers_rejected(): void {
        $this->resetAfterTest();

        $form = $this->build_form((object) ['titlemaxchars' => 0, 'abstractmaxchars' => 0]);

        $data = [
            'title' => 'Title', 'abstract' => 'Abstract', 'trackid' => 0,
            'speakerrepeats' => submission_form::MAX_SPEAKERS + 1,
            'speakermanual'  => array_fill(0, submission_form::MAX_SPEAKERS + 1, 1),
            'speakername'    => array_fill(0, submission_form::MAX_SPEAKERS + 1, 'Someone'),
            'speakeremail'   => array_fill(0, submission_form::MAX_SPEAKERS + 1, ''),
        ];

        $errors = $form->validation($data, []);
        $this->assertArrayHasKey('speakersheader', $errors);
    }

    /**
     * extract_speakers() converts the repeat-indexed submitted data into the ordered
     * plain-array format api::sync_speakers() expects, correctly distinguishing manual
     * entries from picked users and skipping deleted rows.
     */
    public function test_extract_speakers(): void {
        $this->resetAfterTest();

        $data = (object) [
            'speakerrepeats' => 3,
            'speakermanual'  => [0 => 0, 2 => 1], // Index 1 was deleted (no-submit remove button).
            'speakeruserid'  => [0 => 42],
            'speakername'    => [2 => 'Co Presenter'],
            'speakeremail'   => [2 => 'co@example.com'],
        ];

        $speakers = submission_form::extract_speakers($data);

        $this->assertSame([
            ['userid' => 42],
            ['name' => 'Co Presenter', 'email' => 'co@example.com'],
        ], $speakers);
    }

    /**
     * extract_speakers() orders co-presenters by their submitted 'speakerposition'
     * value, not by row/insertion order, and always keeps the first surviving row as
     * the primary speaker regardless of its position value (Revision round 1,
     * 2026-07-03 -- the "speaker display order should be specifiable" fix).
     */
    public function test_extract_speakers_respects_submitted_position(): void {
        $this->resetAfterTest();

        $data = (object) [
            'speakerrepeats'   => 3,
            'speakermanual'    => [0 => 0, 1 => 1, 2 => 1],
            'speakeruserid'    => [0 => 42],
            'speakername'      => [1 => 'Second co-presenter', 2 => 'First co-presenter'],
            'speakeremail'     => [1 => 'second@example.com', 2 => 'first@example.com'],
            // Row 1 (submitted second) should display AFTER row 2 (submitted third),
            // because its position value is higher -- the opposite of insertion order.
            'speakerposition'  => [1 => 3, 2 => 2],
        ];

        $speakers = submission_form::extract_speakers($data);

        $this->assertSame([
            ['userid' => 42],
            ['name' => 'First co-presenter', 'email' => 'first@example.com'],
            ['name' => 'Second co-presenter', 'email' => 'second@example.com'],
        ], $speakers);
    }

    /**
     * A tied or missing 'speakerposition' value falls back to submission order, so
     * extract_speakers() never produces an unstable/arbitrary ordering.
     */
    public function test_extract_speakers_position_tie_falls_back_to_submission_order(): void {
        $this->resetAfterTest();

        $data = (object) [
            'speakerrepeats'  => 3,
            'speakermanual'   => [0 => 0, 1 => 1, 2 => 1],
            'speakeruserid'   => [0 => 42],
            'speakername'     => [1 => 'Submitted first', 2 => 'Submitted second'],
            'speakeremail'    => [1 => '', 2 => ''],
            'speakerposition' => [1 => 2, 2 => 2],
        ];

        $speakers = submission_form::extract_speakers($data);

        $this->assertSame('Submitted first', $speakers[1]['name']);
        $this->assertSame('Submitted second', $speakers[2]['name']);
    }

    /**
     * extract_optional_fields() only extracts values for the fields given, trimming
     * plain text/textarea/menu/number/url values as-is.
     */
    public function test_extract_optional_fields(): void {
        $this->resetAfterTest();

        $fields = [
            (object) ['id' => 1, 'type' => 'text'],
            (object) ['id' => 2, 'type' => 'text'],
        ];
        $data = (object) [
            'field_1' => 'English',
            'field_2' => '',
        ];

        $values = submission_form::extract_optional_fields($data, $fields);

        $this->assertSame([1 => 'English', 2 => ''], $values);
    }

    /**
     * extract_optional_fields() stores a checkbox as an explicit '0'/'1' (never ''),
     * since an unanswered checkbox would otherwise be indistinguishable from one
     * explicitly answered "no".
     */
    public function test_extract_optional_fields_checkbox(): void {
        $this->resetAfterTest();

        $fields = [(object) ['id' => 5, 'type' => 'checkbox']];

        $values = submission_form::extract_optional_fields((object) ['field_5' => 1], $fields);
        $this->assertSame([5 => '1'], $values);

        $values = submission_form::extract_optional_fields((object) ['field_5' => 0], $fields);
        $this->assertSame([5 => '0'], $values);
    }

    /**
     * extract_optional_fields() stores a date field's timestamp as a string, or '' when
     * its date_selector "enable" checkbox was left unchecked (submitting 0).
     */
    public function test_extract_optional_fields_date(): void {
        $this->resetAfterTest();

        $fields = [(object) ['id' => 7, 'type' => 'date']];
        $timestamp = 1735689600;

        $values = submission_form::extract_optional_fields((object) ['field_7' => $timestamp], $fields);
        $this->assertSame([7 => (string) $timestamp], $values);

        $values = submission_form::extract_optional_fields((object) ['field_7' => 0], $fields);
        $this->assertSame([7 => ''], $values);
    }

    /**
     * An org-wide disabled day (api::set_disabled_dates(), user feedback, 2026-07-05)
     * still appears in $this->conferencedays -- every submitter sees the same set of
     * days -- but for a regular submitter its checkbox renders disabled and forced
     * unchecked; a caller that passes the 'showalldays' customdata flag (a user with
     * mod/confsubmissions:manageform) keeps every day, disabled or not, fully
     * interactive. An earlier version of this feature removed a disabled day from
     * $this->conferencedays entirely, which the user rejected live ("the day should be
     * unchecked and greyed out, but it isn't") in favour of this visible-but-
     * uninteractive treatment -- this test exercises the rendered HTML, not just the
     * conferencedays list, since that is exactly what the earlier bug's symptom was.
     */
    public function test_disabled_dates_rendered_disabled_unless_showalldays(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', [
            'course'              => $course->id,
            'titlemaxchars'          => 0,
            'abstractmaxchars'       => 0,
            'conferencestart'     => strtotime('2026-09-03 09:00:00'),
            'conferenceend'       => strtotime('2026-09-05 17:00:00'),
            'offerpreferreddates' => 1,
        ]);
        $cm = get_coursemodule_from_instance('confsubmissions', $instance->id);

        $day1 = usergetmidnight(strtotime('2026-09-03 09:00:00'));
        $day2 = usergetmidnight(strtotime('2026-09-04 09:00:00'));
        $day3 = usergetmidnight(strtotime('2026-09-05 09:00:00'));
        api::set_disabled_dates((int) $instance->id, [$day2 => '']);

        // Re-fetch: $instance is a stale in-memory copy from create_module(), predating
        // the set_disabled_dates() call above -- the form must see the persisted value.
        global $DB;
        $instance = $DB->get_record('confsubmissions', ['id' => $instance->id], '*', MUST_EXIST);

        $regularform = new submission_form(null, [
            'cmid'            => $cm->id,
            'confsubmissions' => $instance,
            'speakers'        => [],
        ]);
        $this->assertSame([$day1, $day2, $day3], $this->conferencedays_of($regularform));

        $rhtml = $regularform->render();
        $this->assertFalse($this->checkbox_disabled($rhtml, 'preferreddates', $day1));
        $this->assertTrue($this->checkbox_checked($rhtml, 'preferreddates', $day1));
        $this->assertTrue($this->checkbox_disabled($rhtml, 'preferreddates', $day2));
        $this->assertFalse($this->checkbox_checked($rhtml, 'preferreddates', $day2));
        $this->assertFalse($this->checkbox_disabled($rhtml, 'preferreddates', $day3));
        $this->assertTrue($this->checkbox_checked($rhtml, 'preferreddates', $day3));

        $privilegedform = new submission_form(null, [
            'cmid'            => $cm->id,
            'confsubmissions' => $instance,
            'speakers'        => [],
            'showalldays'     => true,
        ]);
        $this->assertSame([$day1, $day2, $day3], $this->conferencedays_of($privilegedform));

        $phtml = $privilegedform->render();
        $this->assertFalse($this->checkbox_disabled($phtml, 'preferreddates', $day2));
        $this->assertTrue($this->checkbox_checked($phtml, 'preferreddates', $day2));
    }

    /**
     * A disabled day's organiser-entered reason (user request, 2026-07-09) is shown
     * in parentheses next to its greyed-out checkbox label; a disabled day with no
     * reason given shows no parentheses at all, and a privileged (showalldays)
     * viewer -- who does not see the disabled treatment in the first place -- does
     * not see the reason either.
     */
    public function test_disabled_date_reason_shown_in_parentheses(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('confsubmissions', [
            'course'              => $course->id,
            'titlemaxchars'          => 0,
            'abstractmaxchars'       => 0,
            'conferencestart'     => strtotime('2026-09-03 09:00:00'),
            'conferenceend'       => strtotime('2026-09-05 17:00:00'),
            'offerpreferreddates' => 1,
        ]);
        $cm = get_coursemodule_from_instance('confsubmissions', $instance->id);

        $day2 = usergetmidnight(strtotime('2026-09-04 09:00:00'));
        $day3 = usergetmidnight(strtotime('2026-09-05 09:00:00'));
        api::set_disabled_dates((int) $instance->id, [
            $day2 => 'Venue unavailable',
            $day3 => '',
        ]);

        global $DB;
        $instance = $DB->get_record('confsubmissions', ['id' => $instance->id], '*', MUST_EXIST);

        $regularform = new submission_form(null, [
            'cmid'            => $cm->id,
            'confsubmissions' => $instance,
            'speakers'        => [],
        ]);
        $rhtml = $regularform->render();
        $this->assertStringContainsString('(Venue unavailable)', $rhtml);
        // The day3 date is disabled but has no reason -- no bare "()" should appear for it.
        $this->assertStringNotContainsString('()', $rhtml);

        $privilegedform = new submission_form(null, [
            'cmid'            => $cm->id,
            'confsubmissions' => $instance,
            'speakers'        => [],
            'showalldays'     => true,
        ]);
        $phtml = $privilegedform->render();
        $this->assertStringNotContainsString('Venue unavailable', $phtml);
    }

    /**
     * Reads submission_form's protected $conferencedays property, populated by
     * definition() (invoked by simply constructing the form).
     *
     * @param submission_form $form
     * @return int[]
     */
    private function conferencedays_of(submission_form $form): array {
        $property = new \ReflectionProperty(submission_form::class, 'conferencedays');
        $property->setAccessible(true);
        return $property->getValue($form);
    }

    /**
     * Whether a rendered form's real checkbox input (not its advcheckbox-companion
     * hidden 0-value input) for a bracket-named element carries the HTML 'disabled'
     * attribute.
     *
     * @param string $html Rendered form HTML
     * @param string $name The element's base name (before the bracket key)
     * @param int $key The bracket key, e.g. a day timestamp
     * @return bool
     */
    private function checkbox_disabled(string $html, string $name, int $key): bool {
        return (bool) preg_match(
            '@<input[^>]*type="checkbox"[^>]*name="' . preg_quote($name, '@') . '\[' . $key . '\]"[^>]*disabled[^>]*>@',
            $html
        );
    }

    /**
     * Whether a rendered form's real checkbox input (not its advcheckbox-companion
     * hidden 0-value input) for a bracket-named element carries the HTML 'checked'
     * attribute.
     *
     * @param string $html Rendered form HTML
     * @param string $name The element's base name (before the bracket key)
     * @param int $key The bracket key, e.g. a day timestamp
     * @return bool
     */
    private function checkbox_checked(string $html, string $name, int $key): bool {
        return (bool) preg_match(
            '@<input[^>]*type="checkbox"[^>]*name="' . preg_quote($name, '@') . '\[' . $key . '\]"[^>]*checked[^>]*>@',
            $html
        );
    }
}
