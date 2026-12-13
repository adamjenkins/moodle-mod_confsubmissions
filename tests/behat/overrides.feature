@mod @mod_confsubmissions
Feature: Teachers give users and groups their own submission dates
  In order to let some speakers submit after the call has closed
  As a teacher
  I need to add user and group overrides of the opening and closing dates

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
      | student2 | Gina      | Grouped  | student2@example.com |
      | student3 | Olga      | Other    | student3@example.com |
    And the following "courses" exist:
      | fullname | shortname | summary |
      | Course 1 | C1        |         |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
    And the following "groups" exist:
      | name          | course | idnumber |
      | Late speakers | C1     | G1       |
    And the following "group members" exist:
      | user     | group |
      | student2 | G1    |
    And the following "activities" exist:
      | activity        | name            | course | idnumber | timeclose     |
      | confsubmissions | Call for papers | C1     | cfp1     | ##yesterday## |

  @javascript
  Scenario: A teacher adds a user override and a group override, and only those students may still submit
    Given I am on the "cfp1" "Activity" page logged in as "teacher1"
    And I navigate to "Overrides" in current page administration
    When I select "User overrides" from the "Overrides" singleselect
    And I press "Add user override"
    And I set the following fields to these values:
      | Override user      | Sam Student |
      | timeclose[enabled] | 1           |
      | timeclose[year]    | 2030        |
    And I press "Save"
    Then I should see "The override was saved."
    And I should see "2030" in the "Sam Student" "table_row"
    And I select "Group overrides" from the "Overrides" singleselect
    And I press "Add group override"
    And I set the following fields to these values:
      | Override group     | Late speakers |
      | timeclose[enabled] | 1             |
      | timeclose[year]    | 2031          |
    And I press "Save"
    And I should see "2031" in the "Late speakers" "table_row"
    And I log out
    And I am on the "cfp1" "Activity" page logged in as "student1"
    And I should see "New submission"
    And I should see "2030"
    And I log out
    And I am on the "cfp1" "Activity" page logged in as "student2"
    And I should see "New submission"
    And I should see "2031"
    And I log out
    And I am on the "cfp1" "Activity" page logged in as "student3"
    And I should see "Submissions are not currently open."
    And I should not see "New submission"
