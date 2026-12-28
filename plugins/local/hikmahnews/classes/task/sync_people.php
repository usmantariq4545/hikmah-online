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

namespace local_hikmahnews\task;

use local_hikmahnews\client;
use local_hikmahnews\sync;

/**
 * Copies people to the email tool and brings unsubscribes back.
 *
 * @package    local_hikmahnews
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_people extends \core\task\scheduled_task {
    /**
     * Name shown in the task list.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_sync', 'local_hikmahnews');
    }

    /**
     * Runs the copy. An error is left to the task API, which logs it, tries again and alerts the administrators.
     */
    public function execute(): void {
        if (!client::enabled()) {
            return;
        }
        $counts = (new sync())->run();
        mtrace($counts === null ? 'Another run is busy.' : 'Email tool: ' . json_encode($counts));
    }
}
