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
 * A Mattermost request that failed. Status 0 means no answer (network, timeout, or blocked by Moodle's HTTP security).
 *
 * @package    communication_mattermost
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_exception extends \moodle_exception {
    /**
     * Constructor.
     *
     * @param int $status HTTP status, or 0.
     * @param string $detail What Mattermost or the HTTP client said.
     * @param \Throwable|null $previous
     */
    public function __construct(
        /** @var int HTTP status, or 0 when there was no answer. */
        public readonly int $status,
        /** @var string What Mattermost or the HTTP client said. */
        public readonly string $detail,
        ?\Throwable $previous = null,
    ) {
        parent::__construct('error', 'communication_mattermost', '', (object) ['status' => $status, 'message' => $detail]);
        if ($previous) {
            $this->debuginfo = get_class($previous);
        }
    }
}
