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
 * Option labels in the submission form are escaped at the sink (2026-12-05 preflight 2a):
 * core's select and autocomplete templates print an option's text as {{{text}}}.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(submission_form::class)]
final class option_escaping_test extends advanced_testcase {
    /**
     * A menu field's stored options (as a restored backup could carry them) and the
     * current user's name are escaped in the rendered option elements.
     */
    public function test_option_labels_are_escaped(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $instance = $this->getDataGenerator()->create_module('confsubmissions', ['course' => $course->id]);
        $DB->insert_record('confsubmissions_field', (object) [
            'confsubmissions' => $instance->id,
            'name'            => 'Area',
            'type'            => 'menu',
            'options'         => "R&D <i>x</i>\nPlain",
            'required'        => 0,
            'sortorder'       => 0,
        ]);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Theo &amp;', 'lastname' => 'Smith']);
        $this->setUser($user);
        $PAGE->set_url('/mod/confsubmissions/edit.php', ['id' => $instance->cmid]);

        $form = new submission_form(null, [
            'cmid'            => $instance->cmid,
            'confsubmissions' => $instance,
            'speakers'        => [],
        ]);
        $html = $form->render();

        $this->assertStringContainsString('>R&amp;D &lt;i&gt;x&lt;/i&gt;</option>', $html);
        $this->assertStringNotContainsString('<i>x</i>', $html);
        // A name is tag-stripped on save, so the probe is an entity: unescaped, the
        // option would read "Theo & Smith" instead of the stored "Theo &amp; Smith".
        $this->assertStringContainsString('>Theo &amp;amp; Smith</option>', $html);
    }
}
