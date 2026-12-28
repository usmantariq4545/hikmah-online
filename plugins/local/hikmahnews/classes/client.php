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
 * Talks to listmonk's API. Its token can read campaigns and manage people, lists and templates, but not send.
 *
 * @package    local_hikmahnews
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** @var int People asked for per request. */
    protected const PAGE = 500;

    /**
     * Whether the email tool is set up here. Never on a site that must not send email (the upgrade rehearsal works on
     * a copy of the live database, connection included).
     *
     * @return bool
     */
    public static function enabled(): bool {
        global $CFG;
        return empty($CFG->noemailever) && get_config('local_hikmahnews', 'enabled')
            && get_config('local_hikmahnews', 'apiurl') && get_config('local_hikmahnews', 'apitoken');
    }

    /**
     * One API call.
     *
     * @param string $method GET, POST, PUT or DELETE
     * @param string $path below /api, with the query string
     * @param array|null $body sent as JSON
     * @return mixed the "data" part of the answer
     * @throws \moodle_exception when listmonk does not answer or refuses
     */
    protected function call(string $method, string $path, ?array $body = null) {
        $options = [
            'auth' => [get_config('local_hikmahnews', 'apiuser'), get_config('local_hikmahnews', 'apitoken')],
            'timeout' => 30,
            'connect_timeout' => 5,
            'http_errors' => false,
        ];
        if ($body !== null) {
            $options['json'] = $body;
        }
        try {
            // The address is a container on the private network, which Moodle's request filter would refuse.
            $http = new \core\http_client(['ignoresecurity' => true]);
            $response = $http->request($method, get_config('local_hikmahnews', 'apiurl') . '/api' . $path, $options);
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            throw new \moodle_exception('error_unreachable', 'local_hikmahnews', '', null, $e->getMessage());
        }
        $answer = json_decode((string) $response->getBody(), true);
        if ($response->getStatusCode() >= 300 || !is_array($answer)) {
            $message = is_array($answer) ? ($answer['message'] ?? '') : '';
            throw new \moodle_exception(
                'error_refused',
                'local_hikmahnews',
                '',
                null,
                "$method " . strtok($path, '?') . ': ' . $response->getStatusCode() . ' ' . $message
            );
        }
        return $answer['data'] ?? null;
    }

    /**
     * Everyone listmonk knows, with their lists.
     *
     * @return array[] email (lower case) => subscriber
     */
    public function subscribers(): array {
        $people = [];
        $page = 1;
        do {
            $data = $this->call('GET', '/subscribers?order_by=id&order=ASC&per_page=' . self::PAGE . '&page=' . $page);
            foreach ($data['results'] ?? [] as $row) {
                $people[\core_text::strtolower($row['email'])] = $row;
            }
            $page++;
        } while (($page - 1) * self::PAGE < ($data['total'] ?? 0));
        return $people;
    }

    /**
     * One person by address.
     *
     * @param string $email
     * @return array|null
     */
    public function subscriber(string $email): ?array {
        return $this->subscribers()[\core_text::strtolower($email)] ?? null;
    }

    /**
     * Adds a person. Their permission was already confirmed in Moodle, so no confirmation email is sent.
     *
     * @param array $person email, name, attribs, lists (ids)
     */
    public function create_subscriber(array $person): void {
        $this->call('POST', '/subscribers', $person + ['status' => 'enabled', 'preconfirm_subscriptions' => true]);
    }

    /**
     * Updates a person. listmonk keeps the "unsubscribed" mark of lists they left.
     *
     * @param int $id
     * @param array $person email, name, attribs, lists (ids)
     */
    public function update_subscriber(int $id, array $person): void {
        $this->call('PUT', '/subscribers/' . $id, $person + ['status' => 'enabled', 'preconfirm_subscriptions' => true]);
    }

    /**
     * Deletes a person.
     *
     * @param int $id
     */
    public function delete_subscriber(int $id): void {
        $this->call('DELETE', '/subscribers/' . $id);
    }

    /**
     * All lists.
     *
     * @return array[]
     */
    public function lists(): array {
        return $this->call('GET', '/lists?per_page=all')['results'] ?? [];
    }

    /**
     * Adds a private list.
     *
     * @param string $name
     * @param string[] $tags
     * @param string $description
     * @return int id
     */
    public function create_list(string $name, array $tags, string $description = ''): int {
        return (int) $this->call('POST', '/lists', ['name' => $name, 'type' => 'private', 'optin' => 'single',
            'status' => 'active', 'tags' => $tags, 'description' => $description])['id'];
    }

    /**
     * Renames a list.
     *
     * @param array $list as returned by lists()
     * @param string $name
     */
    public function rename_list(array $list, string $name): void {
        $this->call('PUT', '/lists/' . $list['id'], ['name' => $name, 'type' => $list['type'], 'optin' => $list['optin'],
            'status' => $list['status'], 'tags' => $list['tags'], 'description' => $list['description']]);
    }

    /**
     * Campaigns, newest first, without their text.
     *
     * @param int $limit
     * @return array[]
     */
    public function campaigns(int $limit = 50): array {
        return $this->call('GET', '/campaigns?no_body=true&order_by=created_at&order=DESC&per_page=' . $limit)['results'] ?? [];
    }

    /**
     * Adds a draft campaign.
     *
     * @param string $name shown to staff
     * @param string $subject
     * @param string $body HTML
     * @param int $template
     * @param int[] $lists
     */
    public function create_campaign(string $name, string $subject, string $body, int $template, array $lists): void {
        $this->call('POST', '/campaigns', ['name' => $name, 'subject' => $subject, 'body' => $body, 'lists' => $lists,
            'content_type' => 'richtext', 'template_id' => $template, 'messenger' => 'email', 'type' => 'regular', 'tags' => []]);
    }

    /**
     * Templates.
     *
     * @return array[]
     */
    public function templates(): array {
        return $this->call('GET', '/templates') ?? [];
    }

    /**
     * Adds or replaces a campaign template.
     *
     * @param int|null $id null to add
     * @param string $name
     * @param string $body HTML
     * @return int id
     */
    public function save_template(?int $id, string $name, string $body): int {
        $data = ['name' => $name, 'type' => 'campaign', 'subject' => '', 'body' => $body];
        $saved = $id ? $this->call('PUT', '/templates/' . $id, $data) : $this->call('POST', '/templates', $data);
        return (int) ($saved['id'] ?? $id);
    }

    /**
     * Makes a template the one new campaigns start with.
     *
     * @param int $id
     */
    public function default_template(int $id): void {
        $this->call('PUT', '/templates/' . $id . '/default');
    }

    /**
     * listmonk's settings.
     *
     * @return array
     */
    public function settings(): array {
        return $this->call('GET', '/settings');
    }

    /**
     * Saves all settings; listmonk then restarts itself (unless a campaign is running: at the next restart).
     *
     * @param array $settings
     */
    public function save_settings(array $settings): void {
        $this->call('PUT', '/settings', $settings);
    }
}
