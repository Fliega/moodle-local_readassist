@local @local_readassist
Feature: Accessibility conformance report
  In order to answer accessibility and data protection questions about ReadAssist
  As an administrator
  I need a conformance report with the settings of my site

  Scenario: The report lists the WCAG criteria and the site checks
    Given I log in as "admin"
    When I navigate to "Plugins > Local plugins > ReadAssist control centre" in site administration
    And I follow "Compliance"
    Then I should see "Settings of this site"
    And I should see "Only voices that run on the device are used"
    And I should see "Table 1: Success criteria, level A"
    And I should see "Table 2: Success criteria, level AA"
    And I should see "Partially Supports" in the "2.4.11 Focus Not Obscured (Minimum)" "table_row"
    And I should see "Supports" in the "1.4.3 Contrast (Minimum)" "table_row"
    And "Download report" "link" should exist

  Scenario: Online voices show up as a point to check
    Given the following config values are set as admin:
      | onlinevoices | 1 | local_readassist |
    And I log in as "admin"
    When I visit "/local/readassist/admin/compliance.php"
    Then I should see "Browsers may send the text being read to their maker's speech service"
