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

use communication_mattermost\local\client;
use core_communication\processor;

/**
 * A private Mattermost channel for a course (or group), filled with the enrolled people who have a Mattermost account.
 *
 * People are matched by email. No Mattermost accounts are made: people without one wait, and the hourly
 * add_waiting_members task adds them once the account exists. Deleting the room archives the channel.
 *
 * @package    communication_mattermost
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class communication_feature implements
    \core_communication\communication_provider,
    \core_communication\form_provider,
    \core_communication\room_chat_provider,
    \core_communication\room_user_provider,
    \core_communication\synchronise_provider,
    \core_communication\user_provider
{
    /** @var string Channel records. */
    public const TABLE = 'communication_mattermost';

    /** @var string Mattermost account ids found for Moodle users. */
    public const USER_TABLE = 'communication_mattermost_user';

    /** @var int Mattermost's limit for display names. */
    public const MAX_DISPLAY_NAME = 64;

    /** @var int Mattermost's limit for channel purposes. */
    public const MAX_PURPOSE = 250;

    /** @var client|null */
    protected ?client $client = null;

    /** @var string|null Team id, looked up once. */
    protected ?string $teamid = null;

    /**
     * Load the provider for a communication instance.
     *
     * @param processor $communication
     * @return self
     */
    public static function load_for_instance(processor $communication): self {
        return new self($communication);
    }

    /**
     * Constructor.
     *
     * @param processor $processor
     */
    private function __construct(
        /** @var processor The communication instance. */
        private processor $processor,
    ) {
    }

    /**
     * Whether the server address, token and team are set.
     *
     * @return bool
     */
    public static function is_configured(): bool {
        $config = get_config('communication_mattermost');
        return !empty($config->serverurl) && !empty($config->accesstoken) && !empty($config->team);
    }

    /**
     * The API client.
     *
     * @return client
     */
    protected function client(): client {
        if ($this->client === null) {
            $client = client::from_config();
            if ($client === null) {
                throw new \moodle_exception('check_notconfigured', 'communication_mattermost');
            }
            $this->client = $client;
        }
        return $this->client;
    }

    /**
     * This instance's channel record, if any.
     *
     * @return \stdClass|null
     */
    protected function record(): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['commid' => $this->processor->get_id()]) ?: null;
    }

    /**
     * The record, made now if missing, with a channel name chosen before the channel exists, so a retry finds it.
     *
     * @return \stdClass
     */
    protected function ensure_record(): \stdClass {
        global $DB;
        $record = $this->record();
        if ($record) {
            return $record;
        }
        $record = (object) [
            'commid' => $this->processor->get_id(),
            'team' => (string) get_config('communication_mattermost', 'team'),
            'channelname' => 'moodle-' . $this->processor->get_id() . '-' . strtolower(random_string(8)),
            'channelid' => null,
            'purpose' => null,
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);
        return $record;
    }

    /**
     * The id of the team in the record.
     *
     * @param \stdClass $record
     * @return string
     */
    protected function team_id(\stdClass $record): string {
        if ($this->teamid === null) {
            $team = $this->client()->team($record->team);
            if (!$team) {
                throw new \moodle_exception('check_teammissing', 'communication_mattermost', '', $record->team);
            }
            $this->teamid = $team['id'];
        }
        return $this->teamid;
    }

    /**
     * The channel's display name: the room name, cut to Mattermost's limit.
     *
     * @return string
     */
    protected function display_name(): string {
        $name = trim((string) $this->processor->get_room_name());
        return \core_text::substr(
            $name === '' ? get_string('pluginname', 'communication_mattermost') : $name,
            0,
            self::MAX_DISPLAY_NAME
        );
    }

    /**
     * Make the channel, or find and restore the one made earlier.
     *
     * @return bool
     */
    public function create_chat_room(): bool {
        global $DB;
        $record = $this->ensure_record();
        $client = $this->client();
        $channel = $record->channelid ? $client->channel($record->channelid) : null;
        if (!$channel) {
            $teamid = $this->team_id($record);
            $channel = $client->channel_by_name($teamid, $record->channelname)
                ?? $client->create_private_channel(
                    $teamid,
                    $record->channelname,
                    $this->display_name(),
                    \core_text::substr((string) $record->purpose, 0, self::MAX_PURPOSE)
                );
            $record->channelid = $channel['id'];
            $DB->set_field(self::TABLE, 'channelid', $record->channelid, ['id' => $record->id]);
        }
        if (!empty($channel['delete_at'])) {
            $client->restore_channel($record->channelid);
        }
        $client->patch_channel(
            $record->channelid,
            $this->display_name(),
            \core_text::substr((string) $record->purpose, 0, self::MAX_PURPOSE)
        );
        return true;
    }

    /**
     * Rename the channel and set its purpose.
     *
     * @return bool
     */
    public function update_chat_room(): bool {
        return $this->create_chat_room();
    }

    /**
     * Archive the channel and forget it. Mattermost keeps the channel and its messages.
     *
     * @return bool
     */
    public function delete_chat_room(): bool {
        global $DB;
        $record = $this->record();
        if ($record) {
            if ($record->channelid) {
                $this->client()->archive_channel($record->channelid);
            }
            $DB->delete_records(self::TABLE, ['id' => $record->id]);
        }
        return true;
    }

    /**
     * The channel's address, once it exists.
     *
     * @return string|null
     */
    public function get_chat_room_url(): ?string {
        $record = $this->record();
        if (!$record || !$record->channelid) {
            return null;
        }
        return rtrim((string) get_config('communication_mattermost', 'serverurl'), '/') . '/' . rawurlencode($record->team)
            . '/channels/' . rawurlencode($record->channelname);
    }

    /**
     * The Mattermost account for a Moodle user: the one found before, else the one with the same email.
     *
     * @param \stdClass $user
     * @return string|null Mattermost user id.
     */
    protected function mattermost_id(\stdClass $user): ?string {
        global $DB;
        $known = $DB->get_field(self::USER_TABLE, 'mattermostid', ['userid' => $user->id]);
        if ($known) {
            return $known;
        }
        if (empty($user->email) || !validate_email($user->email)) {
            return null;
        }
        $found = $this->client()->user_by_email($user->email);
        if (!$found || !empty($found['delete_at'])) {
            return null;
        }
        $DB->insert_record(self::USER_TABLE, (object) ['userid' => $user->id, 'mattermostid' => $found['id']]);
        return $found['id'];
    }

    /**
     * Add people to the team and the channel. People without a Mattermost account stay waiting.
     *
     * @param array $userids
     */
    public function add_members_to_room(array $userids): void {
        $record = $this->record();
        if (!$record || !$record->channelid) {
            return;
        }
        $client = $this->client();
        $teamid = $this->team_id($record);
        $added = [];
        foreach ($userids as $userid) {
            $user = \core_user::get_user($userid);
            if (!$user || $user->deleted || $user->suspended) {
                continue;
            }
            $mattermostid = $this->mattermost_id($user);
            if ($mattermostid === null) {
                continue;
            }
            $client->add_team_member($teamid, $mattermostid);
            $client->add_channel_member($record->channelid, $mattermostid);
            $added[] = $userid;
        }
        $this->processor->mark_users_as_synced($added);
    }

    /**
     * Membership changes (roles) are not passed on: everyone is a plain channel member.
     *
     * @param array $userids
     */
    public function update_room_membership(array $userids): void {
        $this->add_members_to_room($userids);
    }

    /**
     * Remove people from the channel. They stay in the team.
     *
     * @param array $userids
     */
    public function remove_members_from_room(array $userids): void {
        global $DB;
        $record = $this->record();
        if ($record && $record->channelid) {
            foreach ($userids as $userid) {
                $mattermostid = $DB->get_field(self::USER_TABLE, 'mattermostid', ['userid' => $userid]);
                if (!$mattermostid) {
                    $user = \core_user::get_user($userid);
                    $mattermostid = $user ? $this->mattermost_id($user) : null;
                }
                if ($mattermostid) {
                    $this->client()->remove_channel_member($record->channelid, $mattermostid);
                }
            }
        }
        $this->processor->delete_instance_user_mapping($userids);
    }

    /**
     * No accounts are made in Mattermost: this only adds people who already have one.
     *
     * @param array $userids
     */
    public function create_members(array $userids): void {
        $this->add_members_to_room($userids);
    }

    /**
     * Add everyone still waiting.
     */
    public function synchronise_room_members(): void {
        $this->add_members_to_room($this->processor->get_instance_userids(false, false));
    }

    /**
     * Keep the channel purpose from the form.
     *
     * @param \stdClass $instance
     */
    public function save_form_data(\stdClass $instance): void {
        global $DB;
        if (!property_exists($instance, 'mattermostpurpose')) {
            return;
        }
        $record = $this->ensure_record();
        $DB->set_field(self::TABLE, 'purpose', \core_text::substr(
            trim((string) $instance->mattermostpurpose),
            0,
            self::MAX_PURPOSE
        ), ['id' => $record->id]);
    }

    /**
     * Put the channel purpose in the form.
     *
     * @param \stdClass $instance
     */
    public function set_form_data(\stdClass $instance): void {
        $record = $this->record();
        if ($record) {
            $instance->mattermostpurpose = $record->purpose;
        }
    }

    /**
     * Add the channel purpose field.
     *
     * @param \MoodleQuickForm $mform
     */
    public static function set_form_definition(\MoodleQuickForm $mform): void {
        $mform->insertElementBefore(
            $mform->createElement(
                'text',
                'mattermostpurpose',
                get_string('purpose', 'communication_mattermost'),
                ['maxlength' => self::MAX_PURPOSE, 'size' => 40]
            ),
            'addcommunicationoptionshere'
        );
        $mform->addHelpButton('mattermostpurpose', 'purpose', 'communication_mattermost');
        $mform->setType('mattermostpurpose', PARAM_TEXT);
    }
}
