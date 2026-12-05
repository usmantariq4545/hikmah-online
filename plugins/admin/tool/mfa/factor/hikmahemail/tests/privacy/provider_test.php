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

namespace factor_hikmahemail\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use factor_hikmahemail\local\codes;

/**
 * Privacy provider tests.
 *
 * @package    factor_hikmahemail
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \factor_hikmahemail\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Metadata is described.
     */
    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new collection('factor_hikmahemail'));
        $this->assertNotEmpty($collection->get_collection());
    }

    /**
     * The user context is found once a code exists.
     */
    public function test_get_contexts_for_userid(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->assertEmpty(provider::get_contexts_for_userid($user->id)->get_contextids());
        codes::issue($user->id);
        $contextids = provider::get_contexts_for_userid($user->id)->get_contextids();
        $this->assertEquals([\context_user::instance($user->id)->id], $contextids);
    }

    /**
     * Users in a context.
     */
    public function test_get_users_in_context(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        codes::issue($user->id);
        $context = \context_user::instance($user->id);
        $userlist = new userlist($context, 'factor_hikmahemail');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$user->id], $userlist->get_userids());
    }

    /**
     * Export has times and counts but never the hash.
     */
    public function test_export_user_data(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        codes::issue($user->id);
        $context = \context_user::instance($user->id);
        $this->export_context_data_for_user($user->id, $context, 'factor_hikmahemail');
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'factor_hikmahemail')]);
        $this->assertNotEmpty($data);
        $this->assertFalse(isset($data->codehash));
        $this->assertEquals(1, $data->sendcount);
    }

    /**
     * Delete for one user.
     */
    public function test_delete_data_for_user(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        codes::issue($user->id);
        codes::issue($other->id);
        $context = \context_user::instance($user->id);
        provider::delete_data_for_user(new approved_contextlist($user, 'factor_hikmahemail', [$context->id]));
        $this->assertNull(codes::get($user->id));
        $this->assertNotNull(codes::get($other->id));
    }

    /**
     * Delete for users in a context.
     */
    public function test_delete_data_for_users(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        codes::issue($user->id);
        $context = \context_user::instance($user->id);
        provider::delete_data_for_users(new approved_userlist($context, 'factor_hikmahemail', [$user->id]));
        $this->assertNull(codes::get($user->id));
    }

    /**
     * Delete for all users in a context.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        codes::issue($user->id);
        provider::delete_data_for_all_users_in_context(\context_user::instance($user->id));
        $this->assertNull(codes::get($user->id));
    }
}
