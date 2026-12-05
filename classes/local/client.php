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

namespace communication_mattermost\local;

use GuzzleHttp\Exception\GuzzleException;

/**
 * The few Mattermost REST API v4 calls the provider needs, through Moodle's HTTP client (so proxy and
 * HTTP security settings apply). Checked against Mattermost 12.1.
 *
 * @package    communication_mattermost
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** @var \core\http_client */
    protected \core\http_client $http;

    /**
     * Constructor.
     *
     * @param string $serverurl Base address, such as https://chat.example.edu.
     * @param string $token Access token.
     * @param \core\http_client|null $http
     */
    public function __construct(
        /** @var string Base address without a trailing slash. */
        protected string $serverurl,
        /** @var string Access token. */
        protected string $token,
        ?\core\http_client $http = null,
    ) {
        $this->serverurl = rtrim($serverurl, '/');
        $this->http = $http ?? new \core\http_client([
            'connect_timeout' => 5,
            'timeout' => 20,
            'http_errors' => false,
        ]);
    }

    /**
     * A client from the plugin settings, or null when they are incomplete.
     *
     * @return self|null
     */
    public static function from_config(): ?self {
        $config = get_config('communication_mattermost');
        if (empty($config->serverurl) || empty($config->accesstoken)) {
            return null;
        }
        return new self($config->serverurl, $config->accesstoken);
    }

    /**
     * Send a request.
     *
     * @param string $method
     * @param string $path Path after /api/v4.
     * @param array|null $body JSON body.
     * @param bool $notfoundisnull Return null for 404 instead of failing.
     * @return array|null Decoded JSON.
     * @throws api_exception
     */
    protected function request(string $method, string $path, ?array $body = null, bool $notfoundisnull = false): ?array {
        $options = ['headers' => ['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json']];
        if ($body !== null) {
            $options['json'] = $body;
        }
        try {
            $response = $this->http->request($method, $this->serverurl . '/api/v4' . $path, $options);
        } catch (GuzzleException $e) {
            throw new api_exception(0, $e->getMessage(), $e);
        }
        $status = $response->getStatusCode();
        $data = json_decode((string) $response->getBody(), true);
        if ($status === 404 && $notfoundisnull) {
            return null;
        }
        if ($status < 200 || $status >= 300) {
            $message = is_array($data) && isset($data['message']) ? (string) $data['message'] : $response->getReasonPhrase();
            throw new api_exception($status, $message);
        }
        return is_array($data) ? $data : [];
    }

    /**
     * Whether the server answers.
     *
     * @return bool
     */
    public function ping(): bool {
        $data = $this->request('GET', '/system/ping');
        return ($data['status'] ?? '') === 'OK';
    }

    /**
     * The account the token belongs to.
     *
     * @return array
     */
    public function me(): array {
        return $this->request('GET', '/users/me');
    }

    /**
     * A team by name.
     *
     * @param string $name
     * @return array|null
     */
    public function team(string $name): ?array {
        return $this->request('GET', '/teams/name/' . rawurlencode($name), null, true);
    }

    /**
     * A user by email (Mattermost ignores case).
     *
     * @param string $email
     * @return array|null
     */
    public function user_by_email(string $email): ?array {
        return $this->request('GET', '/users/email/' . rawurlencode($email), null, true);
    }

    /**
     * A user by id.
     *
     * @param string $id
     * @return array|null
     */
    public function user(string $id): ?array {
        return $this->request('GET', '/users/' . rawurlencode($id), null, true);
    }

    /**
     * Add a user to a team. Adding someone already in it is fine.
     *
     * @param string $teamid
     * @param string $userid
     */
    public function add_team_member(string $teamid, string $userid): void {
        $this->request('POST', '/teams/' . rawurlencode($teamid) . '/members', ['team_id' => $teamid, 'user_id' => $userid]);
    }

    /**
     * A channel by id, archived ones included (delete_at > 0).
     *
     * @param string $id
     * @return array|null
     */
    public function channel(string $id): ?array {
        return $this->request('GET', '/channels/' . rawurlencode($id), null, true);
    }

    /**
     * A channel by its name in a team, archived ones included.
     *
     * @param string $teamid
     * @param string $name
     * @return array|null
     */
    public function channel_by_name(string $teamid, string $name): ?array {
        return $this->request('GET', '/teams/' . rawurlencode($teamid) . '/channels/name/' . rawurlencode($name)
            . '?include_deleted=true', null, true);
    }

    /**
     * Make a private channel.
     *
     * @param string $teamid
     * @param string $name Lowercase letters, digits and hyphens.
     * @param string $displayname At most 64 characters.
     * @param string $purpose At most 250 characters.
     * @return array
     */
    public function create_private_channel(string $teamid, string $name, string $displayname, string $purpose): array {
        return $this->request('POST', '/channels', [
            'team_id' => $teamid,
            'name' => $name,
            'display_name' => $displayname,
            'purpose' => $purpose,
            'type' => 'P',
        ]);
    }

    /**
     * Change a channel's display name and purpose.
     *
     * @param string $id
     * @param string $displayname
     * @param string $purpose
     */
    public function patch_channel(string $id, string $displayname, string $purpose): void {
        $this->request('PUT', '/channels/' . rawurlencode($id) . '/patch', [
            'display_name' => $displayname,
            'purpose' => $purpose,
        ]);
    }

    /**
     * Archive a channel (Mattermost keeps it and its messages). Already gone is fine.
     *
     * @param string $id
     */
    public function archive_channel(string $id): void {
        $this->request('DELETE', '/channels/' . rawurlencode($id), null, true);
    }

    /**
     * Bring an archived channel back.
     *
     * @param string $id
     */
    public function restore_channel(string $id): void {
        $this->request('POST', '/channels/' . rawurlencode($id) . '/restore');
    }

    /**
     * Add a user to a channel. They must be in the team already. Adding someone already in it is fine.
     *
     * @param string $channelid
     * @param string $userid
     */
    public function add_channel_member(string $channelid, string $userid): void {
        $this->request('POST', '/channels/' . rawurlencode($channelid) . '/members', ['user_id' => $userid]);
    }

    /**
     * Remove a user from a channel. Someone who already left is fine.
     *
     * @param string $channelid
     * @param string $userid
     */
    public function remove_channel_member(string $channelid, string $userid): void {
        $this->request('DELETE', '/channels/' . rawurlencode($channelid) . '/members/' . rawurlencode($userid), null, true);
    }
}
