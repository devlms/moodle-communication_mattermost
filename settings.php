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
 * Settings for the Mattermost communication provider.
 *
 * @package    communication_mattermost
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $checkurl = new moodle_url('/communication/provider/mattermost/check.php');
    $settings->add(new admin_setting_heading(
        'communication_mattermost/intro',
        '',
        new lang_string('settingsintro', 'communication_mattermost') . ' ' .
        html_writer::link($checkurl, get_string('checklink', 'communication_mattermost'))
    ));
    $settings->add(new admin_setting_configtext(
        'communication_mattermost/serverurl',
        new lang_string('serverurl', 'communication_mattermost'),
        new lang_string('serverurl_desc', 'communication_mattermost'),
        '',
        PARAM_URL,
        50
    ));
    $settings->add(new admin_setting_configtext(
        'communication_mattermost/team',
        new lang_string('team', 'communication_mattermost'),
        new lang_string('team_desc', 'communication_mattermost'),
        '',
        PARAM_ALPHANUMEXT,
        30
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        'communication_mattermost/accesstoken',
        new lang_string('accesstoken', 'communication_mattermost'),
        new lang_string('accesstoken_desc', 'communication_mattermost'),
        ''
    ));
    $ADMIN->add($parentnodename, new admin_externalpage(
        'communicationmattermostcheck',
        new lang_string('check', 'communication_mattermost'),
        $checkurl,
        'moodle/site:config',
        true
    ));
}
