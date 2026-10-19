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

declare(strict_types=1);

namespace mod_confsubmissions;

use advanced_testcase;
use core\activity_dates;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the activity dates shown on the course page and activity header.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(dates::class)]
final class dates_test extends advanced_testcase {
    /**
     * Each set date is listed with the label matching whether it is past or future;
     * unset (0) dates are left out.
     */
    public function test_get_dates_for_module(): void {
        $this->resetAfterTest();

        $now = time();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $open = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id,
            'timeopen' => $now - DAYSECS,
            'timeclose' => $now + DAYSECS,
        ]);
        $closed = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id,
            'timeopen' => $now + DAYSECS,
            'timeclose' => $now - DAYSECS,
        ]);
        $nodates = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id,
            'timeopen' => 0,
            'timeclose' => 0,
        ]);

        $modinfo = get_fast_modinfo($course);

        $dates = activity_dates::get_dates_for_module($modinfo->get_cm($open->cmid), (int) $user->id);
        $this->assertSame([
            [
                'dataid' => 'timeopen',
                'label' => get_string('activitydate:opened', 'core_course'),
                'timestamp' => $now - DAYSECS,
            ],
            [
                'dataid' => 'timeclose',
                'label' => get_string('activitydate:closes', 'core_course'),
                'timestamp' => $now + DAYSECS,
            ],
        ], $dates);

        $dates = activity_dates::get_dates_for_module($modinfo->get_cm($closed->cmid), (int) $user->id);
        $this->assertSame(get_string('activitydate:opens', 'core_course'), $dates[0]['label']);
        $this->assertSame(get_string('activitydate:closed', 'core_course'), $dates[1]['label']);

        $this->assertSame([], activity_dates::get_dates_for_module($modinfo->get_cm($nodates->cmid), (int) $user->id));
    }

    /**
     * The course-page description still appears now that the module defines its
     * own get_coursemodule_info() (which turns off core's intro fallback).
     */
    public function test_course_page_description(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $mod = $this->getDataGenerator()->create_module('confsubmissions', [
            'course' => $course->id,
            'intro' => 'Call for papers description',
            'showdescription' => 1,
        ]);

        $cm = get_fast_modinfo($course)->get_cm($mod->cmid);
        $this->assertStringContainsString('Call for papers description', $cm->get_formatted_content());
    }
}
