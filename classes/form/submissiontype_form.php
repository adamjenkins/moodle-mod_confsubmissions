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

namespace mod_confsubmissions\form;

use mod_confsubmissions\api;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Mini "add a submission type" form used on submissiontypes.php.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submissiontype_form extends \moodleform {
    /**
     * Defines the form fields.
     *
     * Custom data:
     * - cmid: int, the course-module id (required)
     * - courseid: int, the course id (required)
     * - allowedusers: int[], users the edited type is already restricted to
     * - editing: bool, true when this form is editing an existing submission type
     *   (changes the submit button label). Defaults to false (adding a new type).
     */
    public function definition() {
        $mform = $this->_form;
        $editing = !empty($this->_customdata['editing']);

        // Named 'submissiontypeid', not 'id': every page in this plugin treats the
        // querystring 'id' param as the course-module id, and a same-named POST field
        // would collide with it -- see track_form.php's identical 'trackid' naming for
        // the full reasoning.
        $mform->addElement('hidden', 'submissiontypeid', 0);
        $mform->setType('submissiontypeid', PARAM_INT);

        $mform->addElement('text', 'name', get_string('submissiontypename', 'mod_confsubmissions'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement(
            'text',
            'durationminutes',
            get_string('submissiontypeduration', 'mod_confsubmissions'),
            ['size' => 5]
        );
        $mform->setType('durationminutes', PARAM_INT);
        $mform->addRule('durationminutes', null, 'required', null, 'client');
        $mform->addHelpButton('durationminutes', 'submissiontypeduration', 'mod_confsubmissions');
        $mform->setDefault('durationminutes', 30);

        $mform->addElement('advcheckbox', 'enabled', get_string('submissiontypeenabled', 'mod_confsubmissions'));
        $mform->addHelpButton('enabled', 'submissiontypeenabled', 'mod_confsubmissions');
        $mform->setDefault('enabled', 1);

        $mform->addElement('text', 'minspeakers', get_string('minspeakers', 'mod_confsubmissions'), ['size' => 5]);
        $mform->setType('minspeakers', PARAM_INT);
        $mform->addHelpButton('minspeakers', 'minspeakers', 'mod_confsubmissions');
        $mform->setDefault('minspeakers', 0);

        $mform->addElement('advcheckbox', 'restricted', get_string('restricttype', 'mod_confsubmissions'));
        $mform->addHelpButton('restricted', 'restricttype', 'mod_confsubmissions');

        $mform->addElement('autocomplete', 'accessusers', get_string('restrictusers', 'mod_confsubmissions'), [], [
            'ajax'              => 'mod_confsubmissions/speaker_selector',
            'multiple'          => true,
            'data-cmid'         => $this->_customdata['cmid'],
            'noselectionstring' => get_string('none'),
            'valuehtmlcallback' => static function ($userid) {
                $user = \core_user::get_user((int) $userid);
                return $user && !$user->deleted ? s(fullname($user)) : '';
            },
        ]);
        $mform->hideIf('accessusers', 'restricted', 'notchecked');

        $mform->addElement(
            'autocomplete',
            'accessgroups',
            get_string('restrictgroups', 'mod_confsubmissions'),
            $this->group_options(),
            ['multiple' => true, 'noselectionstring' => get_string('none')]
        );
        $mform->hideIf('accessgroups', 'restricted', 'notchecked');

        $this->add_action_buttons(
            false,
            $editing ? get_string('savechanges') : get_string('addsubmissiontype', 'mod_confsubmissions')
        );
    }

    /**
     * Server-side validation.
     *
     * @param array $data Submitted form data
     * @param array $files Uploaded files
     * @return array Errors keyed by field name
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (trim((string) ($data['name'] ?? '')) === '') {
            $errors['name'] = get_string('required');
        } else if (\core_text::strlen((string) $data['name']) > 255) {
            // The maxlength rule above is client-only; the column is char(255).
            $errors['name'] = get_string('maximumchars', '', 255);
        }

        if ((int) ($data['durationminutes'] ?? 0) <= 0) {
            $errors['durationminutes'] = get_string('error:invalidduration', 'mod_confsubmissions');
        }

        $minspeakers = (int) ($data['minspeakers'] ?? 0);
        if ($minspeakers < 0 || $minspeakers > submission_form::MAX_SPEAKERS) {
            $errors['minspeakers'] = get_string(
                'error:invalidminspeakers',
                'mod_confsubmissions',
                submission_form::MAX_SPEAKERS
            );
        }

        if (!empty($data['restricted'])) {
            $userids = array_map('intval', (array) ($data['accessusers'] ?? []));
            $groupids = array_map('intval', (array) ($data['accessgroups'] ?? []));
            if (!array_filter($userids) && !array_filter($groupids)) {
                $errors['restricted'] = get_string('error:restrictempty', 'mod_confsubmissions');
            }

            // The same rule as the search behind the field, so a crafted POST cannot name
            // (and so reveal) an arbitrary site user. Users already listed may stay.
            $context = \context_module::instance($this->_customdata['cmid']);
            $allowed = array_map('intval', $this->_customdata['allowedusers'] ?? []);
            foreach (array_filter($userids) as $userid) {
                if (!in_array($userid, $allowed, true) && !api::can_attach_speaker($context, $userid)) {
                    $errors['accessusers'] = get_string('error:usernotenrolled', 'mod_confsubmissions');
                }
            }
            if (array_diff(array_filter($groupids), array_keys($this->group_options()))) {
                $errors['accessgroups'] = get_string('error:invalidgroup', 'mod_confsubmissions');
            }
        }

        return $errors;
    }

    /**
     * The course's groups.
     *
     * @return string[] Group names keyed by id
     */
    private function group_options(): array {
        return array_map(
            static fn(\stdClass $group): string => format_string($group->name),
            groups_get_all_groups($this->_customdata['courseid'])
        );
    }
}
