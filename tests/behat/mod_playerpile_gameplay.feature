@mod @mod_playerpile @javascript
Feature: Play a PlayerPile phase
  In order to learn while playing
  As a student
  I need to clear a phase, answering its question and reading its information

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | format |
      | Course 1 | C1        | topics |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity   | course | name | startlevel | endlevel | questiontrios | booktrios | freeboosters |
      | playerpile | C1     | Pile | 1          | 1        | 1             | 1         | 0            |
    And the following "mod_playerpile > questions" exist:
      | playerpile | questiontext       | correct | wrong |
      | Pile       | Is the Sun a star? | True    | False |
    And the following "mod_playerpile > cards" exist:
      | playerpile | title          | text                          |
      | Pile       | Photosynthesis | Plants turn light into sugar. |
    And the following "user preferences" exist:
      | user     | preference               | value |
      | student1 | mod_playerpile_introseen | 1     |

  Scenario: A student wins the first phase and the teacher sees it in the report
    Given I am on the "Pile" "playerpile activity" page logged in as "student1"
    When I click on "Play" "link" in the ".pl-lobby" "css_element"
    And I wait until the PlayerPile board is ready
    And I play the PlayerPile phase of "Pile" to the end answering "True"
    Then I should see "Phase won!"
    And I am on the "Pile" "playerpile activity" page
    And I should see "1 of 10 phases won"
    And I should see "Photosynthesis"
    And I am on the "Pile" "playerpile activity" page logged in as "teacher1"
    And I navigate to "Report" in current page administration
    And I should see "Student One"
    And I should see "1 of 10"

  Scenario: A student opens the game for the first time and reads how to play
    Given I am on the "Pile" "playerpile activity" page logged in as "teacher1"
    When I click on "Play" "link" in the ".pl-lobby" "css_element"
    Then I should see "How to play" in the ".modal.show" "css_element"
