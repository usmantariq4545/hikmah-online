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

namespace factor_hikmahemail;

use factor_hikmahemail\local\codes;

/**
 * Tests for the emailed code rules.
 *
 * @package    factor_hikmahemail
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \factor_hikmahemail\local\codes
 */
final class codes_test extends \advanced_testcase {
    /** @var int Fixed start time for all tests. */
    const T0 = 1800000000;

    /**
     * First code and the 60 second wait.
     */
    public function test_first_issue_and_wait(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $code = codes::issue($user->id, self::T0);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertSame(60, codes::wait_seconds($user->id, self::T0));
        $this->assertNull(codes::issue($user->id, self::T0 + 59));
        $this->assertNotNull(codes::issue($user->id, self::T0 + 60));
    }

    /**
     * Cooldowns grow and the fifth send hits the cap until the window ends.
     */
    public function test_escalation_and_cap(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $now = self::T0;
        $expected = [60, 60, 120, 300];
        foreach ($expected as $i => $cooldown) {
            $this->assertNotNull(codes::issue($user->id, $now), 'send ' . ($i + 1));
            $this->assertSame($cooldown, codes::wait_seconds($user->id, $now));
            $this->assertFalse(codes::at_cap($user->id, $now));
            $now += $cooldown;
        }
        $this->assertNotNull(codes::issue($user->id, $now));
        $this->assertTrue(codes::at_cap($user->id, $now));
        $this->assertSame(self::T0 + 1800 - $now, codes::wait_seconds($user->id, $now));
        $this->assertNull(codes::issue($user->id, self::T0 + 1799));
        $this->assertNotNull(codes::issue($user->id, self::T0 + 1800));
        $this->assertSame(1, (int) codes::get($user->id)->sendcount);
        $this->assertFalse(codes::at_cap($user->id, self::T0 + 1800));
    }

    /**
     * A correct code works once.
     */
    public function test_verify_single_use(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $code = codes::issue($user->id, self::T0);
        $wrong = $code === '000000' ? '000001' : '000000';
        $this->assertFalse(codes::verify($user->id, $wrong, self::T0 + 5));
        $this->assertTrue(codes::verify($user->id, $code, self::T0 + 5));
        $this->assertFalse(codes::verify($user->id, $code, self::T0 + 6));
        $this->assertFalse(codes::has_live_code($user->id, self::T0 + 6));
    }

    /**
     * A code expires after ten minutes.
     */
    public function test_verify_expiry(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $user1 = $generator->create_user();
        $user2 = $generator->create_user();
        $code1 = codes::issue($user1->id, self::T0);
        $code2 = codes::issue($user2->id, self::T0);
        $this->assertTrue(codes::has_live_code($user1->id, self::T0 + 599));
        $this->assertFalse(codes::has_live_code($user1->id, self::T0 + 600));
        $this->assertTrue(codes::verify($user1->id, $code1, self::T0 + 599));
        $this->assertFalse(codes::verify($user2->id, $code2, self::T0 + 600));
    }

    /**
     * A new code replaces the old one.
     */
    public function test_resend_invalidates_old_code(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $first = codes::issue($user->id, self::T0);
        $second = codes::issue($user->id, self::T0 + 60);
        $this->assertNotNull($second);
        if ($first !== $second) {
            $this->assertFalse(codes::verify($user->id, $first, self::T0 + 61));
        }
        $this->assertTrue(codes::verify($user->id, $second, self::T0 + 61));
    }

    /**
     * Codes are stored hashed and surrounding whitespace is ignored.
     */
    public function test_hashed_storage_and_trim(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $code = codes::issue($user->id, self::T0);
        $row = codes::get($user->id);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $row->codehash);
        $this->assertNotEquals($code, $row->codehash);
        $this->assertTrue(codes::verify($user->id, ' ' . $code . ' ', self::T0 + 1));
    }

    /**
     * Clearing removes the row and the wait.
     */
    public function test_clear(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        codes::issue($user->id, self::T0);
        $this->assertSame(60, codes::wait_seconds($user->id, self::T0));
        codes::clear($user->id);
        $this->assertNull(codes::get($user->id));
        $this->assertSame(0, codes::wait_seconds($user->id, self::T0));
    }
}
