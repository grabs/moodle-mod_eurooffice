<?php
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

namespace mod_eurooffice\api;

use mod_eurooffice\crypt;
use mod_eurooffice\util;

/**
 * History class to handle the document version history.
 *
 * Every time a document is saved, the new content is stored as a new version
 * in the "versions" filearea and registered in the eurooffice_version table.
 * Versions are bound to the eurooffice instance id (mod_eurooffice.id),
 * so they can be deleted together with the activity instance.
 * Any version can later be restored as the current document.
 *
 * @package   mod_eurooffice
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history {
    /** @var \context The context of the eurooffice instance */
    protected $context;

    /**
     * Constructor
     *
     * @param \context $context
     */
    public function __construct(\context $context) {
        $this->context = $context;
    }

    /**
     * Get the current resetcount of the given eurooffice instance.
     *
     * The resetcount is incremented on every version restore and is part of the
     * access tokens, so that tokens issued before a restore become invalid afterwards.
     *
     * @param int $instanceid The id of the eurooffice instance
     * @return int
     */
    public function get_resetcount(int $instanceid): int {
        global $DB;
        return (int) $DB->get_field('eurooffice', 'resetcount', ['id' => $instanceid]);
    }

    /**
     * Increment the resetcount of the given eurooffice instance.
     *
     * @param int $instanceid The id of the eurooffice instance
     */
    protected function increment_resetcount(int $instanceid): void {
        global $DB;
        $DB->set_field('eurooffice', 'resetcount', $this->get_resetcount($instanceid) + 1, ['id' => $instanceid]);
    }

    /**
     * Get all stored versions of the given eurooffice instance.
     *
     * @param int $instanceid The id of the eurooffice instance
     * @return array The version records ordered by version number ascending
     */
    public function get_versions(int $instanceid): array {
        global $DB;
        return $DB->get_records('eurooffice_version', ['instanceid' => $instanceid], 'version ASC');
    }

    /**
     * Get all stored versions of the given eurooffice instance related to a specific user.
     *
     * @param int $instanceid The id of the eurooffice instance
     * @param int $userid The id of the user
     * @return array The version records ordered by version number ascending
     */
    public function get_versions_for_user(int $instanceid, int $userid): array {
        global $DB;
        return $DB->get_records('eurooffice_version', ['instanceid' => $instanceid, 'userid' => $userid], 'version ASC');
    }

    /**
     * Get a single version record.
     *
     * @param int $instanceid The id of the eurooffice instance
     * @param int $version The version number
     * @return \stdClass|false The version record or false if it does not exist
     */
    public function get_version(int $instanceid, int $version) {
        global $DB;
        return $DB->get_record('eurooffice_version', ['instanceid' => $instanceid, 'version' => $version]);
    }

    /**
     * Restore a stored version as the current document.
     *
     * The restored content becomes the new current document and is also stored
     * as a new version, so the state before the restore is kept in the history.
     *
     * @param int $version The version number to restore
     * @return array{currentVersion: int, history: array} The updated history data for the editor
     */
    public function restore_version(int $version): array {
        $instanceid = util::get_instanceid($this->context);

        $result = filesystem::do_restore($this->context, $instanceid, $version);

        // Invalidate all access tokens issued before the restore, so other editors
        // cannot overwrite the restored version and have to reload the document.
        $this->increment_resetcount($instanceid);

        return $result;
    }

    /**
     * Build the history data structure the EuroOffice editor expects
     * when calling the refreshHistory method.
     *
     * Each version entry contains the version number, the creation time, a unique
     * key, the user who created the version and an url from which the
     * EuroOffice document server can download the version file.
     *
     * @return array{currentVersion: int, history: array} The history data for the editor
     */
    public function get_history_data(): array {
        global $USER;

        $mycfg = get_config('mod_eurooffice');

        // Encryption with our local created secret. To create tokens for identification of our users and so on.
        $localcrypt = new crypt(util::site_secret());

        if (empty($mycfg->secret)) {
            throw new \moodle_exception(
                'secretnotset',
                'mod_eurooffice'
            );
        }
        // Encryption with the secret provided by the document server to encrypt data for the document server.
        $remotecrypt = new crypt($mycfg->secret);
        $versions = $this->get_versions(util::get_instanceid($this->context));
        $fs = get_file_storage();

        $history = [];
        $currentversion = 0;
        $resetcount = $this->get_resetcount(util::get_instanceid($this->context));
        foreach ($versions as $version) {
            $versionfiles = $fs->get_area_files(
                $this->context->id,
                'mod_eurooffice',
                filesystem::FILEAREA_VERSION,
                $version->version,
                'itemid',
                false
            );
            $versionfile = array_pop($versionfiles);
            if (!$versionfile) {
                continue;
            }
            $pathnamehash = $versionfile->get_pathnamehash();
            $currentversion = max($currentversion, (int) $version->version);
            $user = \core_user::get_user($version->userid);
            $versionurltoken = $localcrypt->get_jwt([
                'userid'       => $USER->id,
                'contextid'    => $this->context->id,
                'pathnamehash' => $pathnamehash,
                'resetcount'  => $resetcount,
                'iat' => time(),
                'exp' => time() + HOURSECS,
            ]);
            $versionurl = new \moodle_url('/mod/eurooffice/callback.php', [
                'action' => 'getversion',
                'token'  => $versionurltoken,
            ]);
            $url = $versionurl->out(false);

            $versiontoken = $remotecrypt->get_jwt([
                'url'     => $url,
                'key'     => $pathnamehash,
                'version' => (int) $version->version,
            ]);

            $history[] = [
                'version' => (int) $version->version,
                // The editor displays the created field as-is, so send a formatted date string.
                'created' => userdate((int) $version->timecreated, get_string('strftimedatetime', 'core_langconfig')),
                'key'     => $pathnamehash,
                'user'    => [
                    'id'   => (string) $version->userid,
                    'name' => $user ? fullname($user) : get_string('unknownuser', 'mod_eurooffice'),
                ],
                'url'     => $url,
                'token'   => $versiontoken,
            ];
        }

        return [
            'currentVersion' => $currentversion,
            'history'        => $history,
        ];
    }

    /**
     * Enforce the configured maximum number of versions for the given instance.
     *
     * If the "maxversions" plugin setting is greater than 0, all older versions are
     * deleted so that only the newest versions are kept. The initial version
     * (version 1, the original file) is always kept as an exception.
     *
     * @param int $instanceid The id of the eurooffice instance
     */
    public function enforce_version_limit(int $instanceid): void {
        global $DB;

        $maxversions = (int) get_config('mod_eurooffice', 'maxversions');
        if ($maxversions <= 0) {
            return;
        }

        $versions = $this->get_versions($instanceid);
        if (count($versions) <= $maxversions) {
            return;
        }

        array_shift($versions); // Remove the first version, which is the initial file.
        $versionstodelete = array_slice($versions, 0, -$maxversions); // Extract the oldest versions, we wanna remove.

        foreach ($versionstodelete as $version) {
            // Delete the file and the version.
            if ($versionfile = $this->get_version_file($version)) {
                $versionfile->delete();
            }
            $DB->delete_records('eurooffice_version', ['id' => $version->id]);
        }
    }

    /**
     * Get the storedfile related to the given version
     *
     * @param \stdClass $version
     * @return \stored_file|null
     */
    public function get_version_file(\stdClass $version): ?\stored_file {
        $fs = get_file_storage();
        $versionfiles = $fs->get_area_files(
            $this->context->id,
            'mod_eurooffice',
            filesystem::FILEAREA_VERSION,
            $version->version,
            'itemid',
            false
        );
        return array_pop($versionfiles) ?: null;
    }
}
