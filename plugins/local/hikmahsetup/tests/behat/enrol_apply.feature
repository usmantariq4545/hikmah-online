@local @local_hikmahsetup @enrol_apply
Feature: Approval enrolment with enrol_apply
  In order to run free courses that need approval
  As a learner
  I apply for a course, a manager approves the application, and I get access

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | learner1 | Aisha     | Khan     | aisha@example.com   |
      | manager1 | Bilal     | Ahmed    | manager@example.com |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "role capability" exists:
      | role                           | manager |
      | enrol/apply:manageapplications | allow   |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "activities" exist:
      | activity | name         | course | idnumber |
      | page     | Welcome page | C1     | page1    |
    And I log in as "admin"
    And I navigate to "Plugins > Enrolments > Manage enrol plugins" in site administration
    And I click on "Enable" "link" in the "Course enrol confirmation" "table_row"
    And I add "Course enrol confirmation" enrolment method in "Course 1" with:
      | Allow new course enrol request | Yes     |
      | roleid                         | Student |
    And I log out

  Scenario: An application stays pending until a manager approves it
    When I log in as "learner1"
    And I am on "Course 1" course homepage
    And I press "Enrol me"
    Then I should see "Enrolment application successfully sent"
    And I am on "Course 1" course homepage
    And I should not see "Welcome page"
    And I log out
    And I log in as "manager1"
    And I visit "/enrol/apply/manage.php"
    And I should see "Aisha Khan"
    And I set the field with xpath "//tr[contains(., 'Aisha Khan')]//input[@type='checkbox']" to "1"
    And I set the field "formaction" to "Confirm requests"
    And I click on "//div[contains(@class, 'formaction')]//input[@type='submit']" "xpath_element"
    And I log out
    And I log in as "learner1"
    And I am on "Course 1" course homepage
    And I should see "Welcome page"
