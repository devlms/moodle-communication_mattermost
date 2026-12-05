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
 * Check the Mattermost connection.
 *
 * @package    communication_mattermost
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('communicationmattermostcheck');

$results = \communication_mattermost\local\connection_check::run();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('check', 'communication_mattermost'));
echo $OUTPUT->render_from_template('communication_mattermost/check', [
    'results' => array_map(fn($r) => [
        'ok' => $r['ok'],
        'message' => $r['message'],
        'icon' => $OUTPUT->pix_icon($r['ok'] ? 'i/valid' : 'i/invalid', ''),
    ], $results),
    'settingsurl' => (new moodle_url('/admin/settings.php', ['section' => 'communication_mattermost']))->out(false),
    'settingslabel' => get_string('settings'),
]);
echo $OUTPUT->footer();
