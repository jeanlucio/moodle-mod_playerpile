@mod @mod_playerpile
Feature: Limit the PlayerPile report to the teacher's groups
  In order to keep each class's results to its own teachers
  As a teacher
  I need the report to list only the students of my group when the activity uses separate groups

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Student   | One      | student1@example.com |
      | student2 | Student   | Two      | student2@example.com |
    And the following "courses" exist:
      | fullname | shortname | format |
      | Course 1 | C1        | topics |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | teacher1 | C1     | teacher |
      | student1 | C1     | student |
      | student2 | C1     | student |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group 1 | C1     | G1       |
      | Group 2 | C1     | G2       |
    And the following "group members" exist:
      | user     | group |
      | teacher1 | G1    |
      | student1 | G1    |
      | student2 | G2    |
    And the following "activities" exist:
      | activity   | course | name | groupmode |
      | playerpile | C1     | Pile | 1         |

  Scenario: The report of an activity in separate groups lists only the teacher's group
    Given I am on the "Pile" "playerpile activity" page logged in as "teacher1"
    When I navigate to "Report" in current page administration
    Then I should see "Student One"
    And I should not see "Student Two"
