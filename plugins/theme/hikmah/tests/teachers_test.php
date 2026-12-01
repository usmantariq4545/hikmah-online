<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace theme_hikmah;

use theme_hikmah\local\home2;

/**
 * Tests for the home page teachers: the "Featured teachers" cohort and the built-in fallback.
 *
 * @package    theme_hikmah
 * @copyright  2026 Hikmah Institute
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \theme_hikmah\local\home2
 */
final class teachers_test extends \advanced_testcase {
    /** @var int[] Profile field ids by shortname. */
    private array $fields = [];

    /**
     * Profile fields and the cohort as the settings scripts create them.
     *
     * @return int cohort id
     */
    private function setup_site(): int {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        foreach (['hkcredentials' => 'Credentials', 'hkteacherorder' => 'Home page order'] as $shortname => $name) {
            $field = $this->getDataGenerator()->create_custom_profile_field(
                ['datatype' => 'text', 'shortname' => $shortname, 'name' => $name]
            );
            $this->fields[$shortname] = (int) $field->id;
        }
        return (int) $this->getDataGenerator()->create_cohort(['idnumber' => home2::COHORT])->id;
    }

    /**
     * A cohort member with profile data.
     *
     * @param int $cohortid
     * @param string $first
     * @param string $last
     * @param array $profile shortname => value
     * @return \stdClass
     */
    private function teacher(int $cohortid, string $first, string $last, array $profile = []): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['firstname' => $first, 'lastname' => $last]);
        foreach ($profile as $shortname => $value) {
            $DB->insert_record('user_info_data', (object) ['userid' => $user->id,
                'fieldid' => $this->fields[$shortname], 'data' => $value, 'dataformat' => 0]);
        }
        cohort_add_member($cohortid, $user->id);
        return $user;
    }

    public function test_fallback_while_cohort_is_empty(): void {
        $this->setup_site();
        $teachers = home2::teachers();
        $this->assertCount(count(home2::TEACHERS), $teachers);
        $this->assertSame(get_string('home2_teacher_khizer', 'theme_hikmah'), $teachers[0]['name']);
        $this->assertSame(
            [['text' => 'Co-Founder, Hikmah Institute'], ['text' => 'LUMS · Aalimiyyah Graduate']],
            $teachers[0]['creds']
        );
        $this->assertSame([3, 2, 4, 5, 1, 6], array_column($teachers, 'order'));
        // Placeholder credentials in [brackets] are left out.
        $this->assertSame([], $teachers[5]['creds']);
    }

    public function test_fallback_without_cohort(): void {
        $this->resetAfterTest();
        $this->assertCount(count(home2::TEACHERS), home2::teachers());
    }

    public function test_cohort_members_ordered_by_profile_field_then_name(): void {
        global $DB;
        $cohortid = $this->setup_site();
        $this->teacher($cohortid, 'Zaid', 'Ali', ['hkteacherorder' => '2']);
        $this->teacher($cohortid, 'Bilal', 'Khan');
        $this->teacher($cohortid, 'Ahmad', 'Raza');
        $this->teacher($cohortid, 'Umar', 'Farooq', ['hkteacherorder' => '1']);
        $gone = $this->teacher($cohortid, 'Hidden', 'Person', ['hkteacherorder' => '0']);
        $DB->set_field('user', 'suspended', 1, ['id' => $gone->id]);

        $teachers = home2::teachers();
        $this->assertSame(['Umar Farooq', 'Zaid Ali', 'Ahmad Raza', 'Bilal Khan'], array_column($teachers, 'name'));
        // The first two sit in the middle of the arc, big and not lifted; the others go outwards and lower.
        $this->assertSame([2, 3, 1, 4], array_column($teachers, 'order'));
        $this->assertSame([true, true, false, false], array_column($teachers, 'big'));
        $this->assertSame([0, 0, 12, 12], array_column($teachers, 'lift'));
    }

    public function test_credentials_split_into_two_lines(): void {
        $cohortid = $this->setup_site();
        $creds = ['hkcredentials' => 'Co-Founder, Hikmah Institute · LUMS · Aalimiyyah Graduate'];
        $this->teacher($cohortid, 'Khizer', 'Khalid', $creds);
        $this->assertSame(
            [['text' => 'Co-Founder, Hikmah Institute'], ['text' => 'LUMS · Aalimiyyah Graduate']],
            home2::teachers()[0]['creds']
        );

        $this->assertSame(['One', 'Two'], home2::credential_lines("One\nTwo\nThree"));
        $this->assertSame(['Only one'], home2::credential_lines(' Only one '));
        $this->assertSame([], home2::credential_lines(''));
    }

    public function test_picture_or_initials(): void {
        global $DB;
        $cohortid = $this->setup_site();
        $withphoto = $this->teacher($cohortid, 'Faaiz', 'Hassan', ['hkteacherorder' => '1']);
        $DB->set_field('user', 'picture', 1, ['id' => $withphoto->id]);
        $this->teacher($cohortid, 'Maaz', 'Ansari', ['hkteacherorder' => '2']);

        [$first, $second] = home2::teachers();
        // The large picture (f3); without an uploaded icon file the test site serves the default image at that size.
        $this->assertStringEndsWith('/f3', explode('?', $first['photo'])[0]);
        $this->assertSame('', $second['photo']);
        $this->assertSame('MA', $second['initials']);
    }

    public function test_arc_for_odd_count(): void {
        $this->resetAfterTest();
        $arc = array_map(fn($i) => home2::arc($i, 5), range(0, 4));
        $this->assertSame([3, 4, 2, 5, 1], array_column($arc, 'order'));
        $this->assertSame([true, false, false, false, false], array_column($arc, 'big'));
        $this->assertSame([0, 12, 12, 36, 36], array_column($arc, 'lift'));
    }
}
