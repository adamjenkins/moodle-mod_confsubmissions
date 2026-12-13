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

namespace mod_confsubmissions\local;

use html_writer;
use mod_confsubmissions\api;
use moodle_url;
use pix_icon;

/**
 * The plugin's list tables, each with sortable data columns (owner, 2026-12-05).
 *
 * Each method returns a sortable_table ready to print(); the pages only gather the data.
 * Action columns are never sortable. Every table starts in the order the page gives
 * (configured order, or newest first) until a header is clicked.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tables {
    /**
     * The course's list of activities (index.php).
     *
     * @param moodle_url $baseurl The page URL
     * @param \stdClass[] $instances Instances with cmid, name, timeopen, timeclose
     * @return sortable_table
     */
    public static function index(moodle_url $baseurl, array $instances): sortable_table {
        $table = new sortable_table('index', $baseurl, [
            'name'      => get_string('name'),
            'timeopen'  => get_string('timeopen', 'mod_confsubmissions'),
            'timeclose' => get_string('timeclose', 'mod_confsubmissions'),
        ], [], 'generaltable mod_index');
        foreach ($instances as $instance) {
            $table->add_row([
                'name'      => html_writer::link(
                    new moodle_url('/mod/confsubmissions/view.php', ['id' => $instance->cmid]),
                    format_string($instance->name)
                ),
                'timeopen'  => $instance->timeopen ? userdate($instance->timeopen) : '-',
                'timeclose' => $instance->timeclose ? userdate($instance->timeclose) : '-',
            ], [
                'timeopen'  => (int) $instance->timeopen,
                'timeclose' => (int) $instance->timeclose,
            ]);
        }
        return $table;
    }

    /**
     * The current user's own submissions (view.php, "My submissions").
     *
     * @param moodle_url $baseurl The page URL
     * @param \cm_info|\stdClass $cm The course module
     * @param \context $context The module context
     * @param \stdClass[] $submissions The user's submissions
     * @param string[] $tracknames Track id => formatted name
     * @param bool $callisopen Whether the call is open
     * @return sortable_table
     */
    public static function my_submissions(
        moodle_url $baseurl,
        $cm,
        \context $context,
        array $submissions,
        array $tracknames,
        bool $callisopen
    ): sortable_table {
        $table = new sortable_table('mine', $baseurl, [
            'title'        => get_string('title', 'mod_confsubmissions'),
            'track'        => get_string('track', 'mod_confsubmissions'),
            'status'       => get_string('status', 'mod_confsubmissions'),
            'timemodified' => get_string('lastmodified', 'mod_confsubmissions'),
            'actions'      => html_writer::span(get_string('actions'), 'visually-hidden'),
        ], ['actions']);

        foreach ($submissions as $submission) {
            // A decided submission can no longer be edited by its owner (api::can_edit_submission()).
            $editable = $callisopen && api::can_edit_submission($submission, $context);
            $viewurl = new moodle_url('/mod/confsubmissions/submission.php', [
                'id' => $cm->id,
                'submissionid' => $submission->id,
            ]);
            $actionurl = $editable
                ? new moodle_url('/mod/confsubmissions/edit.php', ['id' => $cm->id, 'submissionid' => $submission->id])
                : $viewurl;
            $actions = [html_writer::link($actionurl, $editable ? get_string('edit') : get_string('view'))];
            if (api::can_withdraw_submission($submission, $context)) {
                $withdrawurl = new moodle_url($baseurl, ['withdraw' => $submission->id, 'sesskey' => sesskey()]);
                $actions[] = html_writer::link($withdrawurl, get_string('withdraw', 'mod_confsubmissions'));
            }

            $table->add_row([
                'title'        => html_writer::link($viewurl, format_string($submission->title)),
                'track'        => self::track_name($submission, $tracknames),
                'status'       => get_string('status_' . $submission->status, 'mod_confsubmissions'),
                'timemodified' => userdate($submission->timemodified),
                'actions'      => implode(' | ', $actions),
            ], [
                'timemodified' => (int) $submission->timemodified,
            ]);
        }
        return $table;
    }

    /**
     * Every submission in the call (view.php, "All submissions").
     *
     * @param moodle_url $baseurl The page URL, with the track and status filters kept
     * @param \cm_info|\stdClass $cm The course module
     * @param \stdClass[] $submissions The (filtered) submissions, keyed by id
     * @param string[] $tracknames Track id => formatted name
     * @param string[] $typenames Type id => formatted name
     * @param bool $caneditany Show the edit actions
     * @param bool $candeleteany Show the delete action
     * @return sortable_table
     */
    public static function all_submissions(
        moodle_url $baseurl,
        $cm,
        array $submissions,
        array $tracknames,
        array $typenames,
        bool $caneditany,
        bool $candeleteany
    ): sortable_table {
        global $DB;

        $columns = [
            'title'          => get_string('title', 'mod_confsubmissions'),
            'primaryspeaker' => get_string('primaryspeaker', 'mod_confsubmissions'),
            'track'          => get_string('track', 'mod_confsubmissions'),
        ];
        // The presentation type column, after Track, unless the call has no types and no
        // listed submission carries one.
        $showtype = $typenames || array_filter(array_column($submissions, 'submissiontypeid'));
        if ($showtype) {
            $columns['type'] = get_string('submissiontype', 'mod_confsubmissions');
        }
        $columns['status'] = get_string('status', 'mod_confsubmissions');
        $columns['timecreated'] = get_string('submitted', 'mod_confsubmissions');
        if ($caneditany) {
            $columns['editactions'] = html_writer::span(get_string('actions'), 'visually-hidden');
        }
        if ($candeleteany) {
            $columns['deleteactions'] = html_writer::span(get_string('actions'), 'visually-hidden');
        }
        $table = new sortable_table('all', $baseurl, $columns, ['editactions', 'deleteactions']);

        // Primary speakers and their user records are fetched in two bulk queries
        // rather than two queries per row -- this listing has no pagination, so a
        // large conference would otherwise pay ~2N queries per page view.
        $primaries = [];
        $primaryusers = [];
        if ($submissions) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($submissions));
            foreach (
                $DB->get_records_select(
                    'confsubmissions_speaker',
                    "role = 'primary' AND submissionid $insql",
                    $inparams
                ) as $speaker
            ) {
                $primaries[(int) $speaker->submissionid] = $speaker;
            }
            $primaryuserids = array_filter(array_map(
                static fn($speaker) => (int) $speaker->userid,
                $primaries
            ));
            $namefields = implode(', ', array_merge(['id'], \core_user\fields::for_name()->get_required_fields()));
            $primaryusers = $primaryuserids
                ? $DB->get_records_list('user', 'id', $primaryuserids, '', $namefields)
                : [];
        }

        foreach ($submissions as $submission) {
            $primary = $primaries[(int) $submission->id] ?? null;
            $primaryname = '-';
            if ($primary) {
                if (!empty($primary->userid)) {
                    $primaryuser = $primaryusers[(int) $primary->userid] ?? null;
                    $primaryname = $primaryuser ? s(fullname($primaryuser)) : '-';
                } else if (!empty($primary->name)) {
                    $primaryname = format_string($primary->name);
                }
            }

            $viewurl = new moodle_url('/mod/confsubmissions/submission.php', [
                'id' => $cm->id,
                'submissionid' => $submission->id,
            ]);
            $cells = [
                'title'          => html_writer::link($viewurl, format_string($submission->title)),
                'primaryspeaker' => $primaryname,
                'track'          => self::track_name($submission, $tracknames),
                'type'           => $submission->submissiontypeid
                    ? ($typenames[$submission->submissiontypeid] ?? get_string('notype', 'mod_confsubmissions'))
                    : get_string('notype', 'mod_confsubmissions'),
                'status'         => get_string('status_' . $submission->status, 'mod_confsubmissions'),
                'timecreated'    => userdate($submission->timecreated),
            ];
            if ($caneditany) {
                $editurl = new moodle_url('/mod/confsubmissions/edit.php', [
                    'id'           => $cm->id,
                    'submissionid' => $submission->id,
                ]);
                $editanyactions = [html_writer::link($editurl, get_string('edit'))];
                if ($submission->status === 'withdrawn') {
                    $unwithdrawurl = new moodle_url($baseurl, ['unwithdraw' => $submission->id, 'sesskey' => sesskey()]);
                    $editanyactions[] = html_writer::link($unwithdrawurl, get_string('unwithdraw', 'mod_confsubmissions'));
                }
                $cells['editactions'] = implode(' | ', $editanyactions);
            }
            if ($candeleteany) {
                $deleteurl = new moodle_url($baseurl, ['delete' => $submission->id, 'sesskey' => sesskey()]);
                $cells['deleteactions'] = html_writer::link($deleteurl, get_string('delete'));
            }
            $table->add_row($cells, ['timecreated' => (int) $submission->timecreated]);
        }
        return $table;
    }

    /**
     * The activity's tracks (tracks.php).
     *
     * @param moodle_url $baseurl The page URL
     * @param \stdClass[] $tracks The tracks, in their configured order
     * @return sortable_table
     */
    public static function tracks(moodle_url $baseurl, array $tracks): sortable_table {
        global $OUTPUT;

        $table = new sortable_table('tracks', $baseurl, [
            'name'    => get_string('trackname', 'mod_confsubmissions'),
            'colour'  => get_string('trackcolour', 'mod_confsubmissions'),
            'icon'    => get_string('trackicon', 'mod_confsubmissions'),
            'actions' => html_writer::span(get_string('actions'), 'visually-hidden'),
        ], ['actions']);

        foreach ($tracks as $track) {
            $swatch = '';
            $colour = api::is_valid_colour($track->colour) ? $track->colour : '';
            if ($colour !== '') {
                // Re-checked here at the sink (regex ^#[0-9a-fA-F]{6}$) rather than trusting
                // the stored value: classes/api.php validates on write, but a restored backup
                // or a sibling plugin's write may not have gone through it (2026-10-28 audit F2).
                // Only a value that passes is interpolated into the inline style.
                $swatch = html_writer::tag('span', '', [
                    'class' => 'mod_confsubmissions-track-swatch',
                    'style' => 'display:inline-block;width:1em;height:1em;border-radius:2px;'
                        . 'vertical-align:middle;background-color:' . $colour . ';',
                    'title' => $colour,
                ]);
            }

            $editlink = $OUTPUT->action_icon(
                new moodle_url($baseurl, ['edit' => $track->id]),
                new pix_icon('t/edit', get_string('edittrack', 'mod_confsubmissions')),
                null,
                ['title' => get_string('edittrack', 'mod_confsubmissions')]
            );
            $deletelink = $OUTPUT->action_icon(
                new moodle_url($baseurl, ['delete' => $track->id, 'sesskey' => sesskey()]),
                new pix_icon('t/delete', get_string('delete')),
                null,
                ['title' => get_string('delete')]
            );

            $table->add_row([
                'name'    => format_string($track->name),
                'colour'  => $swatch,
                'icon'    => confsubmissions_render_track_icon($track->icon ?? null),
                'actions' => $editlink . ' ' . $deletelink,
            ], [
                'colour' => \core_text::strtolower($colour),
                'icon'   => (string) ($track->icon ?? ''),
            ]);
        }
        return $table;
    }

    /**
     * The activity's submission types (submissiontypes.php).
     *
     * @param moodle_url $baseurl The page URL
     * @param int $courseid The course, for its groups
     * @param \stdClass[] $types The types, in their configured order
     * @return sortable_table
     */
    public static function submission_types(moodle_url $baseurl, int $courseid, array $types): sortable_table {
        global $OUTPUT;

        $table = new sortable_table('types', $baseurl, [
            'name'        => get_string('submissiontypename', 'mod_confsubmissions'),
            'duration'    => get_string('submissiontypeduration', 'mod_confsubmissions'),
            'minspeakers' => get_string('minspeakers', 'mod_confsubmissions'),
            'opento'      => get_string('opento', 'mod_confsubmissions'),
            'actions'     => html_writer::span(get_string('actions'), 'visually-hidden'),
        ], ['actions']);

        $groupnames = array_map(
            static fn(\stdClass $group): string => format_string($group->name),
            groups_get_all_groups($courseid)
        );

        foreach ($types as $type) {
            $opento = get_string('opentoeveryone', 'mod_confsubmissions');
            if ($type->restricted) {
                $access = typeaccess::get((int) $type->id);
                $names = array_values(array_intersect_key($groupnames, array_flip($access['groups'])));
                foreach ($access['users'] as $accessuserid) {
                    $accessuser = \core_user::get_user($accessuserid);
                    if ($accessuser && !$accessuser->deleted) {
                        $names[] = s(fullname($accessuser));
                    }
                }
                $opento = $names ? implode(', ', $names) : get_string('opentonobody', 'mod_confsubmissions');
            }

            $togglelabel = get_string($type->enabled ? 'disable' : 'enable');
            $togglelink = $OUTPUT->action_icon(
                new moodle_url($baseurl, ['toggle' => $type->id, 'sesskey' => sesskey()]),
                new pix_icon($type->enabled ? 't/hide' : 't/show', $togglelabel),
                null,
                ['title' => $togglelabel]
            );
            $editlink = $OUTPUT->action_icon(
                new moodle_url($baseurl, ['edit' => $type->id]),
                new pix_icon('t/edit', get_string('editsubmissiontype', 'mod_confsubmissions')),
                null,
                ['title' => get_string('editsubmissiontype', 'mod_confsubmissions')]
            );
            $deletelink = $OUTPUT->action_icon(
                new moodle_url($baseurl, ['delete' => $type->id, 'sesskey' => sesskey()]),
                new pix_icon('t/delete', get_string('delete')),
                null,
                ['title' => get_string('delete')]
            );

            $table->add_row([
                'name'        => format_string($type->name)
                    . ($type->enabled ? '' : ' (' . get_string('submissiontypeoff', 'mod_confsubmissions') . ')'),
                'duration'    => get_string('numminutes', 'moodle', (int) $type->durationminutes),
                'minspeakers' => $type->minspeakers ?: '-',
                'opento'      => $opento,
                'actions'     => $togglelink . ' ' . $editlink . ' ' . $deletelink,
            ], [
                'duration'    => (int) $type->durationminutes,
                'minspeakers' => (int) $type->minspeakers,
            ], $type->enabled ? '' : 'dimmed_text');
        }
        return $table;
    }

    /**
     * The activity's optional fields (fields.php).
     *
     * @param moodle_url $baseurl The page URL
     * @param \stdClass[] $fields The fields, in their configured (form) order
     * @return sortable_table
     */
    public static function fields(moodle_url $baseurl, array $fields): sortable_table {
        global $OUTPUT;

        $table = new sortable_table('fields', $baseurl, [
            'name'     => get_string('fieldlabel', 'mod_confsubmissions'),
            'type'     => get_string('fieldtype', 'mod_confsubmissions'),
            'required' => get_string('fieldrequired', 'mod_confsubmissions'),
            'actions'  => html_writer::span(get_string('actions'), 'visually-hidden'),
        ], ['actions']);

        foreach ($fields as $field) {
            $editlink = $OUTPUT->action_icon(
                new moodle_url($baseurl, ['edit' => $field->id]),
                new pix_icon('t/edit', get_string('editfield', 'mod_confsubmissions')),
                null,
                ['title' => get_string('editfield', 'mod_confsubmissions')]
            );
            $deletelink = $OUTPUT->action_icon(
                new moodle_url($baseurl, ['delete' => $field->id, 'sesskey' => sesskey()]),
                new pix_icon('t/delete', get_string('delete')),
                null,
                ['title' => get_string('delete')]
            );

            $table->add_row([
                'name'     => format_string($field->name),
                'type'     => get_string('fieldtype_' . $field->type, 'mod_confsubmissions'),
                'required' => $field->required ? get_string('yes') : get_string('no'),
                'actions'  => $editlink . ' ' . $deletelink,
            ]);
        }
        return $table;
    }

    /**
     * The user or group overrides of the opening and closing dates (overrides.php).
     *
     * A date the override leaves to the activity shows "Not overridden" and sorts by the
     * activity's own date; 0 shows "No opening (closing) date".
     *
     * @param moodle_url $baseurl The page URL (with id and mode)
     * @param string $mode user or group
     * @param \stdClass[] $overrides Overrides; user ones carry the user's name fields, group ones
     *     the group's name as groupname, and every one an inactive flag
     * @param \stdClass $instance The confsubmissions record
     * @param int $courseid The course, for the user links
     * @param bool $canedit Whether to show the edit, duplicate and delete actions
     * @return sortable_table
     */
    public static function overrides(
        moodle_url $baseurl,
        string $mode,
        array $overrides,
        \stdClass $instance,
        int $courseid,
        bool $canedit
    ): sortable_table {
        global $OUTPUT;

        $columns = [
            'name' => $mode === 'group' ? get_string('group') : get_string('user'),
            'timeopen' => get_string('timeopen', 'mod_confsubmissions'),
            'timeclose' => get_string('timeclose', 'mod_confsubmissions'),
        ];
        if ($canedit) {
            $columns['actions'] = html_writer::span(get_string('actions'), 'visually-hidden');
        }
        $table = new sortable_table($mode . 'overrides', $baseurl, $columns, ['actions']);

        $editurl = new moodle_url('/mod/confsubmissions/overrideedit.php', ['id' => $baseurl->get_param('id')]);
        foreach ($overrides as $override) {
            if ($mode === 'group') {
                $name = format_string($override->groupname);
                $namekey = $name;
            } else {
                $fullname = fullname($override);
                $name = html_writer::link(
                    new moodle_url('/user/view.php', ['id' => $override->userid, 'course' => $courseid]),
                    s($fullname)
                );
                $namekey = $fullname;
            }
            if (!empty($override->inactive)) {
                $name .= ' *';
            }

            $cells = ['name' => $name];
            $keys = ['name' => $namekey];
            foreach (['timeopen' => 'noopen', 'timeclose' => 'noclose'] as $field => $none) {
                if ($override->$field === null) {
                    $cells[$field] = html_writer::span(get_string('notoverridden', 'mod_confsubmissions'), 'text-muted');
                    $keys[$field] = (int) $instance->$field;
                } else if ((int) $override->$field === 0) {
                    $cells[$field] = get_string($none, 'mod_confsubmissions');
                    $keys[$field] = 0;
                } else {
                    $cells[$field] = userdate((int) $override->$field);
                    $keys[$field] = (int) $override->$field;
                }
            }

            if ($canedit) {
                $cells['actions'] = $OUTPUT->action_icon(
                    new moodle_url($editurl, ['overrideid' => $override->id]),
                    new pix_icon('t/edit', get_string('edit')),
                    null,
                    ['title' => get_string('edit')]
                ) . ' ' . $OUTPUT->action_icon(
                    new moodle_url($editurl, ['overrideid' => $override->id, 'action' => 'duplicate']),
                    new pix_icon('t/copy', get_string('duplicate')),
                    null,
                    ['title' => get_string('duplicate')]
                ) . ' ' . $OUTPUT->action_icon(
                    new moodle_url($baseurl, ['delete' => $override->id, 'sesskey' => sesskey()]),
                    new pix_icon('t/delete', get_string('delete')),
                    null,
                    ['title' => get_string('delete')]
                );
            }

            $table->add_row($cells, $keys, !empty($override->inactive) ? 'dimmed_text' : '');
        }
        return $table;
    }

    /**
     * A submission's track name, or "No track".
     *
     * @param \stdClass $submission The submission
     * @param string[] $tracknames Track id => formatted name
     * @return string
     */
    protected static function track_name(\stdClass $submission, array $tracknames): string {
        return $submission->trackid
            ? ($tracknames[$submission->trackid] ?? '-')
            : get_string('notrack', 'mod_confsubmissions');
    }
}
