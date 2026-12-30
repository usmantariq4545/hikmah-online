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

namespace local_hikmahaccess;

/**
 * Tests for the newsletter list (double opt-in, unsubscribe, audience).
 *
 * @package    local_hikmahaccess
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_hikmahaccess\news
 */
final class news_test extends \advanced_testcase {
    public function test_subscribe_confirm_unsubscribe(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();

        $this->assertFalse(news::subscribe('not an email'));
        $this->assertTrue(news::subscribe(' Sana@Example.com '));
        $this->assertSame(1, $sink->count());
        $row = $DB->get_record(news::TABLE, ['email' => 'sana@example.com']);
        $this->assertEquals(0, $row->confirmed);
        $this->assertSame([], news::audience());

        // A second request within a day sends nothing new.
        $this->assertTrue(news::subscribe('sana@example.com'));
        $this->assertSame(1, $sink->count());

        $this->assertFalse(news::confirm('wrong'));
        $this->assertTrue(news::confirm($row->token));
        $people = news::audience();
        $this->assertCount(1, $people);
        $this->assertSame('list', $people[0]->source);

        $this->assertTrue(news::unsubscribe($row->token));
        $this->assertFalse(news::unsubscribe($row->token));
        $this->assertSame([], news::audience());
    }

    /**
     * Every address gets the right label, and only "yes" is in the audience.
     */
    public function test_contacts_labels(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $gen->create_custom_profile_field(['shortname' => news::FIELD, 'name' => 'News', 'datatype' => 'checkbox']);
        $yes = $gen->create_user(['email' => 'yes@example.com']);
        $no = $gen->create_user(['email' => 'no@example.com']);
        $gen->create_user(['email' => 'open@example.com', 'firstname' => 'Sana']);
        $gen->create_user(['email' => 'demo@example.com', 'username' => 'demo.student']);
        $gen->create_user(['email' => 'gone@example.com', 'suspended' => 1]);
        news::set_choice((int) $yes->id, true);
        news::set_choice((int) $no->id, false);
        foreach (['no@example.com' => 1, 'visitor@example.com' => 1, 'bot@example.com' => 0] as $email => $confirmed) {
            $DB->insert_record(news::TABLE, (object) ['email' => $email, 'confirmed' => $confirmed, 'timeconfirmed' => 1,
                'token' => $email, 'timecreated' => time()]);
        }

        $labels = array_column(news::contacts(), 'label', 'email');
        unset($labels[\core_text::strtolower(get_admin()->email)]);
        ksort($labels);
        $this->assertSame([
            'no@example.com' => 'no',
            'open@example.com' => 'unanswered',
            'visitor@example.com' => 'yes',
            'yes@example.com' => 'yes',
        ], $labels);
        $audience = array_column(news::audience(), 'email');
        sort($audience);
        $this->assertSame(['visitor@example.com', 'yes@example.com'], $audience);

        // Unsubscribing by link also changes the account's answer.
        $DB->set_field(news::TABLE, 'email', 'yes@example.com', ['token' => 'visitor@example.com']);
        $this->assertTrue(news::unsubscribe('visitor@example.com'));
        $this->assertFalse(news::choice((int) $yes->id));
        $this->assertSame([], news::audience());
    }

    /**
     * The dashboard asks until there is an answer, and never asks guests or administrators.
     */
    public function test_should_ask(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $this->setUser($user);
        $this->assertFalse(news::should_ask(), 'No such profile field');
        $gen->create_custom_profile_field(['shortname' => news::FIELD, 'name' => 'News', 'datatype' => 'checkbox']);
        $this->assertTrue(news::should_ask());
        news::set_choice((int) $user->id, false);
        $this->assertFalse(news::should_ask());
        $this->setGuestUser();
        $this->assertFalse(news::should_ask());
        $this->setAdminUser();
        $this->assertFalse(news::should_ask());
    }

