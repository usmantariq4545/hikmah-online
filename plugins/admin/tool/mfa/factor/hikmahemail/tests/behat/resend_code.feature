@factor @factor_hikmahemail @tool_mfa @javascript
Feature: Resend the emailed sign-in code
  In order to sign in when the first code did not arrive
  As a user
  I need to ask for a new code, and the old code must stop working

  Background:
    Given the following config values are set as admin:
      | enabled      | 1             | tool_mfa          |
      | enabled      | 1             | factor_hikmahemail |
      | weight       | 100           | factor_hikmahemail |
      | factor_order | hikmahemail   | tool_mfa          |
      | enabled      | 0             | factor_email      |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | user1    | User      | One      | user1@example.com    |
    And I am on site homepage
    And I follow "Log in"
    And I set the field "Username" to "user1"
    And I set the field "Password" to "user1"
    And I press "Log in"

  Scenario: A new code replaces the old one
    Given I should see "Resend code"
    And the emailed sign-in code for "user1" is "111111"
    And the resend wait for "user1" has passed
    When I reload the page
    And I press "Resend code"
    Then I should see "A new code is on its way"
    And the emailed sign-in code for "user1" is no longer "111111"
    When I set the field "verificationcode" to "111111"
    And I press "Continue"
    Then I should see "That code is wrong or has expired"
    And the emailed sign-in code for "user1" is "222222"
    And I set the field "verificationcode" to "222222"
    And I press "Continue"
    Then I should not see "Resend code"
    And "#page-admin-tool-mfa-auth" "css_element" should not exist

  Scenario: Resend is disabled right after a code is sent
    Then the "Resend code" "button" should be disabled
