@local @local_readassist @javascript
Feature: Read a page aloud with the ReadAssist toolbar
  In order to follow course text by listening
  As a student
  I need a reading toolbar that respects the policy of the course and activity

  Background:
    Given the following "courses" exist:
      | fullname     | shortname |
      | Cell biology | BIO1      |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
      | teacher1 | Terry     | Teacher  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | BIO1   | student        |
      | teacher1 | BIO1   | editingteacher |
    And the following "activities" exist:
      | activity | course | name            | idnumber | content                                                               |
      | page     | BIO1   | What is a cell? | page1    | <p>The cell is the basic unit of life. Mitochondria make energy.</p> |
      | page     | BIO1   | Exam notes      | page2    | <p>Read these notes before the exam.</p>                              |

  Scenario: A student opens the toolbar and listens to the page
    Given I am on the "What is a cell?" "page activity" page logged in as "student1"
    And ReadAssist speech is simulated
    And I clear what ReadAssist said
    When I open the ReadAssist toolbar
    And the "studybtn" ReadAssist control should be visible
    When I press the "play" ReadAssist control
    Then ReadAssist should have said "The cell is the basic unit of life."
    And ReadAssist should have said "Mitochondria make energy."

  Scenario: Exam-Safe keeps read aloud and turns the study tools off
    Given the following "local_readassist > policies" exist:
      | activity | mode      |
      | page2    | Exam-Safe |
    When I am on the "Exam notes" "page activity" page logged in as "student1"
    And I open the ReadAssist toolbar
    Then the "badge" ReadAssist control should contain "Exam-Safe"
    And the "play" ReadAssist control should be visible
    And the "spotlight" ReadAssist control should be visible

  Scenario: No-Go removes the toolbar for students but not for teachers
    Given the following "local_readassist > policies" exist:
      | activity | mode  |
      | page2    | No-Go |
    When I am on the "Exam notes" "page activity" page logged in as "student1"
    Then the ReadAssist toolbar should not be on the page
    And I am on the "What is a cell?" "page activity" page
    And the ReadAssist toolbar should be on the page
    When I am on the "Exam notes" "page activity" page logged in as "teacher1"
    Then the ReadAssist toolbar should be on the page

  Scenario: A teacher makes an activity Exam-Safe from the toolbar
    Given I am on the "Exam notes" "page activity" page logged in as "teacher1"
    When I open the ReadAssist toolbar
    And I press the "shield" ReadAssist control
    Then the "drawer" ReadAssist control should be visible
    And I choose the "Exam-Safe" ReadAssist mode
    And I press the "save" ReadAssist control
    And the "effective" ReadAssist control should contain "Exam-Safe"
    When I am on the "Exam notes" "page activity" page logged in as "student1"
    And I open the ReadAssist toolbar
    Then the "badge" ReadAssist control should contain "Exam-Safe"

  Scenario: The toolbar leaves a control in its corner free
    Given I am on the "What is a cell?" "page activity" page logged in as "student1"
    When another control is fixed in the corner of the ReadAssist toolbar
    Then the ReadAssist toolbar should not cover the control in the corner
    When I open the ReadAssist toolbar
    Then the ReadAssist toolbar should not cover the control in the corner
