<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Strings for component communication_mattermost, language 'en'.
 *
 * @package    communication_mattermost
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['accesstoken'] = 'Access token';
$string['accesstoken_desc'] = 'A personal access token or bot token of a Mattermost system admin. It needs to add people to the team and make private channels.';
$string['addwaitingmembers'] = 'Add people who now have a Mattermost account to their channels';
$string['check'] = 'Check the Mattermost connection';
$string['check_blocked'] = 'Moodle blocked the request to {$a}. Allow this host and port in Site administration > General > Security > HTTP security.';
$string['check_failed'] = 'Mattermost did not answer: {$a}';
$string['check_notconfigured'] = 'Fill in the server address, access token and team first.';
$string['check_off'] = 'Communication providers are turned off. Turn on "Enable communication providers" in Site administration > Development > Experimental settings.';
$string['check_server'] = 'Server answers at {$a}';
$string['check_team'] = 'Team "{$a}" found';
$string['check_teammissing'] = 'No team named "{$a}". Use the team name from its address, such as "school" in https://chat.example.edu/school.';
$string['check_token'] = 'Token works, signed in as {$a}';
$string['check_tokenbad'] = 'The access token was refused.';
$string['check_tokennotadmin'] = 'The token belongs to {$a}, who is not a system admin, so people cannot be added to the team.';
$string['checklink'] = 'Check the connection';
$string['error'] = 'Mattermost request failed ({$a->status}): {$a->message}';
$string['pluginname'] = 'Mattermost';
$string['privacy:metadata:communication_mattermost_user'] = 'The Mattermost account found for a Moodle user, kept so they can be removed from channels after changing their email.';
$string['privacy:metadata:communication_mattermost_user:mattermostid'] = 'The Mattermost user id.';
$string['privacy:metadata:communication_mattermost_user:userid'] = 'The Moodle user.';
$string['privacy:metadata:mattermost'] = 'To add people to course channels, their email is sent to the Mattermost server to find their account.';
$string['privacy:metadata:mattermost:email'] = 'The email address, to find the matching Mattermost account.';
$string['purpose'] = 'Channel purpose';
$string['purpose_help'] = 'A short line shown under the channel name in Mattermost.';
$string['serverurl'] = 'Server address';
$string['serverurl_desc'] = 'The address people use to open Mattermost, such as https://chat.example.edu.';
$string['settingsintro'] = 'Courses can get a private Mattermost channel. People are matched to Mattermost accounts by email; nobody gets a new Mattermost account. People without one are added within an hour of making one.';
$string['team'] = 'Team';
$string['team_desc'] = 'The team the channels are made in, as it appears in its address: "school" in https://chat.example.edu/school.';
