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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Add, edit or duplicate a user or group override of the opening and closing dates;
 * modelled on mod_quiz's edit_override_form.
 *
 * Custom data:
 * - mode: user or group;
 * - instance: the confsubmissions record (its own dates are the defaults);
 * - targets: id => label of the users or groups that may be chosen (labels already escaped);
 * - taken: ids that already have an override (other than the one being edited);
 * - targetname: when editing, the user's or group's name (escaped); the target is fixed then.
 *
 * @package    mod_confsubmissions
 * @copyright  2010 Matt Petro
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class override_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition() {
        $mform = $this->_form;
        $mode = $this->_customdata['mode'];
        $instance = $this->_customdata['instance'];
        $field = $mode === 'group' ? 'groupid' : 'userid';

        $mform->addElement('header', 'override', get_string('override', 'mod_confsubmissions'));

        if (isset($this->_customdata['targetname'])) {
            $mform->addElement(
                'static',
                'targetname',
                get_string($mode === 'group' ? 'overridegroup' : 'overrideuser', 'mod_confsubmissions'),
                $this->_customdata['targetname']
            );
        } else if ($mode === 'group') {
            $mform->addElement(
                'select',
                'groupid',
                get_string('overridegroup', 'mod_confsubmissions'),
                ['' => get_string('choosedots')] + $this->_customdata['targets']
            );
            $mform->addRule('groupid', get_string('required'), 'required', null, 'client');
        } else {
            $mform->addElement(
                'autocomplete',
                'userid',
                get_string('overrideuser', 'mod_confsubmissions'),
                ['' => get_string('choosedots')] + $this->_customdata['targets'],
                ['noselectionstring' => get_string('choosedots')]
            );
            $mform->addRule('userid', get_string('required'), 'required', null, 'client');
        }
        if (!isset($this->_customdata['targetname'])) {
            $mform->setType($field, PARAM_INT);
        }

        $mform->addElement(
            'date_time_selector',
            'timeopen',
            get_string('timeopen', 'mod_confsubmissions'),
            ['optional' => true]
        );
        $mform->setDefault('timeopen', (int) $instance->timeopen);
        $mform->addHelpButton('timeopen', 'overridetimeopen', 'mod_confsubmissions');

        $mform->addElement(
            'date_time_selector',
            'timeclose',
            get_string('timeclose', 'mod_confsubmissions'),
            ['optional' => true]
        );
        $mform->setDefault('timeclose', (int) $instance->timeclose);
        $mform->addHelpButton('timeclose', 'overridetimeclose', 'mod_confsubmissions');

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'overrideid');
        $mform->setType('overrideid', PARAM_INT);
        $mform->addElement('hidden', 'action');
        $mform->setType('action', PARAM_ALPHA);

        $this->add_action_buttons(true, get_string('save'));
    }

    /**
     * Checks the chosen user or group, the order of the dates, and that something changes.
     *
     * @param array $data Submitted data
     * @param array $files Submitted files
     * @return array Errors by element
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $mode = $this->_customdata['mode'];
        $instance = $this->_customdata['instance'];
        $field = $mode === 'group' ? 'groupid' : 'userid';

        if (!isset($this->_customdata['targetname'])) {
            $target = (int) ($data[$field] ?? 0);
            if (!$target || !array_key_exists($target, $this->_customdata['targets'])) {
                $errors[$field] = get_string(
                    $mode === 'group' ? 'error:overridegroup' : 'error:overrideuser',
                    'mod_confsubmissions'
                );
            } else if (in_array($target, $this->_customdata['taken'] ?? [])) {
                $errors[$field] = get_string('error:overrideexists', 'mod_confsubmissions');
            }
        }

        $timeopen = (int) ($data['timeopen'] ?? 0);
        $timeclose = (int) ($data['timeclose'] ?? 0);
        if ($timeopen && $timeclose && $timeclose < $timeopen) {
            $errors['timeclose'] = get_string('error:closebeforeopen', 'mod_confsubmissions');
        }
        if ($timeopen == (int) $instance->timeopen && $timeclose == (int) $instance->timeclose) {
            $errors['timeopen'] = get_string('error:overridenochange', 'mod_confsubmissions');
        }

        return $errors;
    }
}
