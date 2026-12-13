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
 * Defines the restore structure for mod_confsubmissions.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Needed for the track icon keys and the field types.
require_once(__DIR__ . '/../../lib.php');

/**
 * Structure step to restore one confsubmissions activity.
 *
 * process_submission() defines the 'confsubmissions_submission' id mapping that
 * mod_confprogram and mod_confscheduler both depend on to remap their own tables'
 * submissionid references -- since those sibling plugins resolve it via
 * get_mappingid('confsubmissions_submission', ...) from their own after_restore()
 * (restore processing order across activities in the same course is not guaranteed
 * until every activity's main structure step has completed), this mapping must be set
 * here unconditionally, even though it lives entirely within this plugin's own restore.
 */
class restore_confsubmissions_activity_structure_step extends restore_activity_structure_step {
    /**
     * Defines the confsubmissions activity structure for restore.
     *
     * @return array The restore_path_element[] paths, wrapped into standard activity structure
     */
    protected function define_structure() {
        $paths = [];
        $userinfo = $this->get_setting_value('userinfo');

        $paths[] = new restore_path_element('confsubmissions', '/activity/confsubmissions');
        $paths[] = new restore_path_element('confsubmissions_track', '/activity/confsubmissions/tracks/track');
        $paths[] = new restore_path_element(
            'confsubmissions_submissiontype',
            '/activity/confsubmissions/submissiontypes/submissiontype'
        );
        $paths[] = new restore_path_element(
            'confsubmissions_typeaccess',
            '/activity/confsubmissions/submissiontypes/submissiontype/typeaccesses/typeaccess'
        );
        $paths[] = new restore_path_element('confsubmissions_field', '/activity/confsubmissions/fields/field');
        $paths[] = new restore_path_element('confsubmissions_override', '/activity/confsubmissions/overrides/override');
        $paths[] = new restore_path_element(
            'confsubmissions_notiftemplate',
            '/activity/confsubmissions/notiftemplates/notiftemplate'
        );

        if ($userinfo) {
            $paths[] = new restore_path_element('confsubmissions_submission', '/activity/confsubmissions/submissions/submission');
            $paths[] = new restore_path_element(
                'confsubmissions_speaker',
                '/activity/confsubmissions/submissions/submission/speakers/speaker'
            );
            $paths[] = new restore_path_element(
                'confsubmissions_fieldval',
                '/activity/confsubmissions/submissions/submission/fieldvals/fieldval'
            );
            $paths[] = new restore_path_element(
                'confsubmissions_datepref',
                '/activity/confsubmissions/submissions/submission/dateprefs/datepref'
            );
        }

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restores the main confsubmissions instance record.
     *
     * @param array|stdClass $data The parsed confsubmissions element
     * @return void
     */
    protected function process_confsubmissions($data) {
        global $DB;

        $data = (object) $data;
        $data->course = $this->get_courseid();

        $data->timeopen = $this->apply_date_offset($data->timeopen);
        $data->timeclose = $this->apply_date_offset($data->timeclose);
        $data->conferencestart = $this->apply_date_offset($data->conferencestart);
        $data->conferenceend = $this->apply_date_offset($data->conferenceend);
        // Disableddates is a JSON array of {date, reason} objects embedded in a text
        // field since version 2026070800 (previously a comma-separated timestamp list).
        //
        // A backup made by a pre-2026070800 version carries the OLD comma-separated
        // format, which current code silently parses as "no disabled dates" -- so it
        // is normalised to the JSON shape here, reusing the exact conversion the
        // db/upgrade.php 2026070800 step applies to in-place data.
        $trimmeddisabled = trim((string) ($data->disableddates ?? ''));
        if ($trimmeddisabled !== '' && $trimmeddisabled[0] !== '[') {
            $olddates = array_map('intval', array_filter(explode(',', $trimmeddisabled), 'strlen'));
            $data->disableddates = json_encode(array_map(
                static fn(int $date): array => ['date' => $date, 'reason' => ''],
                $olddates
            ));
        }

        // Each disabled day moves with the conference dates above, so it still matches
        // a day of the restored instance's (offset) conference range (2026-10-28 audit
        // F5). apply_date_offset() adds one constant offset per restore; it is read off
        // a dummy timestamp because it leaves 0 unchanged.
        $data->disableddates = \mod_confsubmissions\api::shift_disabled_dates(
            $data->disableddates ?? null,
            (int) $this->apply_date_offset(1) - 1
        );

        $newitemid = $DB->insert_record('confsubmissions', $data);
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Restores a track, and records its old-to-new id mapping for
     * process_confsubmissions_submission() to resolve trackid against.
     *
     * @param array|stdClass $data The parsed track element
     * @return void
     */
    protected function process_confsubmissions_track($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->confsubmissions = $this->get_new_parentid('confsubmissions');
        // Cleaned as track_form cleans it (2026-12-05 preflight 3a).
        $data->name = clean_param($data->name ?? '', PARAM_TEXT);

        // A backup file is untrusted input: apply the same allowlists api::add_track()
        // enforces, since tracks.php puts the colour into an inline style (2026-10-28
        // audit F2). An invalid value is dropped rather than failing the restore.
        if (!\mod_confsubmissions\api::is_valid_colour($data->colour ?? null)) {
            $data->colour = null;
        }
        if (empty($data->icon) || !in_array($data->icon, confsubmissions_track_icon_keys(), true)) {
            $data->icon = null;
        }

        $newitemid = $DB->insert_record('confsubmissions_track', $data);
        $this->set_mapping('confsubmissions_track', $oldid, $newitemid);
    }

    /**
     * Restores a submission type, and records its old-to-new id mapping for
     * process_confsubmissions_submission() to resolve submissiontypeid against.
     *
     * @param array|stdClass $data The parsed submissiontype element
     * @return void
     */
    protected function process_confsubmissions_submissiontype($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->confsubmissions = $this->get_new_parentid('confsubmissions');
        // Same rule as api::validate_duration(): a positive whole number of minutes.
        $data->durationminutes = max(1, (int) ($data->durationminutes ?? 0));
        // Cleaned as submissiontype_form cleans them (2026-12-05 preflight 3a).
        $data->name = clean_param($data->name ?? '', PARAM_TEXT);
        foreach (['enabled', 'restricted'] as $flag) {
            if (isset($data->$flag)) {
                $data->$flag = empty($data->$flag) ? 0 : 1;
            }
        }

        // Backups made before these settings existed have none of them: the column defaults apply.
        if (isset($data->minspeakers)) {
            $data->minspeakers = max(0, (int) $data->minspeakers);
        }

        $newitemid = $DB->insert_record('confsubmissions_submissiontype', $data);
        $this->set_mapping('confsubmissions_submissiontype', $oldid, $newitemid);
    }

    /**
     * Restores a user or group a restricted submission type is open to. One that does not
     * exist in the destination is dropped; the type stays restricted.
     *
     * @param array|stdClass $data The parsed typeaccess element
     * @return void
     */
    protected function process_confsubmissions_typeaccess($data) {
        global $DB;

        $data = (object) $data;
        $record = (object) ['submissiontypeid' => $this->get_new_parentid('confsubmissions_submissiontype')];
        if (!empty($data->userid)) {
            $record->userid = $this->get_mappingid('user', $data->userid) ?: null;
        } else if (!empty($data->groupid)) {
            $record->groupid = $this->get_mappingid('group', $data->groupid) ?: null;
            if (
                !$record->groupid
                && $this->task->is_samesite()
                && $DB->record_exists('groups', ['id' => $data->groupid, 'courseid' => $this->get_courseid()])
            ) {
                // Duplicating the activity within its course restores no groups.
                $record->groupid = (int) $data->groupid;
            }
        }
        if (!empty($record->userid) || !empty($record->groupid)) {
            $DB->insert_record('confsubmissions_typeaccess', $record);
        }
    }

    /**
     * Restores a user or group override of the dates, as quiz does: a user override only with
     * user data, the user and group ids mapped, the dates moved with the course.
     *
     * @param array|stdClass $data The parsed override element
     * @return void
     */
    protected function process_confsubmissions_override($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;

        if (!$this->get_setting_value('userinfo') && $data->userid !== null) {
            return;
        }

        $data->confsubmissions = $this->get_new_parentid('confsubmissions');
        if ($data->userid !== null) {
            $data->userid = $this->get_mappingid('user', $data->userid) ?: null;
        }
        if ($data->groupid !== null) {
            $oldgroupid = (int) $data->groupid;
            $data->groupid = $this->get_mappingid('group', $oldgroupid) ?: null;
            if (
                !$data->groupid
                && $this->task->is_samesite()
                && $DB->record_exists('groups', ['id' => $oldgroupid, 'courseid' => $this->get_courseid()])
            ) {
                // Duplicating the activity within its course restores no groups.
                $data->groupid = $oldgroupid;
            }
        }
        if (empty($data->userid) && empty($data->groupid)) {
            return;
        }

        // Null keeps the activity's date and 0 is "no restriction": neither moves.
        foreach (['timeopen', 'timeclose'] as $field) {
            if ($data->$field !== null && (int) $data->$field !== 0) {
                $data->$field = $this->apply_date_offset($data->$field);
            }
        }

        $newitemid = $DB->insert_record('confsubmissions_override', $data);
        $this->set_mapping('confsubmissions_override', $oldid, $newitemid);
    }

    /**
     * Restores an optional field, and records its old-to-new id mapping for
     * process_confsubmissions_fieldval() to resolve fieldid against.
     *
     * @param array|stdClass $data The parsed field element
     * @return void
     */
    protected function process_confsubmissions_field($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->confsubmissions = $this->get_new_parentid('confsubmissions');
        // Same allowlist as api::add_field(); an unknown type falls back to plain text.
        if (!in_array($data->type ?? '', confsubmissions_field_types(), true)) {
            $data->type = 'text';
        }
        // Cleaned as field_form cleans them (2026-12-05 preflight 3a).
        $data->name = clean_param($data->name ?? '', PARAM_TEXT);
        $data->options = isset($data->options) ? clean_param($data->options, PARAM_TEXT) : null;
        $data->required = empty($data->required) ? 0 : 1;

        $newitemid = $DB->insert_record('confsubmissions_field', $data);
        $this->set_mapping('confsubmissions_field', $oldid, $newitemid);
    }

    /**
     * Restores a notification template.
     *
     * @param array|stdClass $data The parsed notiftemplate element
     * @return void
     */
    protected function process_confsubmissions_notiftemplate($data) {
        global $DB;

        $data = (object) $data;
        $data->confsubmissions = $this->get_new_parentid('confsubmissions');

        // Only the notification types this plugin sends, and a known text format
        // (2026-12-05 preflight 3a). The body stays HTML: notifications.php writes it
        // without cleaning, and restoring needs moodle/restore:restoreactivity, which
        // carries RISK_XSS like managenotifications.
        if (!in_array($data->notiftype ?? '', \mod_confsubmissions\local\notifier::NOTIF_TYPES, true)) {
            return;
        }
        $formats = [FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN];
        if (!in_array((string) ($data->bodyformat ?? ''), array_map('strval', $formats), true)) {
            $data->bodyformat = FORMAT_HTML;
        }
        $data->subject = clean_param($data->subject ?? '', PARAM_TEXT);

        $DB->insert_record('confsubmissions_notiftemplate', $data);
    }

    /**
     * Restores a submission, and records its old-to-new id mapping -- depended on by
     * mod_confprogram/mod_confscheduler's own restore steps, see this class's docblock.
     *
     * @param array|stdClass $data The parsed submission element
     * @return void
     */
    protected function process_confsubmissions_submission($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->confsubmissions = $this->get_new_parentid('confsubmissions');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            // The submitter did not come across with the backup: skip the submission
            // rather than store it with user id 0 (2026-12-05 preflight 3a). Its
            // speakers, answers and preferences have no parent mapping and are skipped too.
            return;
        }
        // Cleaned as submission_form cleans them.
        $data->title = clean_param($data->title ?? '', PARAM_TEXT);
        $data->abstract = clean_param($data->abstract ?? '', PARAM_TEXT);

        // Null (rather than 0/false) when the referenced track/type wasn't included in
        // this backup/restore -- matches the columns' own NOTNULL="false" schema, and
        // avoids silently pointing at an unrelated track/type that happens to share the
        // old numeric id in the destination site.
        $data->trackid = !empty($data->trackid) ? ($this->get_mappingid('confsubmissions_track', $data->trackid) ?: null) : null;
        $data->submissiontypeid = !empty($data->submissiontypeid)
            ? ($this->get_mappingid('confsubmissions_submissiontype', $data->submissiontypeid) ?: null)
            : null;

        // Status values from the backup file are checked against api::VALID_STATUSES
        // like api::set_status() does (2026-10-28 audit F2). statusbeforewithdraw
        // (backed up since 2026-11-10, audit F6) is only meaningful on a withdrawn row
        // and can never itself be 'withdrawn'; an older backup without it restores null,
        // which Unwithdraw treats as 'submitted'.
        $validstatuses = \mod_confsubmissions\api::VALID_STATUSES;
        if (!in_array($data->status ?? '', $validstatuses, true)) {
            $data->status = 'submitted';
        }
        $before = $data->statusbeforewithdraw ?? null;
        $data->statusbeforewithdraw = ($data->status === 'withdrawn' && in_array($before, $validstatuses, true)
            && $before !== 'withdrawn') ? $before : null;

        $newitemid = $DB->insert_record('confsubmissions_submission', $data);
        $this->set_mapping('confsubmissions_submission', $oldid, $newitemid);
    }

    /**
     * Restores a speaker attached to a submission.
     *
     * @param array|stdClass $data The parsed speaker element
     * @return void
     */
    protected function process_confsubmissions_speaker($data) {
        global $DB;

        $data = (object) $data;
        $data->submissionid = $this->get_new_parentid('confsubmissions_submission');
        if (!$data->submissionid) {
            return;
        }
        if (!empty($data->userid)) {
            $data->userid = $this->get_mappingid('user', $data->userid) ?: null;
        }
        // Cleaned as submission_form and api::sync_speakers() would (2026-12-05 preflight 3a).
        if (!in_array($data->role ?? '', ['primary', 'co-presenter'], true)) {
            $data->role = 'co-presenter';
        }
        $data->name = isset($data->name) ? clean_param($data->name, PARAM_TEXT) : null;
        $data->email = !empty($data->email) && validate_email($data->email) ? $data->email : null;

        $DB->insert_record('confsubmissions_speaker', $data);
    }

    /**
     * Restores a submitter's answer to an optional field.
     *
     * @param array|stdClass $data The parsed fieldval element
     * @return void
     */
    protected function process_confsubmissions_fieldval($data) {
        global $DB;

        $data = (object) $data;
        $data->submissionid = $this->get_new_parentid('confsubmissions_submission');
        if (!$data->submissionid) {
            return;
        }
        $newfieldid = $this->get_mappingid('confsubmissions_field', $data->fieldid);
        if (!$newfieldid) {
            // The field this answer belongs to wasn't included in this backup/restore
            // (or no longer exists) -- nothing to attach the answer to.
            return;
        }
        $data->fieldid = $newfieldid;

        $DB->insert_record('confsubmissions_fieldval', $data);
    }

    /**
     * Restores a submitter's preferred conference day for a submission.
     *
     * @param array|stdClass $data The parsed datepref element
     * @return void
     */
    protected function process_confsubmissions_datepref($data) {
        global $DB;

        $data = (object) $data;
        $data->submissionid = $this->get_new_parentid('confsubmissions_submission');
        if (!$data->submissionid) {
            return;
        }
        // Moved like the conference days and disabled days (api::shift_day(): whole
        // days, DST-safe), so a kept preference still matches a restored conference day.
        $data->prefdate = \mod_confsubmissions\api::shift_day(
            (int) $data->prefdate,
            (int) $this->apply_date_offset(1) - 1
        );

        $DB->insert_record('confsubmissions_datepref', $data);
    }

    /**
     * Restores files attached to the confsubmissions intro.
     *
     * @return void
     */
    protected function after_execute() {
        // Add confsubmissions related files, no need to match by itemname (just
        // internally handled context).
        $this->add_related_files('mod_confsubmissions', 'intro', null);
    }
}
