@mod @mod_confsubmissions
Feature: The call for submissions page shows each role what it may do
  In order to run a call for submissions
  As a teacher
  I need to see every submission and the management links, while students see only their own

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | summary |
      | Course 1 | C1        |         |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity        | name             | course | idnumber |
      | confsubmissions | Call for papers  | C1     | cfp1     |

  Scenario: A teacher sees all submissions and the management links
    Given I am on the "cfp1" "Activity" page logged in as "teacher1"
    Then I should see "All submissions"
    And I should see "Manage tracks"
    And I should see "Manage notifications"

  Scenario: A student sees their own submissions only
    Given I am on the "cfp1" "Activity" page logged in as "student1"
    Then I should see "My submissions"
    And I should see "New submission"
    And I should not see "All submissions"
    And I should not see "Manage tracks"

  Scenario: A teacher sorts all submissions by track with a click on the column header
    Given the following "mod_confsubmissions > tracks" exist:
      | activity | name     |
      | cfp1     | Security |
      | cfp1     | Agile    |
    And the following "mod_confsubmissions > submissions" exist:
      | activity | user     | title      | track    |
      | cfp1     | student1 | Alpha talk | Security |
      | cfp1     | student1 | Beta talk  | Agile    |
    And I am on the "cfp1" "Activity" page logged in as "teacher1"
    When I click on "Track" "link" in the "mod_confsubmissions_all" "table"
    Then "Beta talk" "text" should appear before "Alpha talk" "text"
    And I click on "Track" "link" in the "mod_confsubmissions_all" "table"
    And "Alpha talk" "text" should appear before "Beta talk" "text"