    /**
     * Once the site has sent HOURLY_LIMIT confirmation emails in an hour, further sign-ups look accepted but
     * store and send nothing.
     */
    public function test_hourly_limit(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();
        for ($i = 0; $i < news::HOURLY_LIMIT; $i++) {
            $DB->insert_record(news::TABLE, (object) [
                'email' => "bot{$i}@example.com", 'confirmed' => 0, 'timeconfirmed' => 0,
                'token' => random_string(32), 'timecreated' => $now,
            ]);
        }
        $this->assertTrue(news::hourly_limit_reached());
        $sink = $this->redirectEmails();
        $this->assertTrue(news::subscribe('late@example.com'));
        $this->assertSame(0, $sink->count());
        $this->assertFalse($DB->record_exists(news::TABLE, ['email' => 'late@example.com']));

        // An hour later the limit is free again.
        $DB->set_field(news::TABLE, 'timecreated', $now - HOURSECS - 1);
        $this->assertFalse(news::hourly_limit_reached());
        $this->assertTrue(news::subscribe('late@example.com'));
        $this->assertSame(1, $sink->count());
    }

    /**
     * The purge task deletes old unconfirmed sign-ups and keeps confirmed and recent ones.
     */
    public function test_purge_unconfirmed(): void {
        global $DB;
        $this->resetAfterTest();
        $old = time() - (news::UNCONFIRMED_DAYS + 1) * DAYSECS;
        $rows = ['old@example.com' => [0, $old], 'kept@example.com' => [1, $old], 'new@example.com' => [0, time()]];
        foreach ($rows as $email => [$confirmed, $created]) {
            $DB->insert_record(news::TABLE, (object) [
                'email' => $email, 'confirmed' => $confirmed, 'timeconfirmed' => $confirmed ? $created : 0,
                'token' => random_string(32), 'timecreated' => $created,
            ]);
        }
        $this->expectOutputRegex('/Deleted 1 unconfirmed/');
        (new task\purge_news())->execute();
        $this->assertFalse($DB->record_exists(news::TABLE, ['email' => 'old@example.com']));
        $this->assertTrue($DB->record_exists(news::TABLE, ['email' => 'kept@example.com']));
        $this->assertTrue($DB->record_exists(news::TABLE, ['email' => 'new@example.com']));
    }

    /**
     * Visitors must pass the "I'm not a robot" check; signed-in people and sites without keys need not.
     *
     * @covers \local_hikmahaccess\form\newssubscribe
     */
    public function test_robot_check(): void {
        global $CFG, $PAGE;
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest();
        $PAGE->set_url('/local/hikmahaccess/news_subscribe.php');
        $CFG->recaptchapublickey = $CFG->recaptchaprivatekey = '';
        $this->assertFalse(form\newssubscribe::needed());
        $CFG->recaptchapublickey = $CFG->recaptchaprivatekey = 'key';
        $this->assertTrue(form\newssubscribe::needed());

        // Sent without the box ticked: refused, so nothing is stored or emailed.
        $data = ['email' => 'sana@example.com', 'returnurl' => '/'];
        form\newssubscribe::mock_submit($data);
        $form = new form\newssubscribe(null, $data);
        $this->assertTrue($form->is_submitted());
        $this->assertNull($form->get_data());
        $this->assertSame(['recaptcha_element'], array_keys($form->validation($data, [])));

        // A made-up answer that Google refuses is refused here too; one that Google confirms is accepted.
        $answers = ['{"success":false,"error-codes":["invalid-input-response"]}' => false, '{"success":true}' => true];
        foreach ($answers as $json => $ok) {
            \curl::mock_response($json);
            form\newssubscribe::mock_submit($data + ['g-recaptcha-response' => 'answer']);
            $form = new form\newssubscribe(null, $data);
            $this->assertSame($ok, (bool) $form->get_data());
        }

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(form\newssubscribe::needed());
    }
}
