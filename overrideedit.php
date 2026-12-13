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

/**
 * Add, edit or duplicate a user or group override of the opening and closing dates;
 * modelled on mod/quiz/overrideedit.php.
 *
 * @package    mod_confsubmissions
 * @copyright  2010 Matt Petro
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confsubmissions/lib.php');

use mod_confsubmissions\form\override_form;
use mod_confsubmissions\local\overrides;

$id = required_param('id', PARAM_INT);
$overrideid = optional_param('overrideid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'confsubmissions');
$confsubmissions = $DB->get_record('confsubmissions', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/confsubmissions:manageoverrides', $context);

// An existing override (edit or duplicate) must belong to this activity.
$override = $overrideid ? overrides::get_override($confsubmissions, $overrideid) : null;
if ($override) {
    $mode = $override->userid ? 'user' : 'group';
} else if ($action === 'addgroup' || $action === 'adduser') {
    $mode = $action === 'addgroup' ? 'group' : 'user';
} else {
    throw new \moodle_exception('invalidaction', 'error');
}
$duplicate = $override && $action === 'duplicate';
$editing = $override && !$duplicate;

$pageurl = new moodle_url('/mod/confsubmissions/overrideedit.php', ['id' => $cm->id]);
if ($overrideid) {
    $pageurl->param('overrideid', $overrideid);
}
if ($action !== '') {
    $pageurl->param('action', $action);
}
$returnurl = new moodle_url('/mod/confsubmissions/overrides.php', ['id' => $cm->id, 'mode' => $mode]);

$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confsubmissions->name) . ': ' . get_string('overrides', 'mod_confsubmissions'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->set_secondary_active_tab('mod_confsubmissions_overrides');
\mod_confsubmissions\local\intro::hide_in_header($PAGE);

// Who may be chosen, and who already has an override.
$targets = [];
if ($mode === 'group') {
    foreach (overrides::allowed_groups($cm, $context) as $group) {
        $targets[(int) $group->id] = format_string($group->name, true, ['context' => $context]);
    }
} else {
    foreach (overrides::allowed_users($cm, $context) as $user) {
        $targets[(int) $user->id] = s(fullname($user));
    }
}
$field = $mode === 'group' ? 'groupid' : 'userid';
$taken = $DB->get_fieldset_select(
    overrides::TABLE,
    $field,
    "confsubmissions = ? AND $field IS NOT NULL AND id <> ?",
    [$confsubmissions->id, $editing ? $override->id : 0]
);

$customdata = [
    'mode' => $mode,
    'instance' => $confsubmissions,
    'targets' => $targets,
    'taken' => array_map('intval', $taken),
];
if ($editing) {
    // The organiser must still see the override's user or group.
    if ($mode === 'group') {
        if (!array_key_exists((int) $override->groupid, $targets)) {
            throw new \moodle_exception('error:overridegroup', 'mod_confsubmissions');
        }
        $customdata['targetname'] = $targets[(int) $override->groupid];
    } else {
        if (!overrides::sees_user($cm, $context, (int) $override->userid)) {
            throw new \moodle_exception('error:overrideuser', 'mod_confsubmissions');
        }
        $customdata['targetname'] = s(fullname($DB->get_record('user', ['id' => $override->userid], '*', MUST_EXIST)));
    }
}

$mform = new override_form($pageurl, $customdata);

$defaults = ['id' => $cm->id, 'overrideid' => $overrideid, 'action' => $action];
if ($override) {
    // The override's dates, or the activity's where it keeps them.
    $defaults['timeopen'] = $override->timeopen ?? $confsubmissions->timeopen;
    $defaults['timeclose'] = $override->timeclose ?? $confsubmissions->timeclose;
}
$mform->set_data($defaults);

if ($mform->is_cancelled()) {
    redirect($returnurl);
}

if ($data = $mform->get_data()) {
    $record = (object) [
        'timeopen' => (int) ($data->timeopen ?? 0),
        'timeclose' => (int) ($data->timeclose ?? 0),
    ];
    if ($editing) {
        $record->id = $override->id;
    } else {
        $record->$field = (int) $data->$field;
    }
    overrides::save($confsubmissions, $cm, $context, $record);
    redirect($returnurl, get_string('overridesaved', 'mod_confsubmissions'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string(
    $editing ? 'editoverride' : ($mode === 'group' ? 'addgroupoverride' : 'adduseroverride'),
    'mod_confsubmissions'
));
$mform->display();
echo $OUTPUT->footer();
