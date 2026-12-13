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

namespace mod_confsubmissions;

use mod_confsubmissions\local\overrides;

/**
 * Removes date overrides whose group or user is gone, as mod_quiz's group_observers.
 *
 * @package    mod_confsubmissions
 * @copyright  2013 Frédéric Massart
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A group was deleted: its overrides go.
     *
     * @param \core\event\group_deleted $event
     */
    public static function group_deleted(\core\event\group_deleted $event): void {
        overrides::delete_where('groupid = :groupid', ['groupid' => $event->objectid]);
    }

    /**
     * A user was deleted: their overrides go, everywhere.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        overrides::delete_for_user((int) $event->objectid);
    }

    /**
     * A user lost an enrolment: when it was their last in the course, their overrides there go.
     *
     * @param \core\event\user_enrolment_deleted $event
     */
    public static function user_enrolment_deleted(\core\event\user_enrolment_deleted $event): void {
        if (!empty($event->other['userenrolment']['lastenrol'])) {
            overrides::delete_for_user((int) $event->relateduserid, (int) $event->courseid);
        }
    }
}
