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
 * Library functions for mod_confsubmissions.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Returns the features this module supports.
 *
 * @param string $feature FEATURE_xx constant for requested feature
 * @return mixed True if module supports feature, false if not, null if doesn't know
 */
function confsubmissions_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO        => true,
        FEATURE_SHOW_DESCRIPTION => true,
        FEATURE_BACKUP_MOODLE2   => true,
        FEATURE_GRADE_HAS_GRADE  => false,
        FEATURE_MOD_PURPOSE      => MOD_PURPOSE_COLLABORATION,
        default                  => null,
    };
}

/**
 * The field types an organiser may choose for a dynamic optional field
 * (confsubmissions_field.type), in the order offered on fields.php. Revision round 1
 * follow-up (2026-07-04): replaces the previous fixed, closed set of three checkboxes
 * with organiser-named, organiser-typed fields -- inspired by (a deliberately smaller
 * subset of) mod_data's field type system, scoped to what a submission form realistically
 * needs rather than that module's full picture/file/latlong range.
 *
 * @return string[]
 */
function confsubmissions_field_types(): array {
    return ['text', 'textarea', 'menu', 'checkbox', 'date', 'number', 'url'];
}

/**
 * Returns the field type picker's options, keyed by machine key, for use in a select
 * element.
 *
 * @return array<string, string> Options keyed by type key
 */
function confsubmissions_field_type_options(): array {
    $options = [];
    foreach (confsubmissions_field_types() as $type) {
        $options[$type] = get_string('fieldtype_' . $type, 'mod_confsubmissions');
    }
    return $options;
}

/**
 * Splits a confsubmissions_field.options value (newline-separated) into a clean array
 * of non-empty choice strings, for a 'menu'-type field. Used both when rendering the
 * select element on the submission form and when validating fields.php's own form.
 *
 * @param string|null $options Raw newline-separated options text
 * @return string[] Non-empty, trimmed choices, in the order given
 */
function confsubmissions_parse_field_options(?string $options): array {
    if ($options === null || trim($options) === '') {
        return [];
    }

    $lines = preg_split('/\r\n|\r|\n/', $options);
    $lines = array_map('trim', $lines);

    return array_values(array_filter($lines, fn($line) => $line !== ''));
}

/**
 * The curated, fixed set of icon keys organisers may pick for a track
 * (confsubmissions_track.icon). Deliberately a closed allow-list rather than free
 * text or an uploaded asset: letting organisers upload arbitrary SVGs/images would be
 * an XSS/file-safety risk, so tracks are themed with a small set of safe, built-in
 * Font Awesome icons instead. Each key maps to a Font Awesome class via
 * str_replace('_', '-', $key) (e.g. 'chart_bar' -> 'fa-chart-bar').
 *
 * @return string[] Icon keys
 */
function confsubmissions_track_icon_keys(): array {
    return [
        'book', 'code', 'chart_bar', 'users', 'lightbulb', 'graduation_cap', 'flask',
        'laptop_code', 'comments', 'globe', 'shield_halved', 'rocket', 'puzzle_piece',
        'microphone', 'camera', 'paintbrush', 'wrench', 'leaf',
    ];
}

/**
 * Returns the track icon picker's options, keyed by machine key, for use in a select
 * element. Includes a '' => "None" option first.
 *
 * @return array<string, string> Options keyed by icon key (or '' for none)
 */
function confsubmissions_track_icon_options(): array {
    $options = ['' => get_string('trackicon_none', 'mod_confsubmissions')];
    foreach (confsubmissions_track_icon_keys() as $key) {
        $options[$key] = get_string('trackicon_' . $key, 'mod_confsubmissions');
    }
    return $options;
}

/**
 * Renders a track's icon as a Font Awesome <i> tag, or an empty string if the track
 * has no icon (or an icon value outside the allow-list, which should never happen for
 * data written through classes/api.php, but is defensively re-checked here too since
 * this renders directly into HTML).
 *
 * @param string|null $icon The confsubmissions_track.icon value
 * @return string HTML, or ''
 */
