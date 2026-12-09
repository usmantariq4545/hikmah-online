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
 * Tests for the Refund Policy agreement asked when paying by transfer (owner's decision, 2026-12-09).
 *
 * @package    paygw_hikmahtransfer
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_hikmahtransfer\refundpolicy
 */
final class refundpolicy_test extends \advanced_testcase {
    /**
     * Publishes a policy as the current version.
     *
     * @param string $name
     * @param int $type policy_version::TYPE_*
     * @param int $audience policy_version::AUDIENCE_*
     * @return int version id
     */
    private function publish(string $name, int $type, int $audience): int {
        $version = \tool_policy\api::form_policydoc_add((object) [
            'name' => $name, 'type' => $type, 'audience' => $audience, 'archived' => 0, 'revision' => '1',
            'summary_editor' => ['text' => 's', 'format' => FORMAT_HTML],
            'content_editor' => ['text' => 'c', 'format' => FORMAT_HTML],
            'agreementstyle' => \tool_policy\policy_version::AGREEMENTSTYLE_CONSENTPAGE,
            'optional' => \tool_policy\policy_version::AGREEMENT_COMPULSORY,
        ]);
        \tool_policy\api::make_current($version->get('id'));
        return (int) $version->get('id');
    }

    public function test_agreement_at_checkout(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->sitepolicyhandler = 'tool_policy';
        $this->publish('Terms of Use', \tool_policy\policy_version::TYPE_SITE, \tool_policy\policy_version::AUDIENCE_ALL);
        $refundid = $this->publish(
            'Refund Policy',
            \tool_policy\policy_version::TYPE_OTHER,
            \tool_policy\policy_version::AUDIENCE_GUESTS
        );

        $learner = $this->getDataGenerator()->create_user();
        $this->setUser($learner);
        $this->assertTrue(refundpolicy::needs_agreement((int) $learner->id));

        // The Refund Policy is not on the consent page: only the Terms of Use are.
        $this->assertNotContains($refundid, array_values(\tool_policy\api::get_current_versions_ids(
            \tool_policy\policy_version::AUDIENCE_LOGGEDIN
        )));

        refundpolicy::accept((int) $learner->id);
        $this->assertFalse(refundpolicy::needs_agreement((int) $learner->id));
        $this->assertSame(
            1,
            $DB->count_records('tool_policy_acceptances', ['userid' => $learner->id, 'policyversionid' => $refundid, 'status' => 1])
        );

        // Agreeing again (a second paid course) adds nothing.
        refundpolicy::accept((int) $learner->id);
        $this->assertSame(1, $DB->count_records('tool_policy_acceptances', ['userid' => $learner->id,
            'policyversionid' => $refundid]));
    }

    public function test_no_policy_no_question(): void {
        global $CFG;
        $this->resetAfterTest();
        $learner = $this->getDataGenerator()->create_user();
        $this->setUser($learner);
        $CFG->sitepolicyhandler = '';
        $this->assertFalse(refundpolicy::needs_agreement((int) $learner->id));
        $CFG->sitepolicyhandler = 'tool_policy';
        $this->assertFalse(refundpolicy::needs_agreement((int) $learner->id), 'no Refund Policy published');
    }
}
