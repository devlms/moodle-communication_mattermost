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

namespace communication_mattermost\task;

use core_communication\processor;

/**
 * Adds people who were waiting for a Mattermost account to their channels. Core only syncs weekly.
 *
 * @package    communication_mattermost
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_waiting_members extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('addwaitingmembers', 'communication_mattermost');
    }

    /**
     * Run.
     */
    public function execute() {
        global $DB;
        if (!\core_communication\api::is_available() || !\communication_mattermost\communication_feature::is_configured()) {
            return;
        }
        $sql = "SELECT DISTINCT c.id
                  FROM {communication} c
                  JOIN {communication_user} cu ON cu.commid = c.id AND cu.synced = 0 AND cu.deleted = 0
                 WHERE c.provider = :provider AND c.active = :active";
        $ids = $DB->get_fieldset_sql($sql, ['provider' => 'communication_mattermost', 'active' => processor::PROVIDER_ACTIVE]);
        foreach ($ids as $id) {
            $communication = processor::load_by_id((int) $id);
            if (!$communication) {
                continue;
            }
            try {
                $communication->get_sync_provider()->synchronise_room_members();
            } catch (\moodle_exception $e) {
                mtrace('Mattermost channel for communication ' . $id . ': ' . $e->getMessage());
            }
        }
    }
}
