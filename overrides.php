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
 * The organiser's list of user and group overrides of the opening and closing dates, with
 * delete; modelled on mod/quiz/overrides.php.
 *
 * @package    mod_confsubmissions
 * @copyright  2010 Matt Petro
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/mod/confsubmissions/lib.php');

use mod_confsubmissions\local\overrides;
use mod_confsubmissions\local\tables;

$id = required_param('id', PARAM_INT);
$mode = optional_param('mode', '', PARAM_ALPHA);
$deleteid = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'confsubmissions');
$confsubmissions = $DB->get_record('confsubmissions', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/confsubmissions:manageoverrides', $context);

$groups = overrides::allowed_groups($cm, $context);
if ($mode !== 'user' && $mode !== 'group') {
    $mode = $groups ? 'group' : 'user';
}

$pageurl = new moodle_url('/mod/confsubmissions/overrides.php', ['id' => $cm->id, 'mode' => $mode]);
$PAGE->set_url($pageurl);
$PAGE->set_title(format_string($confsubmissions->name) . ': ' . get_string('overrides', 'mod_confsubmissions'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->set_secondary_active_tab('mod_confsubmissions_overrides');
\mod_confsubmissions\local\intro::hide_in_header($PAGE);

// Delete, with a confirmation and sesskey; the id must be an override of this activity.
if ($deleteid) {
    require_sesskey();
    $override = overrides::get_override($confsubmissions, $deleteid);
    overrides::require_can_manage($cm, $context, $override);
    $deleteurl = new moodle_url($pageurl, [
        'mode' => $override->userid ? 'user' : 'group',
        'delete' => $deleteid,
        'confirm' => 1,
        'sesskey' => sesskey(),
    ]);
    $returnurl = new moodle_url($pageurl, ['mode' => $override->userid ? 'user' : 'group']);

    if (!$confirm) {
        // The confirmation is HTML: a user's name is escaped here, a group's by format_string().
        if ($override->userid) {
            $who = s(fullname($DB->get_record('user', ['id' => $override->userid], '*', MUST_EXIST)));
        } else {
            $who = format_string(groups_get_group_name($override->groupid) ?: '', true, ['context' => $context]);
        }
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(get_string('confirmdeleteoverride', 'mod_confsubmissions', $who), $deleteurl, $returnurl);
        echo $OUTPUT->footer();
        exit;
    }

    overrides::delete($confsubmissions, $context, $override);
    redirect($returnurl, get_string('overridedeleted', 'mod_confsubmissions'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// The overrides this organiser may see: groups they see, and users in those groups.
if ($mode === 'group') {
    $list = [];
    if ($groups) {
        [$insql, $params] = $DB->get_in_or_equal(array_keys($groups), SQL_PARAMS_NAMED);
        $params['instanceid'] = $confsubmissions->id;
        $list = $DB->get_records_sql(
            "SELECT o.*, g.name AS groupname
               FROM {confsubmissions_override} o
               JOIN {groups} g ON g.id = o.groupid
              WHERE o.confsubmissions = :instanceid AND g.id $insql
           ORDER BY g.name",
            $params
        );
    }
} else {
    $namesql = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
    $params = ['instanceid' => $confsubmissions->id];
    $groupswhere = '';
    if (!overrides::sees_all_groups($cm, $context)) {
        if ($groups) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($groups), SQL_PARAMS_NAMED);
            $groupswhere = " AND u.id IN (SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid $insql)";
            $params += $inparams;
        } else {
            $groupswhere = ' AND 1 = 2';
        }
    }
    $list = $DB->get_records_sql(
        "SELECT o.*, $namesql
           FROM {confsubmissions_override} o
           JOIN {user} u ON u.id = o.userid
          WHERE o.confsubmissions = :instanceid $groupswhere
       ORDER BY u.lastname, u.firstname, u.id",
        $params
    );
}

// A user who can no longer submit, or cannot reach the activity, keeps the override, which
// then has no effect (quiz marks these the same way).
$hasinactive = false;
foreach ($list as $override) {
    $override->inactive = $mode === 'user' && (
        !has_capability('mod/confsubmissions:submit', $context, $override->userid)
        || !\core_availability\info_module::is_user_visible($cm, $override->userid)
    );
    $hasinactive = $hasinactive || $override->inactive;
}

echo $OUTPUT->header();

// Tertiary navigation: user or group overrides, and the add button.
$modes = [
    (new moodle_url($pageurl, ['mode' => 'user']))->out(false) => get_string('useroverrides', 'mod_confsubmissions'),
    (new moodle_url($pageurl, ['mode' => 'group']))->out(false) => get_string('groupoverrides', 'mod_confsubmissions'),
];
$select = new url_select($modes, $pageurl->out(false), null, 'mod_confsubmissions_overridemode');
$select->set_label(get_string('overrides', 'mod_confsubmissions'), ['class' => 'visually-hidden']);
$addurl = new moodle_url('/mod/confsubmissions/overrideedit.php', ['id' => $cm->id, 'action' => 'add' . $mode]);
$addlabel = get_string($mode === 'group' ? 'addgroupoverride' : 'adduseroverride', 'mod_confsubmissions');
$canadd = $mode === 'group' ? (bool) $groups : (bool) overrides::allowed_users($cm, $context);
echo html_writer::start_div('d-flex flex-wrap gap-2 mb-3 align-items-center');
echo $OUTPUT->render($select);
if ($canadd) {
    echo $OUTPUT->single_button($addurl, $addlabel, 'get', ['type' => \core\output\single_button::BUTTON_PRIMARY]);
}
echo html_writer::end_div();

echo $OUTPUT->heading(get_string($mode === 'group' ? 'groupoverrides' : 'useroverrides', 'mod_confsubmissions'));

if ($list) {
    tables::overrides($pageurl, $mode, $list, $confsubmissions, (int) $course->id, true)->print();
} else {
    echo $OUTPUT->notification(
        get_string($mode === 'group' ? 'overridesnoneforgroups' : 'overridesnoneforusers', 'mod_confsubmissions'),
        'info',
        false
    );
}
if ($hasinactive) {
    echo $OUTPUT->notification(get_string('inactiveoverridehelp', 'mod_confsubmissions'), 'info', false);
}
if (!$canadd) {
    echo $OUTPUT->notification(
        get_string($mode === 'group' ? 'groupsnone' : 'usersnone', 'mod_confsubmissions'),
        'warning',
        false
    );
}

echo $OUTPUT->footer();
