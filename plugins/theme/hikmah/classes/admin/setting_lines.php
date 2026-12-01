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

namespace theme_hikmah\admin;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * A textarea setting of one entry per line, checked on save by a parser that reports bad line numbers
 * (featured::parse_zones(), footer::parse_links()).
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_lines extends \admin_setting_configtextarea {
    /** @var callable parser: string => ['errors' => int[], ...] */
    private $parser;

    /** @var string theme_hikmah string shown for bad lines ({$a} = line numbers) */
    private string $errorstring;

    /**
     * Constructor.
     *
     * @param string $name
     * @param string $visiblename
     * @param string $description
     * @param string $defaultsetting
     * @param callable $parser
     * @param string $errorstring
     */
    public function __construct($name, $visiblename, $description, $defaultsetting, callable $parser, string $errorstring) {
        $this->parser = $parser;
        $this->errorstring = $errorstring;
        parent::__construct($name, $visiblename, $description, $defaultsetting, PARAM_RAW, 60, 8);
    }

    /**
     * Reject the text when any line does not parse.
     *
     * @param string $data
     * @return bool|string true, or the error to show
     */
    public function validate($data) {
        $valid = parent::validate($data);
        if ($valid !== true) {
            return $valid;
        }
        $errors = ($this->parser)((string) $data)['errors'];
        return $errors ? get_string($this->errorstring, 'theme_hikmah', implode(', ', $errors)) : true;
    }
}