function confsubmissions_render_track_icon(?string $icon): string {
    if (empty($icon) || !in_array($icon, confsubmissions_track_icon_keys(), true)) {
        return '';
    }

    $faclass = 'fa-' . str_replace('_', '-', $icon);
    return html_writer::tag('i', '', ['class' => 'icon fa ' . $faclass, 'aria-hidden' => 'true']);
}

/**
 * Adds a new instance of the confsubmissions activity.
 *
 * @param stdClass $data Data from the settings form
 * @param mod_confsubmissions_mod_form|null $form The form instance
 * @return int The id of the newly inserted record
 */
function confsubmissions_add_instance(stdClass $data, ?mod_confsubmissions_mod_form $form = null) {
    global $DB;

    $data->timecreated  = time();
    $data->timemodified = $data->timecreated;

    if (!isset($data->intro)) {
        $data->intro = '';
    }
    if (!isset($data->introformat)) {
        $data->introformat = FORMAT_HTML;
    }

    $data->id = $DB->insert_record('confsubmissions', $data);

    // Calendar events for the opening and closing dates.
    // From the database: the form data may leave out fields that take their defaults.
    \mod_confsubmissions\local\overrides::update_calendar(
        $DB->get_record('confsubmissions', ['id' => $data->id], '*', MUST_EXIST),
        (int) ($data->coursemodule ?? 0) ?: null
    );

    return $data->id;
}

/**
 * Updates an existing instance of the confsubmissions activity.
 *
 * @param stdClass $data Data from the settings form
 * @param mod_confsubmissions_mod_form|null $form The form instance
 * @return bool
 */
function confsubmissions_update_instance(stdClass $data, ?mod_confsubmissions_mod_form $form = null) {
    global $DB;

    $data->timemodified = time();
    $data->id = $data->instance;

    $DB->update_record('confsubmissions', $data);

    // The activity's dates (and with them every override's calendar events) may have changed.
    \mod_confsubmissions\local\overrides::update_calendar(
        $DB->get_record('confsubmissions', ['id' => $data->id], '*', MUST_EXIST),
        (int) ($data->coursemodule ?? 0) ?: null
    );

    return true;
}

/**
 * Rebuilds the calendar events of one activity, of every activity in a course, or of every
 * activity on the site: core calls it after a restore and when events need refreshing.
 *
 * @param int $courseid The course, or 0 for all
 * @param stdClass|null $instance One confsubmissions record
 * @param stdClass|int|null $cm Its course module (unused: the instance is enough)
 * @return bool
 */
function confsubmissions_refresh_events($courseid = 0, $instance = null, $cm = null) {
    global $DB;

    if ($instance !== null) {
        if (!is_object($instance)) {
            $instance = $DB->get_record('confsubmissions', ['id' => $instance], '*', MUST_EXIST);
        }
        \mod_confsubmissions\local\overrides::update_calendar($instance);
        return true;
    }

    $conditions = $courseid ? ['course' => $courseid] : [];
    foreach ($DB->get_records('confsubmissions', $conditions) as $record) {
        \mod_confsubmissions\local\overrides::update_calendar($record);
    }
    return true;
}

/**
 * Returns the information cached for the course page: the description (when
 * "Display description on course page" is on) and the submissions open/close
 * dates read by \mod_confsubmissions\dates.
 *
 * @param stdClass $coursemodule The course_module record
 * @return cached_cm_info|false
 */
function confsubmissions_get_coursemodule_info($coursemodule) {
    global $DB;

    $instance = $DB->get_record(
        'confsubmissions',
        ['id' => $coursemodule->instance],
        'id, name, intro, introformat, timeopen, timeclose'
    );
    if (!$instance) {
        return false;
    }

    $result = new cached_cm_info();
    $result->name = $instance->name;

    // Defining this function switches off core's own intro fallback, so it is done here.
    if ($coursemodule->showdescription) {
        $result->content = format_module_intro('confsubmissions', $instance, $coursemodule->id, false);
    }

    if ($instance->timeopen) {
        $result->customdata['timeopen'] = (int) $instance->timeopen;
    }
    if ($instance->timeclose) {
        $result->customdata['timeclose'] = (int) $instance->timeclose;
    }

    return $result;
}

