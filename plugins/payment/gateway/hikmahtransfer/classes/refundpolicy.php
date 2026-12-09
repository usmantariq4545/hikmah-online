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

namespace paygw_hikmahtransfer;

/**
 * The Refund Policy applies to paid courses only (owner's decision, 2026-12-09): it is not asked at sign-up. A
 * learner who pays by transfer ticks "I agree to the Refund Policy" on the payment form, and the agreement is stored
 * as an acceptance of the current version in the policy tool (stored, exported and logged; the policy is published
 * for the "guests" audience so it stays off the consent page, see config/settings/130-privacy.php).
 *
 * @package    paygw_hikmahtransfer
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refundpolicy {
    /** @var string Name of the policy, as published by config/settings/130-privacy.php. */
    const NAME = 'Refund Policy';

    /**
     * The current version of the Refund Policy, or null when the policy tool is not in use or has none.
     *
     * @return \stdClass|null
     */
    public static function current_version(): ?\stdClass {
        global $CFG;
        if (($CFG->sitepolicyhandler ?? '') !== 'tool_policy' || !class_exists('\tool_policy\api')) {
            return null;
        }
        foreach (\tool_policy\api::list_current_versions() as $version) {
            if ($version->name === self::NAME) {
                return $version;
            }
        }
        return null;
    }

    /**
     * Whether the learner still has to agree: the policy exists and its current version is not accepted yet.
     *
     * @param int $userid
     * @return bool
     */
    public static function needs_agreement(int $userid): bool {
        $version = self::current_version();
        return $version !== null && !\tool_policy\api::is_user_version_accepted($userid, $version->id);
    }

    /**
     * Records the learner's agreement to the current version (does nothing when it is already accepted).
     *
     * @param int $userid
     * @param string $note kept with the acceptance
     */
    public static function accept(int $userid, string $note = 'Agreed when paying by transfer'): void {
        $version = self::current_version();
        if ($version !== null) {
            \tool_policy\api::accept_policies([$version->id], $userid, $note);
        }
    }

    /**
     * The address of the public Refund Policy page.
     *
     * @return \moodle_url
     */
    public static function url(): \moodle_url {
        if (class_exists('\theme_hikmah\local\policypage')) {
            return \theme_hikmah\local\policypage::url('refund');
        }
        return new \moodle_url('/theme/hikmah/refund.php');
    }
}
