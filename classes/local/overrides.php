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

/**
 * User and group overrides of the call's opening and closing dates, as mod_quiz has them
 * (owner, 2026-12-13).
 *
 * The rule (mod_quiz's override_manager::get_effective_times() and quiz_update_events()):
 * a user's own override beats their groups' overrides; among group overrides the earliest
 * opening and the latest closing win, and a closing of 0 ("no closing date") beats any date;
 * a value an override leaves unset (null) falls back to the activity's own; 0 means "no
 * restriction" wherever it is stored.
 *
 * Every page and function that gates on, or shows, the opening or closing date asks this
 * class: effective_dates() or is_open().
 *
 * @package    mod_confsubmissions
 * @copyright  1999 onwards Martin Dougiamas {@link http://moodle.com}
 * @copyright  2024 Matthew Hilton <matthewhilton@catalyst-au.net>
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overrides {
    /** @var string The table. */
    public const TABLE = 'confsubmissions_override';

    /** @var string Calendar event type for the opening date. */
    public const EVENT_OPEN = 'open';

    /** @var string Calendar event type for the closing date. */
    public const EVENT_CLOSE = 'close';

    /**
     * The opening and closing dates that apply to one user.
     *
     * @param \stdClass $instance The confsubmissions record (id, course, timeopen, timeclose)
     * @param int $userid The user
     * @return array{timeopen: int, timeclose: int} 0 = no restriction
     */
    public static function effective_dates(\stdClass $instance, int $userid): array {
        global $DB;

        $useroverride = null;
        $groupoverrides = [];
        if ($userid > 0) {
            $useroverride = $DB->get_record(self::TABLE, ['confsubmissions' => $instance->id, 'userid' => $userid]) ?: null;
            // Every group the user is in, including those whose membership is hidden from the
            // viewer ("Membership is hidden"): without $includehidden, core drops them when the
            // member views their own dates, and the group's override never applied.
            $groupids = groups_get_user_groups((int) $instance->course, $userid, true)[0] ?? [];
            if ($groupids) {
                [$insql, $params] = $DB->get_in_or_equal(array_values($groupids), SQL_PARAMS_NAMED);
                $params['instanceid'] = $instance->id;
                $groupoverrides = $DB->get_records_select(
                    self::TABLE,
                    "confsubmissions = :instanceid AND groupid $insql",
                    $params
                );
            }
        }
        return self::resolve((int) $instance->timeopen, (int) $instance->timeclose, $useroverride, $groupoverrides);
    }

    /**
     * Applies overrides to the activity's own dates (the precedence rule, with no database).
     *
     * @param int $timeopen The activity's opening time (0 = none)
     * @param int $timeclose The activity's closing time (0 = none)
     * @param \stdClass|null $useroverride The user's own override, if any
     * @param \stdClass[] $groupoverrides The overrides of the user's groups
     * @return array{timeopen: int, timeclose: int}
     */
    public static function resolve(int $timeopen, int $timeclose, ?\stdClass $useroverride, array $groupoverrides): array {
        $open = $useroverride->timeopen ?? null;
        $close = $useroverride->timeclose ?? null;

        if ($open === null) {
            $opens = array_filter(array_column($groupoverrides, 'timeopen'), fn($t) => $t !== null);
            if ($opens) {
                // The earliest opening wins; 0 (no opening date) is the earliest of all.
                $open = min(array_map('intval', $opens));
            }
        }
        if ($close === null) {
            $closes = array_filter(array_column($groupoverrides, 'timeclose'), fn($t) => $t !== null);
            if ($closes) {
                $closes = array_map('intval', $closes);
                // The latest closing wins, and no closing date beats any date.
                $close = in_array(0, $closes, true) ? 0 : max($closes);
            }
        }

        return [
            'timeopen' => $open === null ? $timeopen : (int) $open,
            'timeclose' => $close === null ? $timeclose : (int) $close,
        ];
    }

    /**
     * Whether the call is open for one user now.
     *
     * @param \stdClass $instance The confsubmissions record
     * @param int $userid The user
     * @param int|null $now The time to check; defaults to now
     * @return bool
     */
    public static function is_open(\stdClass $instance, int $userid, ?int $now = null): bool {
        $now = $now ?? time();
        $dates = self::effective_dates($instance, $userid);
        return ($dates['timeopen'] == 0 || $now >= $dates['timeopen'])
            && ($dates['timeclose'] == 0 || $now < $dates['timeclose']);
    }

    /**
     * One override of this activity. An id from another activity is refused.
     *
     * @param \stdClass $instance The confsubmissions record
     * @param int $overrideid The override id from the request
     * @return \stdClass
     * @throws \moodle_exception When the id is not an override of this activity
     */
    public static function get_override(\stdClass $instance, int $overrideid): \stdClass {
        global $DB;

        $override = $DB->get_record(self::TABLE, ['id' => $overrideid, 'confsubmissions' => $instance->id]);
        if (!$override) {
            throw new \moodle_exception('invalidrecord', 'error', '', self::TABLE);
        }
        return $override;
    }

    /**
     * Whether the current user sees every group of the course here.
     *
     * Group overrides use the course's groups whatever the activity's group mode; under
     * separate groups an organiser without moodle/site:accessallgroups sees only their own.
     *
     * @param \cm_info $cm The course module
     * @param \context_module $context Its context
     * @return bool
     */
    public static function sees_all_groups(\cm_info $cm, \context_module $context): bool {
        return groups_get_activity_groupmode($cm) != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $context);
    }

    /**
     * The groups the current user may give an override, by id.
     *
     * @param \cm_info $cm The course module
     * @param \context_module $context Its context
     * @return \stdClass[] Group records keyed by id
     */
    public static function allowed_groups(\cm_info $cm, \context_module $context): array {
        global $USER;

        if (self::sees_all_groups($cm, $context)) {
            return groups_get_all_groups((int) $cm->course);
        }
        return groups_get_all_groups((int) $cm->course, (int) $USER->id);
    }

    /**
     * The users the current user may give an override: enrolled (active) in the course, able
     * to submit, able to reach the activity, and in a group the current user sees.
     *
     * @param \cm_info $cm The course module
     * @param \context_module $context Its context
     * @return \stdClass[] User records (id and name fields) keyed by id, by name
     */
    public static function allowed_users(\cm_info $cm, \context_module $context): array {
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $users = get_enrolled_users(
            $context,
            'mod/confsubmissions:submit',
            0,
            'u.id, ' . $namefields,
            'u.lastname, u.firstname, u.id',
            0,
            0,
            true
        );

        if (!self::sees_all_groups($cm, $context)) {
            $groups = self::allowed_groups($cm, $context);
            $members = $groups ? groups_get_groups_members(array_keys($groups), null, 'u.id') : [];
            $users = array_intersect_key($users, $members);
        }

        $info = new \core_availability\info_module($cm);
        return $info->filter_user_list($users);
    }

    /**
     * Whether the current user may see (and so manage) a user's override: the user is
     * enrolled in the course and, under separate groups without accessallgroups, shares a
     * group with the current user.
     *
     * @param \cm_info $cm The course module
     * @param \context_module $context Its context
     * @param int $userid The override's user
     * @return bool
     */
    public static function sees_user(\cm_info $cm, \context_module $context, int $userid): bool {
        if (!is_enrolled($context, $userid)) {
            return false;
        }
        if (self::sees_all_groups($cm, $context)) {
            return true;
        }
        $groups = self::allowed_groups($cm, $context);
        return $groups && array_key_exists($userid, groups_get_groups_members(array_keys($groups), null, 'u.id'));
    }

    /**
     * Refuses an existing override whose user or group the current user may not see: the
     * rule for editing, duplicating and deleting one by id.
     *
     * @param \cm_info $cm The course module
     * @param \context_module $context Its context
     * @param \stdClass $override The override, from get_override()
     * @throws \moodle_exception error:overrideuser or error:overridegroup
     */
    public static function require_can_manage(\cm_info $cm, \context_module $context, \stdClass $override): void {
        if ($override->userid !== null) {
            if (!self::sees_user($cm, $context, (int) $override->userid)) {
                throw new \moodle_exception('error:overrideuser', 'mod_confsubmissions');
            }
        } else if (!array_key_exists((int) $override->groupid, self::allowed_groups($cm, $context))) {
            throw new \moodle_exception('error:overridegroup', 'mod_confsubmissions');
        }
    }

    /**
     * Saves an override (new, edited or duplicated) after checking everything the request
     * names, then logs it and refreshes the calendar.
     *
     * $data->id names an existing override to update (its user or group stays); without it
     * exactly one of $data->userid and $data->groupid names the target. timeopen and
     * timeclose are the dates wanted; a value equal to the activity's own is stored as null
     * (not overridden), as quiz does.
     *
     * @param \stdClass $instance The confsubmissions record
     * @param \cm_info $cm The course module
     * @param \context_module $context Its context
     * @param \stdClass $data id?, userid?, groupid?, timeopen, timeclose
     * @return int The override id
     * @throws \moodle_exception On any target or value this user may not save
     */
    public static function save(\stdClass $instance, \cm_info $cm, \context_module $context, \stdClass $data): int {
        global $DB;

        require_capability('mod/confsubmissions:manageoverrides', $context);

        $record = (object) ['confsubmissions' => (int) $instance->id];
        $existing = !empty($data->id) ? self::get_override($instance, (int) $data->id) : null;
        if ($existing) {
            $record->id = (int) $existing->id;
            $record->userid = $existing->userid === null ? null : (int) $existing->userid;
            $record->groupid = $existing->groupid === null ? null : (int) $existing->groupid;
        } else {
            $record->userid = !empty($data->userid) ? (int) $data->userid : null;
            $record->groupid = !empty($data->groupid) ? (int) $data->groupid : null;
        }
        if (($record->userid === null) === ($record->groupid === null)) {
            throw new \moodle_exception('error:overridetarget', 'mod_confsubmissions');
        }

        // A new override's target must be one this organiser may see and, for a user, one
        // enrolled here who can submit. An existing one keeps its target; the organiser must
        // still see it (a user who has since lost :submit keeps an override that does nothing).
        if ($record->userid !== null) {
            $ok = $existing
                ? self::sees_user($cm, $context, $record->userid)
                : array_key_exists($record->userid, self::allowed_users($cm, $context));
            if (!$ok) {
                throw new \moodle_exception('error:overrideuser', 'mod_confsubmissions');
            }
        } else if (!array_key_exists($record->groupid, self::allowed_groups($cm, $context))) {
            throw new \moodle_exception('error:overridegroup', 'mod_confsubmissions');
        }

        // One override per user or group.
        $field = $record->userid !== null ? 'userid' : 'groupid';
        $select = "confsubmissions = :instanceid AND $field = :target" . ($existing ? ' AND id <> :id' : '');
        $params = ['instanceid' => $instance->id, 'target' => $record->$field, 'id' => $record->id ?? 0];
        if ($DB->record_exists_select(self::TABLE, $select, $params)) {
            throw new \moodle_exception('error:overrideexists', 'mod_confsubmissions');
        }

        $timeopen = (int) ($data->timeopen ?? 0);
        $timeclose = (int) ($data->timeclose ?? 0);
        if ($timeopen && $timeclose && $timeclose < $timeopen) {
            throw new \moodle_exception('error:closebeforeopen', 'mod_confsubmissions');
        }
        $record->timeopen = $timeopen == (int) $instance->timeopen ? null : $timeopen;
        $record->timeclose = $timeclose == (int) $instance->timeclose ? null : $timeclose;
        if ($record->timeopen === null && $record->timeclose === null) {
            throw new \moodle_exception('error:overridenochange', 'mod_confsubmissions');
        }

        if ($existing) {
            $DB->update_record(self::TABLE, $record);
            $crud = 'updated';
        } else {
            $record->id = $DB->insert_record(self::TABLE, $record);
            $crud = 'created';
        }

        self::trigger($crud, $record, $instance, $context);
        self::update_calendar($instance);

        return (int) $record->id;
    }

    /**
     * Deletes one override, logs it and refreshes the calendar.
     *
     * @param \stdClass $instance The confsubmissions record
     * @param \context_module $context Its context
     * @param \stdClass $override The override, from get_override()
     */
    public static function delete(\stdClass $instance, \context_module $context, \stdClass $override): void {
        global $DB;

        require_capability('mod/confsubmissions:manageoverrides', $context);
        if ((int) $override->confsubmissions !== (int) $instance->id) {
            throw new \moodle_exception('invalidrecord', 'error', '', self::TABLE);
        }
        $cm = get_fast_modinfo((int) $instance->course)->get_cm((int) $context->instanceid);
        self::require_can_manage($cm, $context, $override);

        $DB->delete_records(self::TABLE, ['id' => $override->id]);
        self::trigger('deleted', $override, $instance, $context);
        self::update_calendar($instance);
    }

    /**
     * Deletes overrides chosen by a select, with their calendar events, without logging
     * (activity deletion, course reset, a deleted group or user), as quiz does.
     *
     * @param string $select SQL on the override table
     * @param array $params Its parameters
     */
    public static function delete_where(string $select, array $params): void {
        global $DB;

        $overrides = $DB->get_records_select(self::TABLE, $select, $params, '', 'id, confsubmissions');
        if (!$overrides) {
            return;
        }
        $DB->delete_records_list(self::TABLE, 'id', array_keys($overrides));
        foreach (array_unique(array_column($overrides, 'confsubmissions')) as $instanceid) {
            $instance = $DB->get_record('confsubmissions', ['id' => $instanceid]);
            if ($instance) {
                self::update_calendar($instance);
            }
        }
    }

    /**
     * Deletes a user's overrides in every activity of one course (unenrolled) or everywhere
     * (deleted).
     *
     * @param int $userid The user
     * @param int|null $courseid The course, or null for all courses
     */
    public static function delete_for_user(int $userid, ?int $courseid = null): void {
        $select = 'userid = :userid';
        $params = ['userid' => $userid];
        if ($courseid !== null) {
            $select .= ' AND confsubmissions IN (SELECT id FROM {confsubmissions} WHERE course = :courseid)';
            $params['courseid'] = $courseid;
        }
        self::delete_where($select, $params);
    }

    /**
     * Rebuilds an activity's calendar events: one opening and one closing event for the
     * activity, and one per date each override sets, so every user's calendar shows the
     * dates that apply to them (quiz_update_events()). Existing rows are reused by
     * (user, group, type); leftovers are deleted.
     *
     * @param \stdClass $instance The confsubmissions record
     * @param int|null $cmid The course module id; needed inside add_instance(), where the
     *     course module does not point at the instance yet
     */
    public static function update_calendar(\stdClass $instance, ?int $cmid = null): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');

        $oldevents = [];
        foreach ($DB->get_records('event', ['modulename' => 'confsubmissions', 'instance' => $instance->id], 'id ASC') as $old) {
            $oldevents[(int) $old->userid . '/' . (int) $old->groupid . '/' . $old->eventtype][] = $old;
        }

        if (!$cmid) {
            $cm = get_coursemodule_from_instance('confsubmissions', $instance->id, $instance->course);
            if (!$cm) {
                return;
            }
            $cmid = (int) $cm->id;
        }
        $visible = instance_is_visible('confsubmissions', $instance);
        $description = format_module_intro('confsubmissions', $instance, $cmid, false);
        $grouppriorities = self::group_priorities((int) $instance->id);

        $overrides = $DB->get_records(self::TABLE, ['confsubmissions' => $instance->id], 'id ASC');
        // The activity's own dates first, as quiz does.
        array_unshift($overrides, (object) [
            'id' => 0,
            'userid' => null,
            'groupid' => null,
            'timeopen' => (int) $instance->timeopen,
            'timeclose' => (int) $instance->timeclose,
        ]);

        $name = format_string($instance->name, true, ['context' => \context_module::instance($cmid)]);
        foreach ($overrides as $override) {
            $userid = (int) ($override->userid ?? 0);
            $groupid = (int) ($override->groupid ?? 0);
            if ($groupid) {
                $groupname = groups_get_group_name($groupid);
                if ($groupname === false) {
                    continue;
                }
                $eventname = get_string(
                    'overridegroupeventname',
                    'mod_confsubmissions',
                    (object) ['name' => $name, 'group' => $groupname]
                );
            } else if ($userid) {
                $eventname = get_string('overrideusereventname', 'mod_confsubmissions', $name);
            } else {
                $eventname = $name;
            }

            $dates = [self::EVENT_OPEN => $override->timeopen, self::EVENT_CLOSE => $override->timeclose];
            foreach ($dates as $type => $time) {
                // An override adds an event only for a date it sets; 0 is "no date" and has none.
                if ($time === null || !(int) $time) {
                    continue;
                }
                $event = (object) [
                    'type' => CALENDAR_EVENT_TYPE_STANDARD,
                    'name' => get_string(
                        $type === self::EVENT_OPEN ? 'calendaropens' : 'calendarcloses',
                        'mod_confsubmissions',
                        $eventname
                    ),
                    'description' => $description,
                    'format' => FORMAT_HTML,
                    // Core shows a user's own override event only when its course id is 0.
                    'courseid' => $userid ? 0 : (int) $instance->course,
                    'groupid' => $groupid,
                    'userid' => $userid,
                    'modulename' => 'confsubmissions',
                    'instance' => (int) $instance->id,
                    'eventtype' => $type,
                    'timestart' => (int) $time,
                    'timesort' => (int) $time,
                    'timeduration' => 0,
                    'visible' => $visible,
                    'priority' => null,
                ];
                if ($userid) {
                    $event->priority = CALENDAR_EVENT_USER_OVERRIDE_PRIORITY;
                } else if ($groupid) {
                    $event->priority = $grouppriorities[$type][(int) $time] ?? null;
                }
                $key = $userid . '/' . $groupid . '/' . $type;
                if (!empty($oldevents[$key])) {
                    $event->id = array_shift($oldevents[$key])->id;
                }
                \calendar_event::create($event, false);
            }
        }

        foreach ($oldevents as $leftovers) {
            foreach ($leftovers as $old) {
                \calendar_event::load($old)->delete();
            }
        }
    }

    /**
     * The calendar priority of each group override date: the earliest opening and the latest
     * closing come first (1), as quiz_get_group_override_priorities().
     *
     * @param int $instanceid The activity
     * @return array{open: array<int, int>, close: array<int, int>}
     */
    protected static function group_priorities(int $instanceid): array {
        global $DB;

        $rows = $DB->get_records_select(
            self::TABLE,
            'confsubmissions = ? AND groupid IS NOT NULL',
            [$instanceid],
            '',
            'id, timeopen, timeclose'
        );
        $opens = array_unique(array_map('intval', array_filter(array_column($rows, 'timeopen'), fn($t) => $t !== null)));
        $closes = array_unique(array_map('intval', array_filter(array_column($rows, 'timeclose'), fn($t) => $t !== null)));
        sort($opens);
        rsort($closes);
        return [
            self::EVENT_OPEN => $opens ? array_combine($opens, range(1, count($opens))) : [],
            self::EVENT_CLOSE => $closes ? array_combine($closes, range(1, count($closes))) : [],
        ];
    }

    /**
     * Logs a created, updated or deleted override.
     *
     * @param string $crud created, updated or deleted
     * @param \stdClass $override The override
     * @param \stdClass $instance The confsubmissions record
     * @param \context_module $context Its context
     */
    protected static function trigger(string $crud, \stdClass $override, \stdClass $instance, \context_module $context): void {
        $params = [
            'objectid' => $override->id,
            'context' => $context,
            'other' => ['confsubmissionsid' => (int) $instance->id],
        ];
        if (!empty($override->userid)) {
            $class = '\\mod_confsubmissions\\event\\user_override_' . $crud;
            $params['relateduserid'] = (int) $override->userid;
        } else {
            $class = '\\mod_confsubmissions\\event\\group_override_' . $crud;
            $params['other']['groupid'] = (int) $override->groupid;
        }
        $class::create($params)->trigger();
    }
}