/**
 * Shows the viewer's own close date above and below the description on the course page.
 *
 * The description itself stays in the cached content (get_coursemodule_info); only the
 * date lines are added here, per user, because a user or group override can change them.
 * Nothing is added when the description is not shown or there is no close date.
 *
 * @param cm_info $cm The course module, for the user the course modinfo was built for
 */
function confsubmissions_cm_info_view(cm_info $cm): void {
    if (!$cm->showdescription) {
        return;
    }
    $userid = (int) $cm->get_modinfo()->get_user_id();
    $timeclose = \mod_confsubmissions\local\overrides::effective_dates((object) [
        'id' => (int) $cm->instance,
        'course' => (int) $cm->course,
        'timeopen' => (int) ($cm->customdata['timeopen'] ?? 0),
        'timeclose' => (int) ($cm->customdata['timeclose'] ?? 0),
    ], $userid)['timeclose'];
    if (!$timeclose) {
        return;
    }

    $label = get_string($timeclose > time() ? 'activitydate:closes' : 'activitydate:closed', 'core_course');
    $line = html_writer::div(
        html_writer::tag('strong', $label) . ' ' . userdate($timeclose, get_string('strftimedaydatetime', 'langconfig')),
        'mod_confsubmissions-coursepage-closedate'
    );
    $content = (string) $cm->content;
    // With an empty description the date is shown once rather than twice in a row.
    $cm->set_content(html_is_blank($content) ? $line : $line . $content . $line);
}

/**
 * Deletes an instance of the confsubmissions activity and all associated data.
 *
 * @param int $id The instance id
 * @return bool
 */
function confsubmissions_delete_instance($id) {
    global $DB;

    if (!$confsubmissions = $DB->get_record('confsubmissions', ['id' => $id])) {
        return false;
    }

    $submissionids = $DB->get_fieldset_select(
        'confsubmissions_submission',
        'id',
        'confsubmissions = ?',
        [$id]
    );

    if ($submissionids) {
        [$insql, $params] = $DB->get_in_or_equal($submissionids);
        $DB->delete_records_select('confsubmissions_fieldval', "submissionid $insql", $params);
        $DB->delete_records_select('confsubmissions_speaker', "submissionid $insql", $params);
        $DB->delete_records_select('confsubmissions_datepref', "submissionid $insql", $params);
    }

    $DB->delete_records('confsubmissions_submission', ['confsubmissions' => $id]);
    $DB->delete_records('confsubmissions_field', ['confsubmissions' => $id]);
    $DB->delete_records('confsubmissions_track', ['confsubmissions' => $id]);
    $DB->delete_records_select(
        'confsubmissions_typeaccess',
        'submissiontypeid IN (SELECT id FROM {confsubmissions_submissiontype} WHERE confsubmissions = ?)',
        [$id]
    );
    $DB->delete_records('confsubmissions_submissiontype', ['confsubmissions' => $id]);
    $DB->delete_records('confsubmissions_notiftemplate', ['confsubmissions' => $id]);
    $DB->delete_records(\mod_confsubmissions\local\overrides::TABLE, ['confsubmissions' => $id]);
    $DB->delete_records('event', ['modulename' => 'confsubmissions', 'instance' => $id]);

    $DB->delete_records('confsubmissions', ['id' => $id]);

    return true;
}

/**
 * Adds the confsubmissions-specific elements to the course reset form.
 *
 * @param MoodleQuickForm $mform The course reset form
 * @return void
 */
function confsubmissions_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'confsubmissionsheader', get_string('modulenameplural', 'confsubmissions'));
    $mform->addElement('advcheckbox', 'reset_confsubmissions_submissions', get_string('removesubmissions', 'confsubmissions'));
    $mform->addElement('advcheckbox', 'reset_confsubmissions_overrides', get_string('removealloverrides', 'confsubmissions'));
}

