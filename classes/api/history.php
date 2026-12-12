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

use Firebase\JWT\JWT;
use mod_eurooffice\crypt;
use mod_eurooffice\util;

/**
 * History class to handle the document version history.
 *
 * Every time a document is saved, the new content is stored as a new version
 * in the "versions" filearea and registered in the eurooffice_versions table.
 * Any version can later be restored as the current document.
 *
 * @package   mod_eurooffice
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history {
    /**
     * Stores the given file as a new version in the version history.
     *
     * The file content is copied into the "versions" filearea and a record
     * is added to the eurooffice_versions table with the next version number
     * for the given context.
     *
     * @param \stored_file $file The file whose content should be stored as a version
     * @param int|null $userid The user who created the version, defaults to the current user
     * @return int The new version number
     */
    public static function store_file_as_version(\stored_file $file, ?int $userid = null): int {
        global $DB, $USER;

        $contextid = $file->get_contextid();
        $version = (int) $DB->get_field('eurooffice_versions', 'MAX(version)', ['contextid' => $contextid]) + 1;

        $fs = get_file_storage();
        $filerec = [
            'contextid' => $contextid,
            'component' => 'mod_eurooffice',
            'filearea'  => filesystem::FILEAREA_VERSIONS,
            'itemid'    => 0,
            'filepath'  => '/',
            // Prefix with the version number to keep filenames unique within the filearea.
            'filename'  => 'v' . $version . '-' . $file->get_filename(),
        ];
        $versionfile = $fs->create_file_from_storedfile($filerec, $file);

        $DB->insert_record('eurooffice_versions', (object) [
            'contextid'    => $contextid,
            'version'      => $version,
            'pathnamehash' => $versionfile->get_pathnamehash(),
            'userid'       => $userid ?? $USER->id,
            'timecreated'  => time(),
        ]);

        return $version;
    }

    /**
     * Get all stored versions of the document in the given context.
     *
     * @param int $contextid The context id of the eurooffice module
     * @return array The version records ordered by version number ascending
     */
    public static function get_versions(int $contextid): array {
        global $DB;
        return $DB->get_records('eurooffice_versions', ['contextid' => $contextid], 'version ASC');
    }

    /**
     * Get a single version record.
     *
     * @param int $contextid The context id of the eurooffice module
     * @param int $version The version number
     * @return \stdClass|false The version record or false if it does not exist
     */
    public static function get_version(int $contextid, int $version) {
        global $DB;
        return $DB->get_record('eurooffice_versions', ['contextid' => $contextid, 'version' => $version]);
    }

    /**
     * Build the history data structure the EuroOffice editor expects
     * when calling the refreshHistory method.
     *
     * Each version entry contains the version number, the creation time, a unique
     * key, the user who created the version and an url from which the
     * EuroOffice document server can download the version file.
     *
     * @param \context $context The context of the eurooffice module
     * @return array{currentVersion: int, history: array} The history data for the editor
     */
    public static function get_history_data(\context $context): array {
        global $USER;

        $mycfg = get_config('mod_eurooffice');
        $crypt = new crypt(util::site_secret());
        $versions = static::get_versions($context->id);

        $history = [];
        $currentversion = 0;
        foreach ($versions as $version) {
            $currentversion = max($currentversion, (int) $version->version);
            $user = \core_user::get_user($version->userid);
            $versiontoken = $crypt->get_hash([
                'userid'       => $USER->id,
                'contextid'    => $context->id,
                'pathnamehash' => $version->pathnamehash,
            ]);
            $versionurl = new \moodle_url('/mod/eurooffice/callback.php', [
                'action' => 'getversion',
                'token'  => $versiontoken,
            ]);
            $url = $versionurl->out(false);
            // The document server expects a JWT signed with the shared secret as security
            // token for the version data (see setHistoryData), not the internal Moodle token.
            $jwt = JWT::encode([
                'url'     => $url,
                'key'     => $version->pathnamehash,
                'version' => (int) $version->version,
            ], $mycfg->secret, 'HS256');
            $history[] = [
                'version' => (int) $version->version,
                'created' => (int) $version->timecreated,
                'key'     => $version->pathnamehash,
                'user'    => [
                    'id'   => (string) $version->userid,
                    'name' => $user ? fullname($user) : get_string('unknownuser', 'mod_eurooffice'),
                ],
                'url'     => $url,
                'token'   => $jwt,
            ];
        }

        return [
            'currentVersion' => $currentversion,
            'history'        => $history,
        ];
    }

    /**
     * Restore a stored version as the current document.
     *
     * The restored content becomes the new current document and is also stored
     * as a new version, so the state before the restore is kept in the history.
     *
     * @param \context $context The context of the eurooffice module
     * @param int $version The version number to restore
     * @param int|null $userid The user who triggered the restore, defaults to the current user
     * @return array{currentVersion: int, history: array} The updated history data for the editor
     */
    public static function restore_version(\context $context, int $version, ?int $userid = null): array {
        global $USER;

        $record = static::get_version($context->id, $version);
        if (!$record) {
            throw new \moodle_exception('versionnotfound', 'mod_eurooffice');
        }

        $fs = get_file_storage();
        if (!$versionfile = $fs->get_file_by_hash($record->pathnamehash)) {
            throw new \moodle_exception('versionnotfound', 'mod_eurooffice');
        }

        // Store the restored content as a new version first, so it becomes the current version.
        static::store_file_as_version($versionfile, $userid ?? $USER->id);

        // Replace the current document with the restored version content.
        $files = $fs->get_area_files(
            $context->id,
            'mod_eurooffice',
            filesystem::FILEAREA,
            0,
            'id',
            false
        );
        $document = reset($files);
        if ($document) {
            $filerec = [
                'contextid'   => $document->get_contextid(),
                'component'   => $document->get_component(),
                'filearea'    => $document->get_filearea(),
                'itemid'      => $document->get_itemid(),
                'filename'    => $document->get_filename(),
                'filepath'    => $document->get_filepath(),
                'userid'      => $document->get_userid(),
                'timecreated' => $document->get_timecreated(),
            ];
            $document->delete();
            $fs->create_file_from_storedfile($filerec, $versionfile);
        }

        return static::get_history_data($context);
    }
}
