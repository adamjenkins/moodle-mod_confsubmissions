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
 * The submission counts at the top of the organiser's "All submissions" list: the
 * total, then by track and by presentation type, each split by status.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overview {
    /** @var string[] The statuses, in the order the columns show them. */
    const STATUSES = ['submitted', 'accepted', 'rejected', 'withdrawn'];

    /**
     * Counts an instance's submissions by one grouping field and status.
     *
     * @param int $instanceid The confsubmissions instance id
     * @param string $field 'trackid' or 'submissiontypeid'
     * @return array<int, array<string, int>> group id (0 = none) => status => count
     */
    public static function counts(int $instanceid, string $field): array {
        global $DB;

        if (!in_array($field, ['trackid', 'submissiontypeid'], true)) {
            throw new \coding_exception('Unknown grouping field: ' . $field);
        }
        $sql = "SELECT COALESCE($field, 0) AS groupid, status, COUNT(1) AS n
                  FROM {confsubmissions_submission}
                 WHERE confsubmissions = :instanceid
              GROUP BY COALESCE($field, 0), status";
        $counts = [];
        $rs = $DB->get_recordset_sql($sql, ['instanceid' => $instanceid]);
        foreach ($rs as $row) {
            $counts[(int) $row->groupid][$row->status] = (int) $row->n;
        }
        $rs->close();
        return $counts;
    }

    /**
     * Builds one count table: a row per group (every configured one, even at zero),
     * a row for submissions with none (or with a since-deleted group) when there are
     * any, and a total row.
     *
     * @param array<int, array<string, int>> $counts From counts()
     * @param array<int, string> $names Group id => display name (already formatted), in display order
     * @param string $grouplabel The first column's heading
     * @param string $nonelabel The label for submissions with no group
     * @param string $caption The table caption
     * @return \html_table
     */
    public static function table(array $counts, array $names, string $grouplabel, string $nonelabel, string $caption): \html_table {
        $none = [];
        foreach ($counts as $groupid => $bystatus) {
            if (!isset($names[$groupid])) {
                foreach ($bystatus as $status => $n) {
                    $none[$status] = ($none[$status] ?? 0) + $n;
                }
            }
        }
        $rows = [];
        foreach ($names as $groupid => $name) {
            $rows[] = [$name, $counts[$groupid] ?? []];
        }
        if ($none) {
            $rows[] = [$nonelabel, $none];
        }

        $table = new \html_table();
        $table->caption = $caption;
        $table->attributes['class'] = 'generaltable table-sm w-auto mod_confsubmissions-overview';
        $table->head = [$grouplabel];
        foreach (self::STATUSES as $status) {
            $table->head[] = get_string('status_' . $status, 'mod_confsubmissions');
        }
        $table->head[] = get_string('total');
        $table->align = array_merge(['left'], array_fill(0, count(self::STATUSES) + 1, 'right'));

        $totals = array_fill_keys(self::STATUSES, 0);
        foreach ($rows as [$name, $bystatus]) {
            $cells = [$name];
            foreach (self::STATUSES as $status) {
                $n = $bystatus[$status] ?? 0;
                $totals[$status] += $n;
                $cells[] = $n;
            }
            $cells[] = array_sum($bystatus);
            $table->data[] = $cells;
        }
        $totalrow = new \html_table_row(array_merge([get_string('total')], array_values($totals), [array_sum($totals)]));
        $totalrow->attributes['class'] = 'fw-bold';
        $table->data[] = $totalrow;
        return $table;
    }
}
