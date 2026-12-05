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

namespace communication_mattermost\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy: emails go to Mattermost to find accounts; the account id found is kept per user.
 *
 * @package    communication_mattermost
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider
{
    /**
     * What is stored and sent.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('communication_mattermost_user', [
            'userid' => 'privacy:metadata:communication_mattermost_user:userid',
            'mattermostid' => 'privacy:metadata:communication_mattermost_user:mattermostid',
        ], 'privacy:metadata:communication_mattermost_user');
        $collection->add_external_location_link('mattermost', [
            'email' => 'privacy:metadata:mattermost:email',
        ], 'privacy:metadata:mattermost');
        return $collection;
    }

    /**
     * The user context holds the data.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT ctx.id FROM {context} ctx
                                      JOIN {communication_mattermost_user} m ON m.userid = ctx.instanceid
                                     WHERE ctx.contextlevel = :level AND m.userid = :userid",
            ['level' => CONTEXT_USER, 'userid' => $userid]
        );
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_USER) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {communication_mattermost_user} WHERE userid = :userid',
                ['userid' => $context->instanceid]
            );
        }
    }

    /**
     * Export the Mattermost account id.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_USER || $context->instanceid != $contextlist->get_user()->id) {
                continue;
            }
            $id = $DB->get_field('communication_mattermost_user', 'mattermostid', ['userid' => $context->instanceid]);
            if ($id) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'communication_mattermost')],
                    (object) ['mattermostid' => $id]
                );
            }
        }
    }

    /**
     * Delete for everyone in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context->contextlevel == CONTEXT_USER) {
            $DB->delete_records('communication_mattermost_user', ['userid' => $context->instanceid]);
        }
    }

    /**
     * Delete for one user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_USER && $context->instanceid == $contextlist->get_user()->id) {
                $DB->delete_records('communication_mattermost_user', ['userid' => $context->instanceid]);
            }
        }
    }

    /**
     * Delete for users in a context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_USER && in_array($context->instanceid, $userlist->get_userids())) {
            $DB->delete_records('communication_mattermost_user', ['userid' => $context->instanceid]);
        }
    }
}
