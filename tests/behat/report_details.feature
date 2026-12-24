@customfield @customfield_repeatable @core_reportbuilder @javascript
Feature: Repeatable sets of a custom report
  In order to keep structured repeatable data on my custom reports
  As an admin
  I need the sets I type in the report's dialogue to be saved

  Background:
    Given the following "custom field categories" exist:
      | name              | component          | area   | itemid |
      | Category for test | core_reportbuilder | report | 0      |
    And the following "custom fields" exist:
      | name   | category          | type       | shortname | configdata                                                                                                                                |
      | Owners | Category for test | repeatable | owners    | {"required":"1","schema":"{\"version\":2,\"columns\":[{\"key\":\"owner\",\"label\":\"Owner\",\"mode\":\"free\",\"title\":true}]}"} |

  Scenario: Sets typed in the dialogue are saved, and a missing required value creates no report
    Given I log in as "admin"
    And I change window size to "large"
    And I navigate to "Reports > Report builder > Custom reports" in site administration
    And I click on "New report" "button"
    And I set the following fields in the "New report" "dialogue" to these values:
      | Name          | Owned report |
      | Report source | Users        |
    When I click on "Save" "button" in the "New report" "dialogue"
    # The dialogue stays open with the error, so the same one is saved again.
    Then I should see "Required" in the "[id^='fgroup_id_error_customfield_owners']" "css_element"
    And I set the field "id_customfield_owners_1_1" to "First owner"
    And I click on "Add new set" "button" in the "New report" "dialogue"
    And I set the field "id_customfield_owners_2_1" to "Second owner"
    And I click on "Save" "button" in the "New report" "dialogue"
    And I click on "Close 'Owned report' editor" "button"
    And the following should exist in the "Reports list" table:
      | Name         |
      | Owned report |
    And I press "Edit report details" action in the "Owned report" report row
    And the field "id_customfield_owners_1_1" matches value "First owner"
    And the field "id_customfield_owners_2_1" matches value "Second owner"
    # Removing a set with the keyboard leaves the focus on the next one's button.
    And I click on "Remove set 1" "button" in the "Edit report details" "dialogue"
    And the focused element is "Remove set 1" "button" in the "Edit report details" "dialogue"
    And I click on "Save" "button" in the "Edit report details" "dialogue"
    And I press "Edit report details" action in the "Owned report" report row
    And the field "id_customfield_owners_1_1" matches value "Second owner"
