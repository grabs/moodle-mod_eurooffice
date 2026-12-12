// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Load the document version history and restore versions via html fragments.
 *
 * @module    mod_eurooffice/historyloader
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import fragment from 'core/fragment';
import notification from 'core/notification';

/**
 * Get the version history data for the document in the given context.
 *
 * @param {Integer} contextid The context id of the module instance
 * @returns {Promise<object>} The history data ({currentVersion, history}) for refreshHistory
 */
export const getHistory = (contextid) => {
    const serviceparams = {
        contextid: contextid
    };
    var fragmentpromise = fragment.loadFragment('mod_eurooffice', 'get_history', contextid, serviceparams);
    return fragmentpromise.then(function(historydata) {
        return JSON.parse(historydata);
    }).fail(notification.exception);
};

/**
 * Restore a version of the document as the current document.
 *
 * @param {Integer} contextid The context id of the module instance
 * @param {Integer} version The version number to restore
 * @returns {Promise<object>} The updated history data ({currentVersion, history}) for refreshHistory
 */
export const restoreVersion = (contextid, version) => {
    const serviceparams = {
        contextid: contextid,
        version: version
    };
    var fragmentpromise = fragment.loadFragment('mod_eurooffice', 'restore_version', contextid, serviceparams);
    return fragmentpromise.then(function(historydata) {
        return JSON.parse(historydata);
    }).fail(notification.exception);
};
