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
 * Run by the container entrypoint before PHP-FPM or cron start: writes REDIS_PASSWORD into every Redis cache store
 * of moodledata/muc/config.php. Moodle reads that file before any setting script could fix it, so after the password
 * is set or changed (or a backup with the old file is restored) the caches would otherwise fail with NOAUTH.
 * Does not load Moodle; changes nothing when the password already matches or there is no file yet.
 *
 * @package    core
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState -- Runs before Moodle exists; defines the constant so the cache config file can be read.
define('MOODLE_INTERNAL', true);
$file = ($argv[1] ?? '/var/moodledata') . '/muc/config.php';
if (!is_file($file)) {
    exit(0);
}
$password = (string) getenv('REDIS_PASSWORD');
$configuration = null;
require($file);
if (!is_array($configuration)) {
    exit(0);
}
$changed = false;
foreach ($configuration['stores'] ?? [] as $name => $store) {
    if (($store['plugin'] ?? '') === 'redis' && (string) ($store['configuration']['password'] ?? '') !== $password) {
        $configuration['stores'][$name]['configuration']['password'] = $password;
        $changed = true;
    }
}
if (!$changed) {
    exit(0);
}
// Same layout as Moodle's own cache config writer; written next to it and renamed, so a reader never sees half a file.
$content = "<?php defined('MOODLE_INTERNAL') || die();\n \$configuration = " . var_export($configuration, true) . ";";
$tmp = $file . '.hikmah-tmp';
file_put_contents($tmp, $content, LOCK_EX);
chmod($tmp, fileperms($file) & 0777);
rename($tmp, $file);
echo "muc: Redis cache password updated\n";
