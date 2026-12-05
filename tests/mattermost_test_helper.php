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

namespace communication_mattermost;

/**
 * Connects tests to a real Mattermost server named in config.php, and looks at it directly.
 *
 * config.php: TEST_COMMUNICATION_MATTERMOST_URL (as Moodle reaches it), TEST_COMMUNICATION_MATTERMOST_TOKENFILE
 * (a file holding an admin access token), TEST_COMMUNICATION_MATTERMOST_TEAM, and optionally
 * TEST_COMMUNICATION_MATTERMOST_REQUIRED (fail instead of skip when the server is missing).
 *
 * @package    communication_mattermost
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait mattermost_test_helper {
    /**
     * Configure the plugin for the test server, or skip (fail when the server is required).
     */
    protected function configure_mattermost(): void {
        $missing = !defined('TEST_COMMUNICATION_MATTERMOST_URL') || !defined('TEST_COMMUNICATION_MATTERMOST_TOKENFILE')
            || !is_readable(TEST_COMMUNICATION_MATTERMOST_TOKENFILE);
        if ($missing) {
            if (defined('TEST_COMMUNICATION_MATTERMOST_REQUIRED') && TEST_COMMUNICATION_MATTERMOST_REQUIRED) {
                $this->fail('TEST_COMMUNICATION_MATTERMOST_REQUIRED is set but the server or token file is not configured.');
            }
            $this->markTestSkipped('No Mattermost test server configured.');
        }
        set_config('enablecommunicationsubsystem', 1);
        set_config('serverurl', TEST_COMMUNICATION_MATTERMOST_URL, 'communication_mattermost');
        set_config('accesstoken', self::mattermost_token(), 'communication_mattermost');
        set_config(
            'team',
            defined('TEST_COMMUNICATION_MATTERMOST_TEAM') ? TEST_COMMUNICATION_MATTERMOST_TEAM : 'moodle',
            'communication_mattermost'
        );
        // The test server runs on a private address and port 8065, which Moodle blocks by default.
        $port = parse_url(TEST_COMMUNICATION_MATTERMOST_URL, PHP_URL_PORT);
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', implode("\n", array_filter(['80', '443', (string) $port])));
    }

    /**
     * The access token, read from the token file.
     *
     * @return string
     */
    protected static function mattermost_token(): string {
        return trim((string) file_get_contents(TEST_COMMUNICATION_MATTERMOST_TOKENFILE));
    }

    /**
     * Call the Mattermost API directly, without the plugin's client.
     *
     * @param string $method
     * @param string $path Starting with /api/v4/.
     * @param array|null $body
     * @return array [status, decoded body]
     */
    protected function mm(string $method, string $path, ?array $body = null): array {
        $curl = curl_init(rtrim(TEST_COMMUNICATION_MATTERMOST_URL, '/') . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . self::mattermost_token(), 'Content-Type: application/json'],
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        return [$status, json_decode((string) $response, true)];
    }

    /**
     * The test team's id.
     *
     * @return string
     */
    protected function mm_team_id(): string {
        [, $team] = $this->mm('GET', '/api/v4/teams/name/' . get_config('communication_mattermost', 'team'));
        return $team['id'];
    }

    /**
     * Make a Mattermost account with this email, and return its id.
     *
     * @param string $email
     * @return string
     */
    protected function mm_create_user(string $email): string {
        [$status, $user] = $this->mm('POST', '/api/v4/users', [
            'email' => $email,
            'username' => 'u' . substr(sha1($email . random_string(8)), 0, 12),
            'password' => 'Pw-' . random_string(16) . '-1',
        ]);
        $this->assertSame(201, $status, 'Mattermost account created');
        return $user['id'];
    }

    /**
     * Mattermost user id for an email.
     *
     * @param string $email
     * @return string|null
     */
    protected function mm_user_id(string $email): ?string {
        [$status, $user] = $this->mm('GET', '/api/v4/users/email/' . rawurlencode($email));
        return $status === 200 ? $user['id'] : null;
    }

    /**
     * User ids of everyone in a channel.
     *
     * @param string $channelid
     * @return string[]
     */
    protected function mm_channel_member_ids(string $channelid): array {
        [, $members] = $this->mm('GET', '/api/v4/channels/' . $channelid . '/members?per_page=200');
        return array_column($members ?? [], 'user_id');
    }

    /**
     * A unique email for a user made by this test.
     *
     * @return string
     */
    protected function unique_email(): string {
        return 'mm' . strtolower(random_string(10)) . '@example.com';
    }
}
