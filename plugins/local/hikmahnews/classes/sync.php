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

/**
 * Keeps listmonk in step with Moodle. Order matters: first the people who said no (in either place), then the rest.
 * An error stops everything, so nobody is added while the "no" answers could not be read.
 *
 * @package    local_hikmahnews
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync {
    /** @var string Permission record: where and when each person said yes. */
    public const CONSENT = 'local_hikmahnews_consent';

    /** @var string "Do not email" list, addresses as hashes. */
    public const SUPPRESS = 'local_hikmahnews_suppress';

    /** @var string Record of sent campaigns. */
    public const CAMPAIGN = 'local_hikmahnews_campaign';

    /** @var string Tag of the list of staff who receive test emails: not people from Moodle, never touched here. */
    public const TESTTAG = 'hk-staff-test';

    /** @var client */
    private client $client;

    /** @var array Numbers for the log and the admin page. */
    private array $counts = [
        'people' => 0, 'added' => 0, 'updated' => 0, 'removed' => 0, 'withdrawn' => 0, 'blocked' => 0,
    ];

    /**
     * Constructor.
     *
     * @param client|null $client
     */
    public function __construct(?client $client = null) {
        $this->client = $client ?? new client();
    }

    /**
     * The hash an address is kept under on the "do not email" list.
     *
     * @param string $email
     * @return string
     */
    public static function hash(string $email): string {
        return hash_hmac('sha256', \core_text::strtolower(trim($email)), get_site_identifier());
    }

    /**
     * Runs once, never twice at the same time.
     *
     * @return array|null the numbers, or null when another run is busy
     */
    public function run(): ?array {
        $lock = \core\lock\lock_config::get_lock_factory('local_hikmahnews')->get_lock('sync', 0, 30 * MINSECS);
        if (!$lock) {
            return null;
        }
        try {
            $this->sync();
        } finally {
            $lock->release();
        }
        set_config('lastsync', time(), 'local_hikmahnews');
        set_config('lastcounts', json_encode($this->counts), 'local_hikmahnews');
        return $this->counts;
    }

    /**
     * The work itself.
     */
    private function sync(): void {
        global $DB;
        $lists = $this->client->lists();
        $managed = $testlists = [];
        foreach ($lists as $list) {
            foreach ($list['tags'] ?? [] as $tag) {
                if ($tag === self::TESTTAG) {
                    $testlists[$list['id']] = true;
                } else if (str_starts_with($tag, 'hk-')) {
                    $managed[$tag] = $list;
                }
            }
        }
        $remote = $this->client->subscribers();

        // 1. Who said no in the email tool, or whose address failed or complained.
        foreach ($remote as $email => $person) {
            $email = (string) $email;
            if ($person['status'] === 'blocklisted') {
                // Stays in listmonk, blocked; also remembered here, so no later import can bring it back.
                if (!$DB->record_exists(self::SUPPRESS, ['emailhash' => self::hash($email), 'reason' => 'blocked'])) {
                    $this->suppress($email, 'blocked');
                    $this->counts['blocked']++;
                }
                continue;
            }
            foreach ($person['lists'] ?? [] as $list) {
                if ($list['subscription_status'] === 'unsubscribed' && !isset($testlists[$list['id']])) {
                    $this->suppress($email, 'unsubscribed');
                    $this->client->delete_subscriber($person['id']);
                    unset($remote[$email]);
                    $this->counts['withdrawn']++;
                    break;
                }
            }
        }

        // 2. Who may be emailed now, according to Moodle. A blocked address never comes back by itself; someone who
        // left and later said yes again does (leaving cleared their earlier yes, so this one is new).
        $consents = audience::consents();
        $people = audience::people($consents);
        $suppressed = $DB->get_records_menu(self::SUPPRESS, null, '', 'emailhash, reason');
        foreach ($people as $email => $person) {
            $reason = $suppressed[self::hash($email)] ?? '';
            if ($reason === 'blocked') {
                unset($people[$email]);
            } else if ($reason !== '') {
                $DB->delete_records(self::SUPPRESS, ['emailhash' => self::hash($email)]);
            }
        }
        $people = $this->record_consent($people);
        $this->counts['people'] = count($people);

        // 3. Take out the ones who no longer belong.
        foreach ($remote as $email => $person) {
            $email = (string) $email;
            if ($person['status'] === 'blocklisted' || isset($people[$email]) || empty($person['attribs']['hikmah'])) {
                continue;
            }
            if (!isset($consents[$email])) {
                $this->suppress($email, 'withdrawn');
            }
            $keep = $this->other_lists($person, $managed);
            if ($keep) {
                $this->client->update_subscriber($person['id'], ['email' => $email, 'name' => $person['name'],
                    'attribs' => ['staff' => true], 'lists' => $keep]);
            } else {
                $this->client->delete_subscriber($person['id']);
            }
            $this->counts['removed']++;
        }

        // 4. Lists, then people.
        $ids = $this->ensure_lists($people, $managed);
        foreach ($people as $email => $person) {
            $email = (string) $email;
            $wanted = [
                'email' => $email,
                'name' => $person['name'] !== '' ? $person['name'] : 'Newsletter reader',
                'attribs' => ['hikmah' => true, 'firstname' => $person['firstname'], 'country' => $person['country'],
                    'permission' => $person['source'], 'permission_date' => gmdate('Y-m-d', $person['time'])],
                'lists' => array_values(array_intersect_key($ids, $person['groups'])),
            ];
            $current = $remote[$email] ?? null;
            if (!$current) {
                $this->client->create_subscriber($wanted);
                $this->counts['added']++;
                continue;
            }
            $wanted['lists'] = array_merge($wanted['lists'], $this->other_lists($current, $managed));
            if ($this->differs($current, $wanted)) {
                $this->client->update_subscriber($current['id'], $wanted);
                $this->counts['updated']++;
            }
        }

        $this->record_campaigns();
    }

    /**
     * Remembers a "no" and clears the permission in Moodle.
     *
     * @param string $email
     * @param string $reason unsubscribed, withdrawn or blocked
     */
    private function suppress(string $email, string $reason): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        \local_hikmahaccess\news::withdraw($email);
        $DB->delete_records(self::CONSENT, ['email' => $email]);
        $DB->delete_records(self::SUPPRESS, ['emailhash' => self::hash($email)]);
        $DB->insert_record(self::SUPPRESS, (object) ['emailhash' => self::hash($email), 'reason' => $reason,
            'timecreated' => time()]);
        $transaction->allow_commit();
    }

    /**
     * Keeps the permission record. The footer form knows the moment of the yes; for the account box it is the first
     * time this task saw it ticked, at most a few minutes later (for boxes ticked before this plugin existed, the
     * plugin's first run).
     *
     * @param array $people
     * @return array the same people with "time" filled in
     */
    private function record_consent(array $people): array {
        global $DB;
        $known = $DB->get_records(self::CONSENT, null, '', 'email, id, userid, source, timeconsent');
        foreach ($people as $email => $person) {
            $row = $known[$email] ?? null;
            unset($known[$email]);
            if ($row && $row->source === $person['source']) {
                $people[$email]['time'] = (int) $row->timeconsent;
                if ((int) $row->userid !== $person['userid']) {
                    $DB->set_field(self::CONSENT, 'userid', $person['userid'], ['id' => $row->id]);
                }
                continue;
            }
            if ($row) {
                $DB->delete_records(self::CONSENT, ['id' => $row->id]);
            }
            $people[$email]['time'] = $person['time'] ?: time();
            $DB->insert_record(self::CONSENT, (object) ['email' => $email, 'userid' => $person['userid'],
                'source' => $person['source'], 'timeconsent' => $people[$email]['time']]);
        }
        foreach ($known as $row) {
            $DB->delete_records(self::CONSENT, ['id' => $row->id]);
        }
        return $people;
    }

    /**
     * Lists of a person that this plugin does not manage (staff test list, lists made by hand).
     *
     * @param array $person
     * @param array $managed tag => list
     * @return int[]
     */
    private function other_lists(array $person, array $managed): array {
        return array_values(array_diff(array_column($person['lists'] ?? [], 'id'), array_column($managed, 'id')));
    }

    /**
     * Makes the lists the people need and follows course renames.
     *
     * @param array $people
     * @param array $managed tag => list
     * @return int[] tag => list id
     */
    private function ensure_lists(array $people, array $managed): array {
        $wanted = [];
        foreach ($people as $person) {
            $wanted += $person['groups'];
        }
        $ids = [];
        foreach ($wanted as $tag => $name) {
            $name = \core_text::substr($name, 0, 190);
            if (!isset($managed[$tag])) {
                $ids[$tag] = $this->client->create_list($name, [$tag], 'Filled from Hikmah Online every 5 minutes. Do not edit.');
                continue;
            }
            $ids[$tag] = (int) $managed[$tag]['id'];
            if ($managed[$tag]['name'] !== $name) {
                $this->client->rename_list($managed[$tag], $name);
            }
        }
        return $ids;
    }

    /**
     * Whether listmonk's copy is out of date.
     *
     * @param array $current
     * @param array $wanted
     * @return bool
     */
    private function differs(array $current, array $wanted): bool {
        $have = array_map('intval', array_column($current['lists'] ?? [], 'id'));
        $want = array_map('intval', $wanted['lists']);
        sort($have);
        sort($want);
        $attribs = $current['attribs'] ?? [];
        ksort($attribs);
        ksort($wanted['attribs']);
        return $have !== $want || $current['name'] !== $wanted['name'] || $attribs !== $wanted['attribs'];
    }

    /**
     * Keeps a lasting record in Moodle of every campaign that was sent.
     */
    private function record_campaigns(): void {
        global $DB;
        foreach ($this->client->campaigns() as $campaign) {
            if (
                !in_array($campaign['status'], ['finished', 'cancelled'])
                    || $DB->record_exists(self::CAMPAIGN, ['uuid' => $campaign['uuid']])
            ) {
                continue;
            }
            $row = (object) [
                'uuid' => $campaign['uuid'],
                'subject' => \core_text::substr($campaign['subject'], 0, 255),
                'audience' => implode(', ', array_column($campaign['lists'] ?? [], 'name')),
                'status' => $campaign['status'],
                'sent' => (int) $campaign['sent'],
                'timestarted' => (int) strtotime($campaign['started_at'] ?? ''),
                'timecreated' => time(),
            ];
            $row->id = $DB->insert_record(self::CAMPAIGN, $row);
            event\campaign_sent::create([
                'objectid' => $row->id,
                'context' => \context_system::instance(),
                'other' => ['subject' => $row->subject, 'sent' => $row->sent, 'status' => $row->status],
            ])->trigger();
        }
    }
}
