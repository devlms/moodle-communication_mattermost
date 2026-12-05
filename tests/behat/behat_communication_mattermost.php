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
 * Steps for the Mattermost provider, against the real test server.
 *
 * @package    communication_mattermost
 * @category   test
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for the Mattermost provider.
 */
class behat_communication_mattermost extends behat_base {
    /**
     * Point the plugin at the test server, or skip when there is none (fail when it is required).
     *
     * @Given /^a Mattermost test server is configured$/
     */
    public function a_mattermost_test_server_is_configured(): void {
        $missing = !defined('TEST_COMMUNICATION_MATTERMOST_URL') || !defined('TEST_COMMUNICATION_MATTERMOST_TOKENFILE')
            || !is_readable(TEST_COMMUNICATION_MATTERMOST_TOKENFILE);
        if ($missing) {
            if (defined('TEST_COMMUNICATION_MATTERMOST_REQUIRED') && TEST_COMMUNICATION_MATTERMOST_REQUIRED) {
                throw new ExpectationException('Mattermost test server required but not configured', $this->getSession());
            }
            throw new \Moodle\BehatExtension\Exception\SkippedException('No Mattermost test server configured.');
        }
        set_config('enablecommunicationsubsystem', 1);
        set_config('serverurl', TEST_COMMUNICATION_MATTERMOST_URL, 'communication_mattermost');
        set_config('accesstoken', trim(file_get_contents(TEST_COMMUNICATION_MATTERMOST_TOKENFILE)), 'communication_mattermost');
        set_config('team', defined('TEST_COMMUNICATION_MATTERMOST_TEAM') ? TEST_COMMUNICATION_MATTERMOST_TEAM : 'moodle',
            'communication_mattermost');
        $port = (string) parse_url(TEST_COMMUNICATION_MATTERMOST_URL, PHP_URL_PORT);
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', implode("\n", array_filter(['80', '443', $port])));
    }

    /**
     * Check the channel of a course in Mattermost itself.
     *
     * @Then /^the Mattermost channel of course "(?P<shortname>[^"]*)" should be called "(?P<name>[^"]*)" with member "(?P<username>[^"]*)"$/
     * @param string $shortname
     * @param string $name
     * @param string $username Mattermost username.
     */
    public function the_mattermost_channel_should_be(string $shortname, string $name, string $username): void {
        global $DB;
        $courseid = $DB->get_field('course', 'id', ['shortname' => $shortname], MUST_EXIST);
        $commid = $DB->get_field('communication', 'id', ['instanceid' => $courseid, 'component' => 'core_course',
            'instancetype' => 'coursecommunication'], MUST_EXIST);
        $channelid = $DB->get_field('communication_mattermost', 'channelid', ['commid' => $commid], MUST_EXIST);
        $channel = $this->mm('/api/v4/channels/' . $channelid);
        if (($channel['display_name'] ?? null) !== $name) {
            throw new ExpectationException('Channel is called "' . ($channel['display_name'] ?? '') . '"', $this->getSession());
        }
        $user = $this->mm('/api/v4/users/username/' . rawurlencode($username));
        $members = array_column($this->mm('/api/v4/channels/' . $channelid . '/members?per_page=200'), 'user_id');
        if (!in_array($user['id'] ?? '', $members, true)) {
            throw new ExpectationException($username . ' is not in the channel', $this->getSession());
        }
    }

    /**
     * GET from the test server.
     *
     * @param string $path
     * @return array
     */
    protected function mm(string $path): array {
        $curl = curl_init(rtrim(TEST_COMMUNICATION_MATTERMOST_URL, '/') . $path);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . trim(file_get_contents(TEST_COMMUNICATION_MATTERMOST_TOKENFILE))],
        ]);
        return json_decode((string) curl_exec($curl), true) ?? [];
    }
}
