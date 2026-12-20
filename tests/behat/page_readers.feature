@local @local_readassist @javascript
Feature: Read quiz questions and Book chapters aloud
  In order to listen to a quiz question or a whole book
  As a student
  I need Listen buttons on quiz questions and a Book reader that leads on to the next chapter

  Background:
    Given the following "courses" exist:
      | fullname     | shortname |
      | Cell biology | BIO1      |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | BIO1   | student |

  Scenario: Each quiz question gets a Listen button that reads it
    Given the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | BIO1      | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext                         |
      | Test questions   | truefalse | TF1  | All living things are made of cells. |
      | Test questions   | truefalse | TF2  | Viruses are made of cells.           |
    And the following "activities" exist:
      | activity | course | name      | idnumber |
      | quiz     | BIO1   | Cell quiz | quiz1    |
    And the following "local_readassist > policies" exist:
      | activity | mode      |
      | quiz1    | Exam-Safe |
    And quiz "Cell quiz" contains the following questions:
      | question | page |
      | TF1      | 1    |
      | TF2      | 1    |
    And I am on the "Cell quiz" "quiz activity" page logged in as "student1"
    When I press "Attempt quiz"
    Then "Listen to question 1" "button" should exist in the "Question 1" "question"
    And "Listen to question 2" "button" should exist in the "Question 2" "question"
    And ReadAssist speech is simulated
    And I clear what ReadAssist said
    When I press the ReadAssist quiz button "Listen to question 2"
    Then ReadAssist should have said "Viruses are made of cells."

  Scenario: The Book reader opens the next chapter after the last sentence
    Given the following "activities" exist:
      | activity | course | name      | idnumber |
      | book     | BIO1   | Cell book | book1    |
    And the following "mod_book > chapters" exist:
      | book      | title       | content                       | pagenum |
      | Cell book | Chapter one | <p>Cells divide by mitosis.</p> | 1       |
      | Cell book | Chapter two | <p>Meiosis makes sex cells.</p> | 2       |
    And I am on the "Cell book" "book activity" page logged in as "student1"
    And ReadAssist speech is simulated
    And I clear what ReadAssist said
    When I open the ReadAssist toolbar
    And I press the "play" ReadAssist control
    Then ReadAssist should have said "Cells divide by mitosis."
    And the "booknext" ReadAssist control should be visible
    And I wait "6" seconds
    And I should see "Meiosis makes sex cells."

  Scenario: Stay here keeps the student on the chapter
    Given the following "activities" exist:
      | activity | course | name      | idnumber |
      | book     | BIO1   | Cell book | book1    |
    And the following "mod_book > chapters" exist:
      | book      | title       | content                       | pagenum |
      | Cell book | Chapter one | <p>Cells divide by mitosis.</p> | 1       |
      | Cell book | Chapter two | <p>Meiosis makes sex cells.</p> | 2       |
    And I am on the "Cell book" "book activity" page logged in as "student1"
    And ReadAssist speech is simulated
    When I open the ReadAssist toolbar
    And I press the "play" ReadAssist control
    And I press the "booknext" ReadAssist control
    And I wait "6" seconds
    Then I should see "Cells divide by mitosis."
    And I should not see "Meiosis makes sex cells."
