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

namespace local_hikmahattendance;

use local_hikmahattendance\local\csv;

/**
 * Tests for the CSV formula guard.
 *
 * @package    local_hikmahattendance
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_hikmahattendance\local\csv
 */
final class csv_test extends \basic_testcase {
    /**
     * Values a spreadsheet would run as a formula get an apostrophe; everything else is unchanged.
     */
    public function test_cell(): void {
        $this->assertSame("'=HYPERLINK(\"http://x\")", csv::cell('=HYPERLINK("http://x")'));
        $this->assertSame("'+1+1", csv::cell('+1+1'));
        $this->assertSame("'-2+3", csv::cell('-2+3'));
        $this->assertSame("'@SUM(A1)", csv::cell('@SUM(A1)'));
        $this->assertSame("'\t=1", csv::cell("\t=1"));
        $this->assertSame("'\r=1", csv::cell("\r=1"));
        $this->assertSame('Aisha = Khan', csv::cell('Aisha = Khan'));
        $this->assertSame('عائشہ', csv::cell('عائشہ'));
        $this->assertSame('', csv::cell(''));
        $this->assertSame(-5, csv::cell(-5));
        $this->assertSame(12.5, csv::cell(12.5));
        $this->assertNull(csv::cell(null));
    }

    /**
     * A whole row keeps its keys.
     */
    public function test_row(): void {
        $this->assertSame(['a' => "'=1", 'b' => 'ok', 'c' => 3], csv::row(['a' => '=1', 'b' => 'ok', 'c' => 3]));
    }
}
