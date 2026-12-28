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

namespace local_hikmahnews;

use local_hikmahaccess\news;

/**
 * Tests for who is copied to the email tool, and for unsubscribes in both directions.
 *
 * @package    local_hikmahnews
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_hikmahnews\sync
 * @covers     \local_hikmahnews\audience
 * @covers     \local_hikmahnews\privacy\provider
 */
final class sync_test extends \advanced_testcase {
    /** @var fake_client */
    private fake_client $client;

    #[\Override]
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/fixtures/fake_client.php');
        parent::setUpBeforeClass();
    }

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->client = new fake_client();
        $generator = $this->getDataGenerator();
        $generator->create_custom_profile_field(['shortname' => 'hkconsentcomms', 'name' => 'News', 'datatype' => 'checkbox']);
        $generator->create_custom_profile_field(['shortname' => 'hkdob', 'name' => 'Date of birth', 'datatype' => 'datetime',
            'param1' => 1930, 'param2' => 2030]);
    }

    /**
     * An account, by default one that asked for news.
     *
     * @param string $name
     * @param array $fields
     * @return \stdClass
     */
    private function user(string $name, array $fields = []): \stdClass {
        return $this->getDataGenerator()->create_user($fields + ['username' => $name, 'firstname' => ucfirst($name),
            'lastname' => 'Test', 'email' => $name . '@example.com', 'country' => 'PK', 'profile_field_hkconsentcomms' => 1]);
    }

    /**
     * Someone who signed up in the footer and confirmed.
     *
     * @param string $email
     */
    private function footer(string $email): void {
        global $DB;
        $sink = $this->redirectEmails();
        news::subscribe($email);
        news::confirm($DB->get_field(news::TABLE, 'token', ['email' => $email]));
        $sink->close();
    }

    /**
     * Runs the sync.
     *
     * @return array counts
     */
    private function sync(): array {
        return (new sync($this->client))->run();
    }

    /**
     * Addresses in the email tool, sorted.
     *
     * @return string[]
     */
    private function emails(): array {
        $emails = array_column($this->client->people, 'email');
        sort($emails);
        return $emails;
    }

    public function test_only_people_who_asked(): void {
        $this->user('yes');
        $this->user('no', ['profile_field_hkconsentcomms' => 0]);
        $this->user('demo.sana');
        $this->user('suspended', ['suspended' => 1]);
        $this->user('unconfirmed', ['confirmed' => 0]);
        $this->user('stopped', ['emailstop' => 1]);
        $this->user('child', ['profile_field_hkdob' => strtotime('-17 years')]);
        $this->user('adult', ['profile_field_hkdob' => strtotime('-19 years')]);
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->user('teacher')->id, $course->id, 'editingteacher');
        $this->getDataGenerator()->role_assign('manager', $this->user('manager')->id);
        $finance = $this->getDataGenerator()->create_role(['shortname' => 'financereviewer']);
        $this->getDataGenerator()->role_assign($finance, $this->user('finance')->id);
        $this->footer('visitor@example.com');
        // The footer is no way in for an account that may not be emailed.
        $this->footer('child@example.com');

        $counts = $this->sync();
        $this->assertSame(['adult@example.com', 'visitor@example.com', 'yes@example.com'], $this->emails());
        $this->assertSame(3, $counts['added']);

        // Nothing changed: nothing is written.
        $this->client->writes = 0;
        $this->sync();
        $this->assertSame(0, $this->client->writes);
    }

    public function test_groups_and_data(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Family & Community']);
        $paid = $this->user('paid', ['country' => 'AU']);
        $this->getDataGenerator()->enrol_user($paid->id, $course->id, 'student');
        $DB->insert_record('payments', (object) ['component' => 'enrol_fee', 'paymentarea' => 'fee', 'itemid' => 1,
            'userid' => $paid->id, 'amount' => 500, 'currency' => 'PKR', 'accountid' => 1, 'gateway' => 'hikmahtransfer',
            'timecreated' => time(), 'timemodified' => time()]);
        $this->getDataGenerator()->enrol_user($this->user('free')->id, $course->id, 'student');
        $this->user('new');
        $this->footer('visitor@example.com');
        $this->sync();

        $all = 'Everyone who asked for news';
        $this->assertSame(
            ['Country: Australia', 'Course: Family & Community', $all, 'Learners: all', 'Learners: paid for a course'],
            $this->client->lists_of('paid@example.com')
        );
        $this->assertContains('Learners: free courses only', $this->client->lists_of('free@example.com'));
        $this->assertContains('Learners: no course yet', $this->client->lists_of('new@example.com'));
        $this->assertSame([$all, 'Newsletter only (no account)'], $this->client->lists_of('visitor@example.com'));

        // Only these details leave Moodle.
        $person = $this->client->subscribers()['paid@example.com'];
        $this->assertSame('Paid Test', $person['name']);
        $this->assertSame(['hikmah', 'firstname', 'country', 'permission', 'permission_date'], array_keys($person['attribs']));

        // A renamed course renames its list instead of making another.
        $lists = count($this->client->alllists);
        $DB->set_field('course', 'fullname', 'The Sacred Bond', ['id' => $course->id]);
        $this->sync();
        $this->assertContains('Course: The Sacred Bond', $this->client->lists_of('paid@example.com'));
        $this->assertCount($lists, $this->client->alllists);
    }

    public function test_unsubscribe_in_email_reaches_moodle(): void {
        global $DB;
        $user = $this->user('sana');
        $this->footer('sana@example.com');
        $this->user('omar');
        $this->sync();

        $this->client->unsubscribe('sana@example.com');
        $this->assertSame(1, $this->sync()['withdrawn']);
        $this->assertSame(['omar@example.com'], $this->emails());
        $this->assertEmpty(profile_user_record($user->id)->hkconsentcomms);
        $this->assertFalse($DB->record_exists(news::TABLE, ['email' => 'sana@example.com']));
        // The address itself is not on the "do not email" list, only its hash.
        $row = $DB->get_record(sync::SUPPRESS, []);
        $this->assertSame('unsubscribed', $row->reason);
        $this->assertSame(64, strlen($row->emailhash));

        // Stays out.
        $this->sync();
        $this->assertSame(['omar@example.com'], $this->emails());

        // A new yes is a new permission.
        $this->footer('sana@example.com');
        $this->sync();
        $this->assertSame(['omar@example.com', 'sana@example.com'], $this->emails());
        $this->assertSame(0, $DB->count_records(sync::SUPPRESS));
    }

    public function test_unticking_in_moodle_reaches_email_tool(): void {
        global $DB;
        $user = $this->user('sana');
        $this->sync();
        $DB->set_field('user_info_data', 'data', '0', ['userid' => $user->id]);
        $this->assertSame(1, $this->sync()['removed']);
        $this->assertSame([], $this->emails());
        $this->assertSame(0, $DB->count_records(sync::CONSENT));
    }

    public function test_blocked_address_never_returns(): void {
        global $DB;
        $user = $this->user('bounced');
        $this->sync();
        $id = array_key_first($this->client->people);
        $this->client->people[$id]['status'] = 'blocklisted';
        $this->assertSame(1, $this->sync()['blocked']);
        $this->assertSame(0, $this->sync()['blocked']);

        // Even after ticking the box again, and even when someone deletes the person in the email tool.
        $DB->set_field('user_info_data', 'data', '1', ['userid' => $user->id]);
        $this->client->people = [];
        $this->sync();
        $this->assertSame([], $this->emails());
    }

    public function test_nothing_is_added_while_the_email_tool_is_down(): void {
        $this->user('sana');
        $this->client->down = true;
        try {
            $this->sync();
            $this->fail('An error was expected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_unreachable', $e->errorcode);
        }
        $this->assertSame([], $this->client->people);
        $this->assertFalse(get_config('local_hikmahnews', 'lastsync'));
        // The lock is free again.
        $this->client->down = false;
        $this->assertSame(1, $this->sync()['added']);
    }

    public function test_staff_test_list_is_left_alone(): void {
        $list = $this->client->create_list('Staff: test emails', [sync::TESTTAG]);
        $this->client->create_subscriber(['email' => 'staff@example.com', 'name' => 'Staff', 'attribs' => [], 'lists' => [$list]]);
        $user = $this->user('both');
        $this->client->create_subscriber(['email' => 'both@example.com', 'name' => 'Staff', 'attribs' => [], 'lists' => [$list]]);
        $this->client->unsubscribe('staff@example.com');
        $this->sync();
        $this->assertSame(['both@example.com', 'staff@example.com'], $this->emails());
        $this->assertContains('Staff: test emails', $this->client->lists_of('both@example.com'));

        news::withdraw($user->email);
        $this->sync();
        $this->assertSame(['Staff: test emails'], $this->client->lists_of('both@example.com'));
    }

    public function test_staging_only_copies_allowed_addresses(): void {
        global $CFG;
        $CFG->divertallemailsto = 'inbox@example.com';
        $CFG->divertallemailsexcept = 'sana@example.com';
        $this->user('sana');
        $this->user('omar');
        $this->sync();
        $this->assertSame(['sana@example.com'], $this->emails());
    }

    public function test_disabled_where_no_email_may_be_sent(): void {
        global $CFG;
        foreach (['enabled' => 1, 'apiurl' => 'http://listmonk:9000', 'apitoken' => 'x'] as $name => $value) {
            set_config($name, $value, 'local_hikmahnews');
        }
        $CFG->noemailever = false;
        $this->assertTrue(client::enabled());
        $CFG->noemailever = true;
        $this->assertFalse(client::enabled());
    }

    public function test_sent_campaigns_are_recorded_once(): void {
        global $DB;
        $campaign = ['uuid' => 'a1', 'subject' => 'A new course', 'status' => 'running', 'sent' => 1,
            'started_at' => '2027-01-01T04:00:00Z', 'lists' => [['id' => 1, 'name' => 'Learners: all']]];
        $this->client->sent = [$campaign];
        $this->sync();
        $this->assertSame(0, $DB->count_records(sync::CAMPAIGN));

        $this->client->sent = [['status' => 'finished', 'sent' => 26] + $campaign];
        $sink = $this->redirectEvents();
        $this->sync();
        $this->sync();
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\campaign_sent);
        $this->assertCount(1, $events);
        $this->assertStringContainsString('26', reset($events)->get_description());
        $row = $DB->get_record(sync::CAMPAIGN, []);
        $this->assertEquals(26, $row->sent);
        $this->assertSame('Learners: all', $row->audience);
    }

    public function test_privacy(): void {
        global $DB;
        $user = $this->user('sana');
        $other = $this->user('omar');
        $this->sync();
        $contexts = privacy\provider::get_contexts_for_userid($user->id);
        $this->assertSame([(string) SYSCONTEXTID], array_map('strval', $contexts->get_contextids()));

        $list = new \core_privacy\local\request\approved_contextlist($user, 'local_hikmahnews', [SYSCONTEXTID]);
        privacy\provider::export_user_data($list);
        $data = \core_privacy\local\request\writer::with_context(\context_system::instance())
            ->get_data([get_string('pluginname', 'local_hikmahnews')]);
        $this->assertSame('sana@example.com', $data->email);

        privacy\provider::delete_data_for_user($list);
        $this->assertSame([$other->email], $DB->get_fieldset_select(sync::CONSENT, 'email', ''));
        // The permission is gone too, so the next run takes the person out of the email tool.
        $this->sync();
        $this->assertSame(['omar@example.com'], $this->emails());
    }
}
