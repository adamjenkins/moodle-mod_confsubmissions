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
 * Test data generator for mod_confsubmissions.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Test data generator for mod_confsubmissions.
 *
 * create_module('confsubmissions', ...) delegates to confsubmissions_add_instance() via the
 * parent class; tracks and submissions are created here (also for Behat, through
 * behat_mod_confsubmissions_generator).
 */
class mod_confsubmissions_generator extends testing_module_generator {
    /**
     * Creates a track.
     *
     * @param array $record confsubmissionsid and name; colour and icon optional
     * @return int The track id
     */
    public function create_track(array $record): int {
        return \mod_confsubmissions\api::add_track(
            (int) $record['confsubmissionsid'],
            (string) $record['name'],
            $record['colour'] ?? null,
            $record['icon'] ?? null
        );
    }

    /**
     * Creates a submission, with its owner as primary speaker.
     *
     * @param array $record confsubmissionsid, userid and title; abstract, status, timecreated
     *     and track (a track name in the same activity) optional
     * @return int The submission id
     */
    public function create_submission(array $record): int {
        global $DB;

        $instanceid = (int) $record['confsubmissionsid'];
        $trackid = null;
        if (!empty($record['track'])) {
            $trackid = (int) $DB->get_field(
                'confsubmissions_track',
                'id',
                ['confsubmissions' => $instanceid, 'name' => $record['track']],
                MUST_EXIST
            );
        }
        $time = (int) ($record['timecreated'] ?? time());
        $id = (int) $DB->insert_record('confsubmissions_submission', (object) [
            'confsubmissions' => $instanceid,
            'userid'          => (int) $record['userid'],
            'title'           => (string) $record['title'],
            'abstract'        => (string) ($record['abstract'] ?? ''),
            'trackid'         => $trackid,
            'status'          => $record['status'] ?? 'submitted',
            'timecreated'     => $time,
            'timemodified'    => $time,
        ]);
        \mod_confsubmissions\api::sync_speakers($id, [['userid' => (int) $record['userid']]]);
        return $id;
    }

    /**
     * Creates a user or group override of the dates directly (no capability or target
     * checks: those are \mod_confsubmissions\local\overrides::save()'s, tested there), and
     * refreshes the activity's calendar events.
     *
     * @param array $record confsubmissionsid, and userid or groupid; timeopen and timeclose
     *     optional (missing or null = the activity's own)
     * @return int The override id
     */
    public function create_override(array $record): int {
        global $DB;

        $id = (int) $DB->insert_record(\mod_confsubmissions\local\overrides::TABLE, (object) [
            'confsubmissions' => (int) $record['confsubmissionsid'],
            'userid' => isset($record['userid']) ? (int) $record['userid'] : null,
            'groupid' => isset($record['groupid']) ? (int) $record['groupid'] : null,
            'timeopen' => isset($record['timeopen']) ? (int) $record['timeopen'] : null,
            'timeclose' => isset($record['timeclose']) ? (int) $record['timeclose'] : null,
        ]);
        \mod_confsubmissions\local\overrides::update_calendar(
            $DB->get_record('confsubmissions', ['id' => $record['confsubmissionsid']], '*', MUST_EXIST)
        );
        return $id;
    }
}
