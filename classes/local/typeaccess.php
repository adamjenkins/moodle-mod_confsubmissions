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

use mod_confsubmissions\api;

/**
 * Who may submit to a submission type: a type can be switched off, and can be restricted
 * to chosen users and course groups. None of this touches existing submissions; it only
 * decides which types a submitter may choose.
 *
 * A type's restricted flag is stored separately from its list of users and groups, so a
 * list that empties itself (a deleted group, a privacy deletion, a restore without
 * users) leaves the type open to nobody rather than to everybody.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class typeaccess {
    /**
     * The submission types of an instance that a user may choose, in sort order.
     *
     * @param int $cmid The course-module id
     * @param int $userid The submitter
     * @param int $keepid A type to include regardless: the one a submission being edited already has
     * @return \stdClass[] Submission type records, keyed by id
     */
    public static function available(int $cmid, int $userid, int $keepid = 0): array {
        return array_filter(
            api::get_submission_types($cmid),
            static fn(\stdClass $type): bool => (int) $type->id === $keepid || self::can_use($type, $userid)
        );
    }

    /**
     * Whether a user may submit to a type: it is enabled and, if restricted, the user is
     * one of its chosen users or a member of one of its chosen groups.
     *
     * @param \stdClass $type A confsubmissions_submissiontype record
     * @param int $userid The submitter
     * @return bool
     */
    public static function can_use(\stdClass $type, int $userid): bool {
        if (!$type->enabled) {
            return false;
        }
        if (!$type->restricted) {
            return true;
        }
        $access = self::get((int) $type->id);
        if (in_array($userid, $access['users'], true)) {
            return true;
        }
        foreach ($access['groups'] as $groupid) {
            if (groups_is_member($groupid, $userid)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The users and groups a type is restricted to.
     *
     * @param int $typeid The confsubmissions_submissiontype id
     * @return array{users: int[], groups: int[]}
     */
    public static function get(int $typeid): array {
        global $DB;

        $access = ['users' => [], 'groups' => []];
        foreach ($DB->get_records('confsubmissions_typeaccess', ['submissiontypeid' => $typeid], 'id') as $row) {
            if (!empty($row->userid)) {
                $access['users'][] = (int) $row->userid;
            } else if (!empty($row->groupid)) {
                $access['groups'][] = (int) $row->groupid;
            }
        }
        return $access;
    }

    /**
     * Saves a type's switches and its restriction.
     *
     * @param int $typeid The confsubmissions_submissiontype id
     * @param bool $enabled Whether new submissions may choose it
     * @param int $minspeakers The fewest speakers a submission of this type may have (0 for no minimum)
     * @param bool $restricted Whether only the given users and groups may choose it
     * @param array $userids The user ids, used only when restricted
     * @param array $groupids The group ids, used only when restricted
     * @return void
     */
    public static function save(
        int $typeid,
        bool $enabled,
        int $minspeakers,
        bool $restricted,
        array $userids = [],
        array $groupids = []
    ): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        $DB->update_record('confsubmissions_submissiontype', (object) [
            'id'          => $typeid,
            'enabled'     => (int) $enabled,
            'minspeakers' => max(0, $minspeakers),
            'restricted'  => (int) $restricted,
        ]);
        $DB->delete_records('confsubmissions_typeaccess', ['submissiontypeid' => $typeid]);
        if ($restricted) {
            foreach (['userid' => $userids, 'groupid' => $groupids] as $field => $ids) {
                foreach (array_unique(array_filter(array_map('intval', $ids))) as $id) {
                    $DB->insert_record('confsubmissions_typeaccess', (object) [
                        'submissiontypeid' => $typeid,
                        $field             => $id,
                    ]);
                }
            }
        }
        $transaction->allow_commit();
    }

    /**
     * Switches a type on or off.
     *
     * @param int $typeid The confsubmissions_submissiontype id
     * @param bool $enabled Whether new submissions may choose it
     * @return void
     */
    public static function set_enabled(int $typeid, bool $enabled): void {
        global $DB;

        $DB->set_field('confsubmissions_submissiontype', 'enabled', (int) $enabled, ['id' => $typeid]);
    }

    /**
     * A type's name as shown in the submission form, with its minimum number of speakers.
     *
     * @param \stdClass $type A confsubmissions_submissiontype record
     * @return string
     */
    public static function label(\stdClass $type): string {
        $name = format_string($type->name);
        if ((int) $type->minspeakers > 1) {
            return get_string('submissiontypewithminimum', 'mod_confsubmissions', (object) [
                'name'  => $name,
                'count' => (int) $type->minspeakers,
            ]);
        }
        return $name;
    }

    /**
     * How many different people a submission's speaker rows name.
     *
     * @param array $speakers Rows as returned by submission_form::extract_speakers()
     * @return int
     */
    public static function count_speakers(array $speakers): int {
        $keys = [];
        foreach ($speakers as $speaker) {
            if (!empty($speaker['userid'])) {
                $keys['u' . (int) $speaker['userid']] = true;
            } else if (trim((string) ($speaker['name'] ?? '')) !== '') {
                $keys['m' . \core_text::strtolower(trim($speaker['name']) . '|' . ($speaker['email'] ?? ''))] = true;
            }
        }
        return count($keys);
    }
}
