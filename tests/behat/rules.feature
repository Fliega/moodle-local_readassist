@local @local_readassist @javascript
Feature: Pronunciation rules and policies in their own forms
  In order to have terms of my subject read as we say them
  As a teacher
  I need rules that my students hear, and forms that survive a long break

  Background:
    Given the following "categories" exist:
      | name    | category | idnumber |
      | Biology | 0        | CAT1     |
    And the following "courses" exist:
      | fullname     | shortname | category |
      | Cell biology | BIO1      | CAT1     |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
      | teacher1 | Terry     | Teacher  |
      | tutor1   | Toni      | Tutor    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | BIO1   | student        |
      | teacher1 | BIO1   | editingteacher |
      | tutor1   | BIO1   | teacher        |
    And the following "activities" exist:
      | activity | course | name    | idnumber | content                                    |
      | page     | BIO1   | Results | page1    | <p>Reject it if p&lt;0.05 in the test.</p> |

  Scenario: A rule with a sign is saved, heard by the student, changed and deleted
    Given I log in as "teacher1"
    And I open the ReadAssist "Course rule of BIO1" form
    And I set the following fields to these values:
      | Term    | p<0.05               |
      | Read as | p below five percent |
    And I press "Save changes"
    And I should see "p<0.05" in the "p below five percent" "table_row"
    When I am on the "Results" "page activity" page logged in as "student1"
    And ReadAssist speech is simulated
    And I clear what ReadAssist said
    And I open the ReadAssist toolbar
    And I press the "play" ReadAssist control
    Then ReadAssist should have said "Reject it if p below five percent in the test."
    When I log in as "teacher1"
    And I open the ReadAssist "Saved course rule of BIO1" form
    And the field "Term" matches value "p<0.05"
    And I set the field "Read as" to "p under 0.05"
    And I press "Save changes"
    And I should see "p under 0.05"
    And I should not see "p below five percent"
    And I click on "Delete" "link" in the "p under 0.05" "table_row"
    And I press "Continue"
    Then I should not see "p under 0.05"

  Scenario: A tutor without the right cannot open the rules of the course
    Given I log in as "tutor1"
    When I am on the "Cell biology" course page
    Then "ReadAssist pronunciation" "link" should not exist
    And the ReadAssist rules of "BIO1" are refused

  Scenario Outline: After a long break people are back at the rule they were writing
    Given I log in as "teacher1"
    And I open the ReadAssist "Course rule of BIO1" form
    And I set the following fields to these values:
      | Term    | ATP   |
      | Read as | A T P |
    And I press "Save changes"
    And I log in as "<user>"
    And I open the ReadAssist "<form>" form
    And I set the following fields to these values:
      | Term    | NADH     |
      | Read as | Too late |
    When the session of "<user>" ends beside the ReadAssist toolbar
    And I press "Save changes"
    And I set the field "Username" to "<user>"
    And I set the field "Password" to "<user>"
    And I press "Log in"
    Then I should see "<shown>" in the "#region-main" "css_element"
    And the field "Term" matches value "<term>"
    And the field "Read as" matches value "<read as>"

    Examples:
      | user     | form                      | shown     | term | read as |
      | teacher1 | Course rule of BIO1       | Add rule  |      |         |
      | teacher1 | Saved course rule of BIO1 | Edit rule | ATP  | A T P   |
      | admin    | Site rule                 | Add rule  |      |         |

  Scenario Outline: After a long break an administrator is back at the settings
    Given I log in as "admin"
    And I open the ReadAssist "<form>" form
    And I set the field "<field>" to "<value>"
    When the session of "admin" ends beside the ReadAssist toolbar
    And I press "<button>"
    And I set the field "Username" to "admin"
    And I set the field "Password" to "admin"
    And I press "Log in"
    Then I should see "<shown>" in the "#region-main" "css_element"
    And the field "<field>" matches value "<kept>"

    Examples:
      | form             | field           | value                        | button       | shown                         | kept |
      | Site policy      | ReadAssist mode | Exam-Safe (read aloud only)  | Save policy  | ReadAssist mode               | Full Study |
      | Category of CAT1 | ReadAssist mode | Exam-Safe (read aloud only)  | Save policy  | ReadAssist policy             | Inherit |
      | Packs            | Catalogue URL   | https://example.com/old.json | Save changes | Catalogue and monthly updates | https://raw.githubusercontent.com/Fliega/moodle-local_readassist/main/dictionaries.json |
