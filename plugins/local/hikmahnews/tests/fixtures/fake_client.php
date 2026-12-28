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
 * A listmonk that lives in memory, for the tests. It behaves like the real one where it matters: an address is unique,
 * and updating a person keeps the "unsubscribed" mark of a list they left.
 *
 * @package    local_hikmahnews
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_client extends client {
    /** @var array[] id => person */
    public array $people = [];

    /** @var array[] id => list */
    public array $alllists = [];

    /** @var array[] campaigns */
    public array $sent = [];

    /** @var int number of changes made to people */
    public int $writes = 0;

    /** @var bool listmonk is down */
    public bool $down = false;

    /** @var int last id given out */
    private int $lastid = 0;

    #[\Override]
    protected function call(string $method, string $path, ?array $body = null) {
        throw new \coding_exception('The tests never call the real email tool: ' . $path);
    }

    #[\Override]
    public function subscribers(): array {
        if ($this->down) {
            throw new \moodle_exception('error_unreachable', 'local_hikmahnews');
        }
        return array_column($this->people, null, 'email');
    }

    #[\Override]
    public function create_subscriber(array $person): void {
        $this->writes++;
        $id = ++$this->lastid;
        if (isset($this->subscribers()[$person['email']])) {
            throw new \coding_exception('Address exists already: ' . $person['email']);
        }
        $this->people[$id] = ['id' => $id, 'status' => 'enabled'] + $person;
        $this->people[$id]['lists'] = array_map(
            fn($list) => ['id' => $list, 'subscription_status' => 'confirmed'],
            $person['lists']
        );
    }

    #[\Override]
    public function update_subscriber(int $id, array $person): void {
        $this->writes++;
        $old = array_column($this->people[$id]['lists'], 'subscription_status', 'id');
        $person['lists'] = array_map(
            fn($list) => ['id' => $list, 'subscription_status' => $old[$list] ?? 'confirmed'],
            $person['lists']
        );
        $this->people[$id] = $person + $this->people[$id];
    }

    #[\Override]
    public function delete_subscriber(int $id): void {
        $this->writes++;
        unset($this->people[$id]);
    }

    #[\Override]
    public function lists(): array {
        return array_values($this->alllists);
    }

    #[\Override]
    public function create_list(string $name, array $tags, string $description = ''): int {
        $id = ++$this->lastid;
        $this->alllists[$id] = ['id' => $id, 'name' => $name, 'tags' => $tags];
        return $id;
    }

    #[\Override]
    public function rename_list(array $list, string $name): void {
        $this->alllists[$list['id']]['name'] = $name;
    }

    #[\Override]
    public function campaigns(int $limit = 50): array {
        return $this->sent;
    }

    /**
     * Names of the lists a person is on.
     *
     * @param string $email
     * @return string[]
     */
    public function lists_of(string $email): array {
        $names = [];
        foreach ($this->subscribers()[$email]['lists'] as $list) {
            $names[] = $this->alllists[$list['id']]['name'];
        }
        sort($names);
        return $names;
    }

    /**
     * The person presses "unsubscribe" in an email.
     *
     * @param string $email
     */
    public function unsubscribe(string $email): void {
        $id = $this->subscribers()[$email]['id'];
        $this->people[$id]['lists'][0]['subscription_status'] = 'unsubscribed';
    }
}
