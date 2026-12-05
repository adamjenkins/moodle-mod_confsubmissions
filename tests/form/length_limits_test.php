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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Every value stored in a 255-character column is length-checked on the server
 * (2026-12-05 preflight 1d): over 255 characters is a form error, not a database error.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(submission_form::class)]
#[CoversClass(track_form::class)]
#[CoversClass(field_form::class)]
#[CoversClass(submissiontype_form::class)]
#[CoversClass(notiftemplate_form::class)]
final class length_limits_test extends advanced_testcase {
    /** @var \stdClass The activity instance. */
    private \stdClass $instance;

    /** @var \stdClass The course. */
    private \stdClass $course;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['summary' => '']);
        $this->instance = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $this->course->id]);
    }

    /**
     * Validates one submission with the given title and manual speaker.
     *
     * @param string $title The title
     * @param string $name The speaker's name
     * @param string $email The speaker's email
     * @return array The errors
     */
    private function validate_submission(string $title, string $name, string $email): array {
        $form = new submission_form(null, [
            'cmid'            => $this->instance->cmid,
            'confsubmissions' => $this->instance,
            'speakers'        => [],
        ]);
        return $form->validation([
            'title'          => $title,
            'abstract'       => 'An abstract',
            'trackid'        => 0,
            'speakerrepeats' => 1,
            'speakermanual'  => [0 => 1],
            'speakername'    => [0 => $name],
            'speakeremail'   => [0 => $email],
        ], []);
    }

    /**
     * A title of 256 characters is refused by the form when the activity sets no limit of
     * its own; 255 is accepted.
     */
    public function test_submission_title_over_255_characters(): void {
        $this->assertArrayNotHasKey('title', $this->validate_submission(str_repeat('a', 255), 'Ann', ''));
        $errors = $this->validate_submission(str_repeat('a', 256), 'Ann', '');
        $this->assertArrayHasKey('title', $errors);
    }

    /**
     * A manually entered speaker name or email over 255 characters is refused.
     */
    public function test_speaker_name_and_email_over_255_characters(): void {
        $errors = $this->validate_submission('A title', str_repeat('n', 256), str_repeat('e', 250) . '@example.com');
        $this->assertArrayHasKey('speakername[0]', $errors);
        $this->assertArrayHasKey('speakeremail[0]', $errors);
    }

    /**
     * Track, field and submission type names over 255 characters are refused on the server.
     */
    public function test_names_over_255_characters(): void {
        $long = str_repeat('x', 256);

        $track = new track_form(null, ['editing' => false]);
        $this->assertArrayHasKey('name', $track->validation(['trackid' => 0, 'name' => $long, 'colour' => '', 'icon' => ''], []));

        $field = new field_form(null, ['editing' => false]);
        $this->assertArrayHasKey('name', $field->validation(['fieldid' => 0, 'name' => $long, 'type' => 'text'], []));

        $type = new submissiontype_form(null, [
            'cmid'     => $this->instance->cmid,
            'courseid' => $this->course->id,
            'editing'  => false,
        ]);
        $this->assertArrayHasKey('name', $type->validation([
            'submissiontypeid' => 0,
            'name'             => $long,
            'durationminutes'  => 30,
            'minspeakers'      => 0,
        ], []));
    }

    /**
     * A notification subject over 255 characters is refused on the server.
     */
    public function test_notification_subject_over_255_characters(): void {
        $form = new notiftemplate_form(null, [
            'notiftype' => 'created',
            'context'   => \context_module::instance($this->instance->cmid),
        ]);
        $errors = $form->validation([
            'notiftype' => 'created',
            'subject'   => str_repeat('s', 256),
            'body'      => ['text' => 'Body', 'format' => FORMAT_HTML],
        ], []);
        $this->assertArrayHasKey('subject', $errors);
    }
}
