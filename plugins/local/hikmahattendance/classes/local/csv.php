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

namespace local_hikmahattendance\local;

/**
 * Makes values safe to put in a CSV file that people open in a spreadsheet.
 *
 * @package    local_hikmahattendance
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csv {
    /**
     * A text value that starts with = + - @, a tab or a carriage return is read by Excel, LibreOffice and Google
     * Sheets as a formula (CSV injection), so a learner named "=HYPERLINK(...)" could run one on the exporting
     * computer. Such values get a leading apostrophe, which the spreadsheet shows as plain text. Numbers are
     * left alone.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function cell($value) {
        if (is_string($value) && $value !== '' && strpos("=+-@\t\r", $value[0]) !== false) {
            return "'" . $value;
        }
        return $value;
    }

    /**
     * Applies {@see self::cell()} to every value of a row.
     *
     * @param array $row
     * @return array
     */
    public static function row(array $row): array {
        return array_map([self::class, 'cell'], $row);
    }
}