/**
 * Course reset form defaults.
 *
 * @param stdClass $course The course object
 * @return array
 */
function confsubmissions_reset_course_form_defaults($course) {
    return ['reset_confsubmissions_submissions' => 1, 'reset_confsubmissions_overrides' => 1];
}

/**
 * Removes every submission (and everything attached to one: speakers, optional-field
 * answers, date preferences) for every confsubmissions instance in a course, when a
 * teacher resets the course for reuse. Instance CONFIGURATION -- tracks, submission
 * types, optional fields, notification templates -- is deliberately left untouched,
 * matching the same "config survives a reset, user data doesn't" convention every core
 * activity module follows (e.g. mod_choice's options vs. its answers).
 *
 * Known limitation, documented rather than solved here: if an organiser resets ONLY
 * this activity (not the linked mod_confprogram/mod_confscheduler instances too), any
 * confprogram_decision/confprogram_favourite/confscheduler_slot row still referencing a
 * submissionid deleted here becomes an orphaned reference in that sibling plugin. This
 * does not corrupt anything (those tables have no real DB foreign key to enforce, and
 * every read path already tolerates a missing submission gracefully -- see
 * mod_confsubmissions\api::get_submission()'s null-return contract), but is worth
 * knowing: resetting the whole conference course normally means resetting all four
 * activities together anyway, which leaves nothing orphaned.
 *
 * @param stdClass $data The data submitted from the reset course form
 * @return array status array
 */
function confsubmissions_reset_userdata($data) {
    global $DB;

    $componentstr = get_string('modulenameplural', 'confsubmissions');
    $status = [];

    if (!empty($data->reset_confsubmissions_submissions)) {
        $confsubmissionsids = $DB->get_fieldset_select('confsubmissions', 'id', 'course = ?', [$data->courseid]);

        if ($confsubmissionsids) {
            [$insql, $params] = $DB->get_in_or_equal($confsubmissionsids);
            $submissionids = $DB->get_fieldset_select(
                'confsubmissions_submission',
                'id',
                "confsubmissions $insql",
                $params
            );

            if ($submissionids) {
                [$subinsql, $subparams] = $DB->get_in_or_equal($submissionids);
                $DB->delete_records_select('confsubmissions_speaker', "submissionid $subinsql", $subparams);
                $DB->delete_records_select('confsubmissions_fieldval', "submissionid $subinsql", $subparams);
                $DB->delete_records_select('confsubmissions_datepref', "submissionid $subinsql", $subparams);
            }

            $DB->delete_records_select('confsubmissions_submission', "confsubmissions $insql", $params);

            // The users a restricted submission type was opened to are personal data and
            // go with the submissions; its groups are configuration and stay (2026-12-05
            // preflight 7j).
            $DB->delete_records_select(
                'confsubmissions_typeaccess',
                "userid IS NOT NULL AND submissiontypeid IN (
                    SELECT id FROM {confsubmissions_submissiontype} WHERE confsubmissions $insql)",
                $params
            );
        }

        $status[] = [
            'component' => $componentstr,
            'item' => get_string('removesubmissions', 'confsubmissions'),
            'error' => false,
        ];
    }

    // User and group overrides of the dates, as quiz's reset_quiz_user_overrides and
    // reset_quiz_group_overrides together.
    if (!empty($data->reset_confsubmissions_overrides)) {
        \mod_confsubmissions\local\overrides::delete_where(
            'confsubmissions IN (SELECT id FROM {confsubmissions} WHERE course = :courseid)',
            ['courseid' => $data->courseid]
        );
        $status[] = [
            'component' => $componentstr,
            'item' => get_string('removealloverrides', 'confsubmissions'),
            'error' => false,
        ];
    }

    if (!empty($data->timeshift)) {
        // Overrides move with the activity's dates (quiz_reset_userdata() does the same);
        // null (not overridden) and 0 (no restriction) stay as they are.
        foreach (['timeopen', 'timeclose'] as $field) {
            $DB->execute(
                "UPDATE {confsubmissions_override}
                    SET $field = $field + :shift
                  WHERE $field IS NOT NULL AND $field <> 0
                        AND confsubmissions IN (SELECT id FROM {confsubmissions} WHERE course = :courseid)",
                ['shift' => $data->timeshift, 'courseid' => $data->courseid]
            );
        }

        // Any changes to the list of dates that needs to be rolled should be the same
        // during course restore and course reset (see MDL-9367, and
        // restore_confsubmissions_activity_structure_step::process_confsubmissions()'s
        // identical apply_date_offset() treatment of the same four columns).
        shift_course_mod_dates(
            'confsubmissions',
            ['timeopen', 'timeclose', 'conferencestart', 'conferenceend'],
            $data->timeshift,
            $data->courseid
        );

        // The disabled days (JSON in a text column) and any preferred days kept on
        // submissions move with the conference dates, as restore moves them, so they
        // still match a day of the shifted conference range (2026-10-28 audit F5).
        $instances = $DB->get_records('confsubmissions', ['course' => $data->courseid], '', 'id, disableddates');
        foreach ($instances as $instance) {
            $shifted = \mod_confsubmissions\api::shift_disabled_dates($instance->disableddates, (int) $data->timeshift);
            if ($shifted !== $instance->disableddates) {
                $DB->set_field('confsubmissions', 'disableddates', $shifted, ['id' => $instance->id]);
            }
        }
        if ($instances) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($instances), SQL_PARAMS_NAMED);
            $prefs = $DB->get_recordset_sql(
                "SELECT dp.id, dp.prefdate
                   FROM {confsubmissions_datepref} dp
                   JOIN {confsubmissions_submission} sub ON sub.id = dp.submissionid
                  WHERE sub.confsubmissions $insql",
                $params
            );
            foreach ($prefs as $pref) {
                $DB->set_field(
                    'confsubmissions_datepref',
                    'prefdate',
                    \mod_confsubmissions\api::shift_day((int) $pref->prefdate, (int) $data->timeshift),
                    ['id' => $pref->id]
                );
            }
            $prefs->close();
        }

        $status[] = [
            'component' => $componentstr,
            'item' => get_string('date'),
            'error' => false,
        ];

        confsubmissions_refresh_events($data->courseid);
    }

    return $status;
}

