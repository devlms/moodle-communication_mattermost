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

#[\PHPUnit\Framework\Attributes\CoversClass(\communication_mattermost\communication_feature::class)]
/**
 * Course channels in a real Mattermost server: made, named, filled, emptied and archived as Moodle changes.
 *
 * @package    communication_mattermost
 * @category   test
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \communication_mattermost\communication_feature
 */
final class communication_feature_test extends \advanced_testcase {
    use mattermost_test_helper;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->configure_mattermost();
    }

    /**
     * A course with a Mattermost room, after the room tasks ran.
     *
     * @param string $roomname
     * @param array $extra
     * @return \stdClass
     */
    private function course_with_room(string $roomname = 'Firewall basics', array $extra = []): \stdClass {
        $course = $this->getDataGenerator()->create_course(array_merge([
            'shortname' => 'NET' . random_string(4),
            'selectedcommunication' => 'communication_mattermost',
            'communicationroomname' => $roomname,
        ], $extra));
        $this->runAdhocTasks();
        return $course;
    }

    /**
     * The plugin's record of a course's channel.
     *
     * @param \stdClass $course
     * @return \stdClass
     */
    private function channel_record(\stdClass $course): \stdClass {
        global $DB;
        $communication = \core_communication\helper::load_by_course($course->id, \context_course::instance($course->id));
        $commid = $communication->get_processor()->get_id();
        return $DB->get_record('communication_mattermost', ['commid' => $commid], '*', MUST_EXIST);
    }

    /**
     * The course's communication api.
     *
     * @param \stdClass $course
     * @return \core_communication\api
     */
    private function communication(\stdClass $course): \core_communication\api {
        return \core_communication\helper::load_by_course($course->id, \context_course::instance($course->id));
    }

    public function test_is_configured(): void {
        $this->assertTrue(communication_feature::is_configured());
        set_config('team', '', 'communication_mattermost');
        $this->assertFalse(communication_feature::is_configured());
    }

    /**
     * A course room becomes a private channel in the team, with the room name and purpose, and a link to it.
     */
    public function test_course_room_is_a_private_channel(): void {
        $course = $this->course_with_room('Firewall basics', ['mattermostpurpose' => 'Questions about NET101']);
        $record = $this->channel_record($course);
        $this->assertNotEmpty($record->channelid);
        $this->assertMatchesRegularExpression('/^[a-z0-9-]{2,64}$/', $record->channelname);

        [$status, $channel] = $this->mm('GET', '/api/v4/channels/' . $record->channelid);
        $this->assertSame(200, $status);
        $this->assertSame('P', $channel['type']);
        $this->assertSame('Firewall basics', $channel['display_name']);
        $this->assertSame('Questions about NET101', $channel['purpose']);
        $this->assertSame($this->mm_team_id(), $channel['team_id']);

        $url = $this->communication($course)->get_communication_room_url();
        $this->assertSame(rtrim(TEST_COMMUNICATION_MATTERMOST_URL, '/') . '/' . get_config('communication_mattermost', 'team')
            . '/channels/' . $record->channelname, $url);
    }

    /**
     * Until the channel exists there is no link, so Moodle shows the room as pending.
     */
    public function test_no_link_before_the_channel_exists(): void {
        $course = $this->getDataGenerator()->create_course([
            'selectedcommunication' => 'communication_mattermost',
            'communicationroomname' => 'Pending',
        ]);
        $this->assertNull($this->communication($course)->get_communication_room_url());
    }

    /**
     * Enrolled users with a Mattermost account (matched by email, any case) join the team and the channel.
     */
    public function test_enrolled_users_join_by_email(): void {
        $email = $this->unique_email();
        $mmid = $this->mm_create_user($email);
        $user = $this->getDataGenerator()->create_user(['email' => strtoupper($email)]);
        $course = $this->course_with_room();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->runAdhocTasks();

        $record = $this->channel_record($course);
        $this->assertContains($mmid, $this->mm_channel_member_ids($record->channelid));
        [$status] = $this->mm('GET', '/api/v4/teams/' . $this->mm_team_id() . '/members/' . $mmid);
        $this->assertSame(200, $status, 'User was added to the team first');
        $processor = $this->communication($course)->get_processor();
        $this->assertContains((int) $user->id, array_map('intval', $processor->get_instance_userids(true)));
    }

    /**
     * Users without a Mattermost account are left waiting, not failed, and join once the account exists.
     */
    public function test_users_without_account_wait_then_join(): void {
        $email = $this->unique_email();
        $user = $this->getDataGenerator()->create_user(['email' => $email]);
        $course = $this->course_with_room();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->runAdhocTasks();

        $processor = $this->communication($course)->get_processor();
        $this->assertContains((int) $user->id, array_map('intval', $processor->get_instance_userids(false)), 'Still waiting');

        $mmid = $this->mm_create_user($email);
        (new task\add_waiting_members())->execute();

        $this->assertContains($mmid, $this->mm_channel_member_ids($this->channel_record($course)->channelid));
        $processor = $this->communication($course)->get_processor();
        $this->assertContains((int) $user->id, array_map('intval', $processor->get_instance_userids(true)));
    }

    /**
     * Unenrolled users leave the channel, even if they changed their Moodle email since joining.
     */
    public function test_unenrolled_users_leave_even_after_email_change(): void {
        global $DB;
        $email = $this->unique_email();
        $mmid = $this->mm_create_user($email);
        $user = $this->getDataGenerator()->create_user(['email' => $email]);
        $course = $this->course_with_room();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->runAdhocTasks();
        $channelid = $this->channel_record($course)->channelid;
        $this->assertContains($mmid, $this->mm_channel_member_ids($channelid));

        $DB->set_field('user', 'email', $this->unique_email(), ['id' => $user->id]);
        $enrol = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $enrol->unenrol_user($instance, $user->id);
        $this->runAdhocTasks();

        $this->assertNotContains($mmid, $this->mm_channel_member_ids($channelid));
    }

    /**
     * Renaming the room renames the channel.
     */
    public function test_room_rename_updates_channel(): void {
        $course = $this->course_with_room('Old name');
        $communication = $this->communication($course);
        $communication->update_room(communicationroomname: 'New name', instance: (object) ['mattermostpurpose' => 'New purpose']);
        $this->runAdhocTasks();

        [, $channel] = $this->mm('GET', '/api/v4/channels/' . $this->channel_record($course)->channelid);
        $this->assertSame('New name', $channel['display_name']);
        $this->assertSame('New purpose', $channel['purpose']);
    }

    /**
     * Deleting the course archives the channel; nothing is deleted for good, so the messages are kept.
     */
    public function test_course_delete_archives_channel(): void {
        global $DB;
        $course = $this->course_with_room();
        $record = $this->channel_record($course);
        delete_course($course, false);
        $this->runAdhocTasks();

        [$status, $channel] = $this->mm('GET', '/api/v4/channels/' . $record->channelid);
        $this->assertSame(200, $status, 'Channel still exists');
        $this->assertGreaterThan(0, $channel['delete_at'], 'and is archived');
        $this->assertFalse($DB->record_exists('communication_mattermost', ['id' => $record->id]));
    }

    /**
     * If the channel was archived in Mattermost, making the room again restores it instead of failing.
     */
    public function test_archived_channel_is_restored(): void {
        $course = $this->course_with_room();
        $record = $this->channel_record($course);
        $this->mm('DELETE', '/api/v4/channels/' . $record->channelid);

        $this->communication($course)->get_processor()->get_room_provider()->create_chat_room();

        [, $channel] = $this->mm('GET', '/api/v4/channels/' . $record->channelid);
        $this->assertSame(0, $channel['delete_at']);
    }

    /**
     * Long room names are cut to Mattermost's 64 characters instead of failing.
     */
    public function test_long_room_name_is_cut(): void {
        $course = $this->course_with_room(str_repeat('Network security fundamentals ', 5));
        [, $channel] = $this->mm('GET', '/api/v4/channels/' . $this->channel_record($course)->channelid);
        $this->assertLessThanOrEqual(64, \core_text::strlen($channel['display_name']));
        $this->assertStringStartsWith('Network security fundamentals', $channel['display_name']);
    }

    /**
     * Suspended users are not added.
     */
    public function test_suspended_users_are_not_added(): void {
        $email = $this->unique_email();
        $mmid = $this->mm_create_user($email);
        $user = $this->getDataGenerator()->create_user(['email' => $email, 'suspended' => 1]);
        $course = $this->course_with_room();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->runAdhocTasks();
        $this->assertNotContains($mmid, $this->mm_channel_member_ids($this->channel_record($course)->channelid));
    }
}
