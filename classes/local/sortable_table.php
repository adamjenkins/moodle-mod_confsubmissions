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
 * A table whose data columns sort when their header is clicked (owner, 2026-12-05: "Sortable
 * columns, man. It's the way").
 *
 * Core's flexible_table draws the sort links and keeps the sort order in the user's
 * session, the core way; the rows come from api arrays rather than SQL, so they are sorted
 * here, in PHP, by a sort key each row carries per column (plain text, a number or a
 * timestamp), never by the cell's HTML. Rows marked as footers (a total) stay at the end.
 *
 * Every table on one page gets its own request parameters (tsort_<key>, tdir_<key>), so
 * sorting one table never sorts another table with a same-named column.
 *
 * @package    mod_confsubmissions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sortable_table extends \core_table\flexible_table {
    /** @var array[] Rows: ['cells' => [column => html], 'keys' => [column => sort key], 'class' => string]. */
    protected array $rows = [];

    /** @var array[] Rows kept after the sorted ones, in the order added (e.g. a total). */
    protected array $footers = [];

    /**
     * Sets the table up.
     *
     * @param string $key Short name, unique on the page; also names the table's request parameters
     * @param \moodle_url $baseurl The page URL, with any filter parameters the page needs kept
     * @param array $columns Column name => header HTML, in display order
     * @param string[] $nosort Columns that cannot be sorted (actions, checkboxes, swatches)
     * @param string $class CSS classes for the table element
     */
    public function __construct(
        string $key,
        \moodle_url $baseurl,
        array $columns,
        array $nosort = [],
        string $class = 'generaltable'
    ) {
        parent::__construct('mod_confsubmissions_' . $key);
        $this->define_columns(array_keys($columns));
        $this->define_headers(array_values($columns));
        $this->define_baseurl($baseurl);
        $this->set_control_variables([
            TABLE_VAR_SORT  => 'tsort_' . $key,
            TABLE_VAR_DIR   => 'tdir_' . $key,
            TABLE_VAR_RESET => 'treset_' . $key,
        ]);
        // Without a default column the rows keep the order they were added in (the
        // page's own order) until a header is clicked.
        $this->sortable(true);
        foreach ($nosort as $column) {
            $this->no_sorting($column);
        }
        $this->collapsible(false);
        $this->pageable(false);
        $this->initialbars(false);
        $this->set_attribute('class', $class);
        $this->set_attribute('id', 'mod_confsubmissions_' . $key);
    }

    /**
     * Adds one row.
     *
     * @param array $cells Column => cell HTML
     * @param array $keys Column => sort key (string or number); a missing key sorts by the cell's text
     * @param string $class CSS classes for the row
     * @param bool $footer Keep the row after the sorted rows (a total row)
     */
    public function add_row(array $cells, array $keys = [], string $class = '', bool $footer = false): void {
        $row = ['cells' => $cells, 'keys' => $keys, 'class' => $class];
        if ($footer) {
            $this->footers[] = $row;
        } else {
            $this->rows[] = $row;
        }
    }

    /**
     * Prints the table, its rows sorted by the user's chosen columns.
     */
    public function print(): void {
        foreach ($this->sorted_rows() as $row) {
            $data = [];
            foreach (array_keys($this->columns) as $column) {
                $data[] = $row['cells'][$column] ?? '';
            }
            $this->add_data($data, $row['class']);
        }
        $this->finish_output();
    }

    /**
     * The rows in display order: sorted by the user's chosen columns, then the footers.
     *
     * @return array[] Rows as add_row() stores them
     */
    public function sorted_rows(): array {
        if (!$this->setup) {
            $this->setup();
        }
        return array_merge(self::sort_rows($this->rows, $this->get_sort_columns()), $this->footers);
    }

    /**
     * Sorts rows by the given columns: the first column decides, later ones break ties,
     * and rows still equal keep the order they were added in.
     *
     * Numbers compare as numbers; anything else compares as text, case-insensitively and
     * in natural order ("Room 2" before "Room 10").
     *
     * @param array[] $rows Rows as add_row() stores them
     * @param array $sortcolumns Column => SORT_ASC or SORT_DESC, as get_sort_columns() returns
     * @return array[] The sorted rows
     */
    public static function sort_rows(array $rows, array $sortcolumns): array {
        if (!$sortcolumns) {
            return $rows;
        }
        $indexed = [];
        foreach (array_values($rows) as $position => $row) {
            $indexed[] = [$position, $row];
        }
        usort($indexed, static function (array $a, array $b) use ($sortcolumns): int {
            foreach ($sortcolumns as $column => $direction) {
                $result = self::compare(self::sort_key($a[1], $column), self::sort_key($b[1], $column));
                if ($result !== 0) {
                    return $direction == SORT_DESC ? -$result : $result;
                }
            }
            return $a[0] <=> $b[0];
        });
        return array_column($indexed, 1);
    }

    /**
     * The value a row sorts by in one column.
     *
     * @param array $row The row
     * @param string $column The column
     * @return string|int|float
     */
    protected static function sort_key(array $row, string $column) {
        if (array_key_exists($column, $row['keys'])) {
            return $row['keys'][$column] ?? '';
        }
        return trim(html_entity_decode(strip_tags((string) ($row['cells'][$column] ?? '')), ENT_QUOTES, 'UTF-8'));
    }

    /**
     * Compares two sort keys.
     *
     * @param string|int|float $a
     * @param string|int|float $b
     * @return int
     */
    protected static function compare($a, $b): int {
        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a <=> (float) $b;
        }
        return strnatcasecmp(\core_text::strtolower((string) $a), \core_text::strtolower((string) $b)) <=> 0;
    }
}