/**
 * Adds navigation nodes for this activity to the course navigation tree.
 *
 * A "My submissions" / "All submissions" split is rendered directly in
 * view.php. The only extra node added here is a link to track management,
 * for users who hold mod/confsubmissions:managetracks.
 *
 * @param navigation_node $navigation The navigation node to extend
 * @param stdClass $course The course object
 * @param stdClass $module The module instance record
 * @param cm_info $cm The course-module object
 */
function confsubmissions_extend_navigation(navigation_node $navigation, stdClass $course, stdClass $module, cm_info $cm) {
    $context = context_module::instance($cm->id);

    if (has_capability('mod/confsubmissions:managetracks', $context)) {
        $navigation->add(
            get_string('managetracks', 'mod_confsubmissions'),
            new moodle_url('/mod/confsubmissions/tracks.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'confsubmissionstracks'
        );
    }
}

/**
 * Adds the "Overrides" page to the activity's settings (the secondary navigation's "More"
 * menu), for users who manage overrides, as quiz_extend_settings_navigation() does.
 *
 * @param settings_navigation $settingsnav The settings navigation
 * @param navigation_node $node The activity's node
 */
function confsubmissions_extend_settings_navigation(settings_navigation $settingsnav, navigation_node $node) {
    $cm = $settingsnav->get_page()->cm;
    if (!$cm || !has_capability('mod/confsubmissions:manageoverrides', $settingsnav->get_page()->context)) {
        return;
    }
    $node->add(
        get_string('overrides', 'mod_confsubmissions'),
        new moodle_url('/mod/confsubmissions/overrides.php', ['id' => $cm->id]),
        navigation_node::TYPE_SETTING,
        null,
        'mod_confsubmissions_overrides',
        new pix_icon('i/calendar', '')
    );
}
