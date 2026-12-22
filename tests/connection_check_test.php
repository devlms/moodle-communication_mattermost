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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/mattermost_test_helper.php');

use communication_mattermost\local\connection_check;

#[\PHPUnit\Framework\Attributes\CoversClass(\communication_mattermost\local\connection_check::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\communication_mattermost\local\client::class)]
/**
 * The connection check names the first thing to fix.
 *
 * @package    communication_mattermost
 * @category   test
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \communication_mattermost\local\connection_check
 * @covers     \communication_mattermost\local\client
 */
final class connection_check_test extends \advanced_testcase {
    use mattermost_test_helper;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->configure_mattermost();
    }

    /**
     * Messages of the results, and whether all passed.
     *
     * @return array [messages, all ok]
     */
    private function run_check(): array {
        $results = connection_check::run();
        return [array_column($results, 'message'), !in_array(false, array_column($results, 'ok'), true)];
    }

    public function test_working_setup_passes(): void {
        [$messages, $ok] = $this->run_check();
        $this->assertTrue($ok, implode("\n", $messages));
        $this->assertCount(3, $messages);
        $this->assertStringContainsString('signed in as', $messages[1]);
    }

    public function test_bad_token(): void {
        set_config('accesstoken', 'wrongtoken000000000000000', 'communication_mattermost');
        [$messages, $ok] = $this->run_check();
        $this->assertFalse($ok);
        $this->assertSame(get_string('check_tokenbad', 'communication_mattermost'), end($messages));
    }

    public function test_missing_team(): void {
        set_config('team', 'no-such-team', 'communication_mattermost');
        [$messages, $ok] = $this->run_check();
        $this->assertFalse($ok);
        $this->assertStringContainsString('No team named "no-such-team"', end($messages));
    }

    public function test_blocked_by_http_security(): void {
        set_config('curlsecurityallowedport', "80\n443");
        [$messages, $ok] = $this->run_check();
        $this->assertDebuggingCalled(); // Core reports every blocked URL.
        $this->assertFalse($ok);
        $this->assertStringContainsString('Moodle blocked the request', end($messages));
    }

    public function test_feature_off_is_reported(): void {
        set_config('enablecommunicationsubsystem', 0);
        [$messages, $ok] = $this->run_check();
        $this->assertFalse($ok);
        $this->assertSame(get_string('check_off', 'communication_mattermost'), $messages[0]);
    }

    public function test_not_configured(): void {
        set_config('serverurl', '', 'communication_mattermost');
        [$messages] = $this->run_check();
        $this->assertSame([get_string('check_notconfigured', 'communication_mattermost')], $messages);
    }
}
