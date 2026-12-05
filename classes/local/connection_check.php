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

/**
 * Checks the settings against the server, step by step, and says what to fix.
 *
 * @package    communication_mattermost
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection_check {
    /**
     * Run the checks. Stops at the first failure, since later checks depend on it.
     *
     * @param client|null $client Defaults to the configured one.
     * @return array[] Each ['ok' => bool, 'message' => string].
     */
    public static function run(?client $client = null): array {
        $results = [];
        if (!\core_communication\api::is_available()) {
            $results[] = ['ok' => false, 'message' => get_string('check_off', 'communication_mattermost')];
        }
        $config = get_config('communication_mattermost');
        $client = $client ?? client::from_config();
        if ($client === null || empty($config->team)) {
            $results[] = ['ok' => false, 'message' => get_string('check_notconfigured', 'communication_mattermost')];
            return $results;
        }
        try {
            $client->ping();
            $results[] = ['ok' => true, 'message' => get_string('check_server', 'communication_mattermost', $config->serverurl)];
        } catch (api_exception $e) {
            $results[] = ['ok' => false, 'message' => self::no_answer($e, (string) $config->serverurl)];
            return $results;
        }
        try {
            $me = $client->me();
        } catch (api_exception $e) {
            $results[] = ['ok' => false, 'message' => $e->status === 401
                ? get_string('check_tokenbad', 'communication_mattermost') : self::no_answer($e, (string) $config->serverurl)];
            return $results;
        }
        $username = (string) ($me['username'] ?? '');
        if (!in_array('system_admin', explode(' ', (string) ($me['roles'] ?? '')), true)) {
            $results[] = ['ok' => false, 'message' => get_string('check_tokennotadmin', 'communication_mattermost', $username)];
            return $results;
        }
        $results[] = ['ok' => true, 'message' => get_string('check_token', 'communication_mattermost', $username)];
        if (!$client->team($config->team)) {
            $results[] = ['ok' => false, 'message' => get_string('check_teammissing', 'communication_mattermost', $config->team)];
            return $results;
        }
        $results[] = ['ok' => true, 'message' => get_string('check_team', 'communication_mattermost', $config->team)];
        return $results;
    }

    /**
     * Why a request got no usable answer.
     *
     * @param api_exception $e
     * @param string $serverurl
     * @return string
     */
    protected static function no_answer(api_exception $e, string $serverurl): string {
        if ($e->status === 0 && stripos($e->detail, 'blocked') !== false) {
            $host = parse_url($serverurl, PHP_URL_HOST) . (parse_url($serverurl, PHP_URL_PORT) ? ':' . parse_url(
                $serverurl,
                PHP_URL_PORT
            ) : '');
            return get_string('check_blocked', 'communication_mattermost', $host);
        }
        return get_string('check_failed', 'communication_mattermost', $e->status ? $e->status . ' ' . $e->detail : $e->detail);
    }
}
