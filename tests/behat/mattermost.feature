@communication @communication_mattermost
Feature: Course channels in Mattermost
  In order to talk with my class in Mattermost
  As a teacher
  I can give my course a private Mattermost channel that enrolled people join

  Background:
    Given a Mattermost test server is configured
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname        | shortname |
      | Firewall basics | NET101    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | NET101 | editingteacher |
      | student1 | NET101 | student        |

  @javascript
  Scenario: A teacher turns on a Mattermost channel and the class joins it
    Given I am on the "NET101" "Course" page logged in as "teacher1"
    When I navigate to "Communication" in current page administration
    And I set the field "selectedcommunication" to "Mattermost"
    And I wait to be redirected
    And I set the following fields to these values:
      | communication_mattermostroomname | NET101 Firewall basics      |
      | Channel purpose                  | Questions about the labs    |
    And I press "Save changes"
    # Making the room queues the task that adds members; on 4.5 that one only runs on the next pass.
    And I run all adhoc tasks
    And I run all adhoc tasks
    And I am on the "NET101" "Course" page
    Then I should see "Your Mattermost room is ready."
    And the Mattermost channel of course "NET101" should be called "NET101 Firewall basics" with member "student1"
    And I navigate to "Communication" in current page administration
    And the field "Channel purpose" matches value "Questions about the labs"

  Scenario: The connection check passes with working settings
    Given I log in as "admin"
    When I visit "/communication/provider/mattermost/check.php"
    Then I should see "Server answers at"
    And I should see "Token works, signed in as mmadmin"
    And I should see "Team \"moodle\" found"

  Scenario: The connection check names a wrong team
    Given the following config values are set as admin:
      | team | nosuchteam | communication_mattermost |
    And I log in as "admin"
    When I visit "/communication/provider/mattermost/check.php"
    Then I should see "No team named \"nosuchteam\""
    And I should not see "Team \"nosuchteam\" found"
