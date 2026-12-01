@mod @mod_playerpile @javascript
Feature: Set up a PlayerPile activity
  In order to fit the game to my class
  As a teacher
  I need to choose its levels and write its information

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | format |
      | Course 1 | C1        | topics |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |

  Scenario: The teacher creates an activity with a range of levels
    Given I log in as "teacher1"
    When I add a "playerpile" activity to course "Course 1" section "1" and I fill the form with:
      | Name        | Pile |
      | First level | 4    |
      | Last level  | 2    |
    Then I should see "The last level cannot come before the first level."
    And I set the field "Last level" to "6"
    And I press "Save and display"
    And I should see "0 of 30 phases won"
    And I should see "Next: level 4, phase 1"

  Scenario: The teacher writes information through its page
    Given the following "activities" exist:
      | activity   | course | name |
      | playerpile | C1     | Pile |
    And I am on the "Pile" "playerpile activity" page logged in as "teacher1"
    When I navigate to "Manage information" in current page administration
    And I click on "Add information" "link"
    And I set the following fields to these values:
      | Title   | Photosynthesis                |
      | Content | Plants turn light into sugar. |
    And I press "Save changes"
    Then I should see "Photosynthesis"
