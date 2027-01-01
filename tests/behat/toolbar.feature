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

  Scenario: A text in a language without a voice is not read by another voice
    Given the following "activities" exist:
      | activity | course | name  | idnumber | content                                                                    |
      | page     | BIO1   | Mixed | page3    | <p lang="ar">الخلية هي الوحدة الأساسية.</p><p>The cell is the unit.</p>   |
    And I am on the "Mixed" "page activity" page logged in as "student1"
    And ReadAssist speech is simulated
    And I clear what ReadAssist said
    And I open the ReadAssist toolbar
    When I press the "play" ReadAssist control
    Then ReadAssist should have said "The cell is the unit."
    And ReadAssist should not have said "الخلية"
    And I should see "This device has no voice for Arabic" in the ".toast-wrapper" "css_element"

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

  Scenario: The toolbar leaves a bar that sticks to the lower edge free
    Given I am on the "What is a cell?" "page activity" page logged in as "student1"
    When another control sticks in the corner of the ReadAssist toolbar
    Then the ReadAssist toolbar should not cover the control in the corner
    When I open the ReadAssist toolbar
    Then the ReadAssist toolbar should not cover the control in the corner

  Scenario: The launcher leaves the links of a page free on a phone
    Given the following "activities" exist:
      | activity | course | name    | idnumber | content |
      | page     | BIO1   | Sources | page3    | <p><a href="#">Source 1</a></p><p><a href="#">Source 2</a></p><p><a href="#">Source 3</a></p><p><a href="#">Source 4</a></p><p><a href="#">Source 5</a></p><p><a href="#">Source 6</a></p><p><a href="#">Source 7</a></p><p><a href="#">Source 8</a></p><p><a href="#">Source 9</a></p><p><a href="#">Source 10</a></p><p><a href="#">Source 11</a></p><p><a href="#">Source 12</a></p><p><a href="#">Source 13</a></p><p><a href="#">Source 14</a></p><p><a href="#">Source 15</a></p><p><a href="#">Source 16</a></p><p><a href="#">Source 17</a></p><p><a href="#">Source 18</a></p><p><a href="#">Source 19</a></p><p><a href="#">Source 20</a></p><p><a href="#">Source 21</a></p><p><a href="#">Source 22</a></p><p><a href="#">Source 23</a></p><p><a href="#">Source 24</a></p><p><a href="#">Source 25</a></p><p><a href="#">Source 26</a></p><p><a href="#">Source 27</a></p><p><a href="#">Source 28</a></p><p><a href="#">Source 29</a></p><p><a href="#">Source 30</a></p> |
    And I change window size to "390x740"
    When I am on the "Sources" "page activity" page logged in as "student1"
    Then the ReadAssist launcher should leave the controls of the page free

  Scenario: The launcher lies below the open course index of a phone
    Given I log in as "student1"
    And I change window size to "390x844"
    And I am on the "What is a cell?" "page activity" page
    When I click on "Open course index" "button"
    Then the ReadAssist launcher should be covered
    And I click on "Close course index" "button"
    And I open the ReadAssist toolbar
    And the "studybtn" ReadAssist control should be visible

  Scenario: The page stays when the session has ended
    Given I am on the "Exam notes" "page activity" page logged in as "teacher1"
    And I open the ReadAssist toolbar
    And I press the "shield" ReadAssist control
    And I choose the "Exam-Safe" ReadAssist mode
    And the session of "teacher1" ends beside the ReadAssist toolbar
    When I press the "save" ReadAssist control
    Then the "live" ReadAssist control should contain "The policy was not saved."
    And the "policyerror" ReadAssist control should be visible
    And the "policyerror" ReadAssist control should contain "The policy was not saved."
    And I should see "Read these notes before the exam."

  Scenario Outline: On a phone the page below the toolbar can be used and scrolled past it
    Given the following "activities" exist:
      | activity | course | name  | idnumber | content |
      | page     | BIO1   | Cards | page4    | <div tabindex="0" style="height:300px">Card 1</div><div tabindex="0" style="height:300px">Card 2</div><div tabindex="0" style="height:300px">Card 3</div><p>The last line.</p> |
    And I change window size to "<size>"
    And I am on the "Cards" "page activity" page logged in as "student1"
    Then ReadAssist should take clicks only on its visible buttons
    And the end of the page should be above the ReadAssist toolbar
    When I open the ReadAssist toolbar
    Then ReadAssist should take clicks only on its visible buttons
    And the end of the page should be above the ReadAssist toolbar

    Examples:
      | size    |
      | 390x844 |
      | 360x640 |
