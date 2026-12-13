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
 * Activity dates (submissions open/close) for mod_confsubmissions.
 *
 * Modelled on mod_quiz's \mod_quiz\dates.
 *
 * @package    mod_confsubmissions
 * @copyright  2021 Shamim Rezaie <shamim@moodle.com>
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_confsubmissions;

use core\activity_dates;
use mod_confsubmissions\local\overrides;

/**
 * Supplies the submissions open/close dates shown on the course page and in
 * the activity header: the cm customdata that confsubmissions_get_coursemodule_info()
 * caches, with the user's own override applied.
 *
 * @package    mod_confsubmissions
 * @copyright  2021 Shamim Rezaie <shamim@moodle.com>
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dates extends activity_dates {
    /**
     * Returns the open and close dates of the call for submissions, if set.
     *
     * @return array
     */
    protected function get_dates(): array {
        // The cached customdata holds the activity's own dates (shared by every user); a user
        // or group override replaces them for this user, as mod_quiz's dates class does.
        $effective = overrides::effective_dates((object) [
            'id' => (int) $this->cm->instance,
            'course' => (int) $this->cm->course,
            'timeopen' => (int) ($this->cm->customdata['timeopen'] ?? 0),
            'timeclose' => (int) ($this->cm->customdata['timeclose'] ?? 0),
        ], (int) $this->userid);
        $timeopen = $effective['timeopen'];
        $timeclose = $effective['timeclose'];
        $now = time();
        $dates = [];

        if ($timeopen) {
            $dates[] = [
                'dataid' => 'timeopen',
                'label' => get_string($timeopen > $now ? 'activitydate:opens' : 'activitydate:opened', 'core_course'),
                'timestamp' => $timeopen,
            ];
        }
        if ($timeclose) {
            $dates[] = [
                'dataid' => 'timeclose',
                'label' => get_string($timeclose > $now ? 'activitydate:closes' : 'activitydate:closed', 'core_course'),
                'timestamp' => $timeclose,
            ];
        }

        return $dates;
    }
}
