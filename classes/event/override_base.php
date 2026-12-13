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

namespace mod_confsubmissions\event;

/**
 * Shared parts of the user and group override events, as mod_quiz's override events.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int confsubmissionsid: the activity's instance id.
 *      - int groupid: the group, for a group override.
 * }
 *
 * @package    mod_confsubmissions
 * @copyright  2014 Mark Nelson <markn@moodle.com>
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class override_base extends \core\event\base {
    /** @var string c, u or d; set by each event. */
    protected const CRUD = 'c';

    /** @var bool Whether the override is a group's (else a user's). */
    protected const GROUP = false;

    /**
     * Init method.
     */
    protected function init() {
        $this->data['objecttable'] = 'confsubmissions_override';
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Returns description of what happened.
     *
     * @return string
     */
    public function get_description() {
        $verb = ['c' => 'created', 'u' => 'updated', 'd' => 'deleted'][static::CRUD];
        $target = static::GROUP
            ? "the group with id '{$this->other['groupid']}'"
            : "the user with id '{$this->relateduserid}'";
        return "The user with id '$this->userid' $verb the override with id '$this->objectid' for the conference " .
            "submissions activity with course module id '$this->contextinstanceid' for $target.";
    }

    /**
     * Returns relevant URL.
     *
     * @return \moodle_url
     */
    public function get_url() {
        if (static::CRUD === 'd') {
            return new \moodle_url('/mod/confsubmissions/overrides.php', [
                'id' => $this->contextinstanceid,
                'mode' => static::GROUP ? 'group' : 'user',
            ]);
        }
        return new \moodle_url('/mod/confsubmissions/overrideedit.php', [
            'id' => $this->contextinstanceid,
            'overrideid' => $this->objectid,
        ]);
    }

    /**
     * Custom validation.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();

        if (!static::GROUP && !isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
        if (static::GROUP && !isset($this->other['groupid'])) {
            throw new \coding_exception('The \'groupid\' value must be set in other.');
        }
        if (!isset($this->other['confsubmissionsid'])) {
            throw new \coding_exception('The \'confsubmissionsid\' value must be set in other.');
        }
    }

    /**
     * How restore maps the object id.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'confsubmissions_override', 'restore' => 'confsubmissions_override'];
    }

    /**
     * How restore maps the values in other.
     *
     * @return array
     */
    public static function get_other_mapping() {
        $othermapped = ['confsubmissionsid' => ['db' => 'confsubmissions', 'restore' => 'confsubmissions']];
        if (static::GROUP) {
            $othermapped['groupid'] = ['db' => 'groups', 'restore' => 'group'];
        }
        return $othermapped;
    }
}
