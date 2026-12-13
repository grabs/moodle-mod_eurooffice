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
    /**
     * Get the eurooffice instance id for a given module context.
     *
     * @param \context $context The course module context
     * @return int The id of the eurooffice instance
     */
    protected static function get_instanceid(\context $context): int {
        global $DB;
        // Read the instance id directly from course_modules. get_coursemodule_from_id()
        // cannot be used here, because it joins the module instance table, which does
        // not contain the record yet while a new activity is being created.
        return (int) $DB->get_field('course_modules', 'instance', ['id' => $context->instanceid], MUST_EXIST);
    }

    /**
     * Stores the given file as a new version in the version history.
     *
     * The file content is copied into the "versions" filearea and a record
     * is added to the eurooffice_versions table with the next version number
     * for the given instance. Afterwards the configured version limit is enforced.
     *
     * @param \stored_file $file The file whose content should be stored as a version
     * @param int|null $userid The user who created the version, defaults to the current user
     * @return int The new version number
     */
    public static function store_file_as_version(\stored_file $file, ?int $userid = null): int {
        global $DB, $USER;

        $context = \context::instance_by_id($file->get_contextid());
        $instanceid = static::get_instanceid($context);
        $version = (int) $DB->get_field('eurooffice_versions', 'MAX(version)', ['instanceid' => $instanceid]) + 1;

        $fs = get_file_storage();
        // Prefix with the version number to keep filenames unique within the filearea.
        $filename = 'v' . $version . '-' . $file->get_filename();
        // Remove a leftover file with the same name, e.g. if the database was reset.
        if ($existing = $fs->get_file($file->get_contextid(), 'mod_eurooffice', filesystem::FILEAREA_VERSIONS, 0, '/', $filename)) {
            $existing->delete();
        }
        $filerec = [
            'contextid' => $file->get_contextid(),
            'component' => 'mod_eurooffice',
            'filearea'  => filesystem::FILEAREA_VERSIONS,
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => $filename,
        ];
        $versionfile = $fs->create_file_from_storedfile($filerec, $file);

        // Fall back to the file owner and then to the current user, so that
        // the version never ends up with userid 0 (e.g. in callback requests
        // without a logged-in session).
        if (empty($userid)) {
            $userid = $file->get_userid() ?: ($USER->id ?? 0);
        }
        $DB->insert_record('eurooffice_versions', (object) [
            'instanceid'   => $instanceid,
            'version'      => $version,
            'pathnamehash' => $versionfile->get_pathnamehash(),
            'userid'       => (int) $userid,
            'timecreated'  => time(),
        ]);

        static::enforce_version_limit($instanceid);

        return $version;
    }

    /**
     * Get all stored versions of the given eurooffice instance.
     *
     * @param int $instanceid The id of the eurooffice instance
     * @return array The version records ordered by version number ascending
     */
    public static function get_versions(int $instanceid): array {
        global $DB;
        return $DB->get_records('eurooffice_versions', ['instanceid' => $instanceid], 'version ASC');
    }

    /**
     * Get a single version record.
     *
     * @param int $instanceid The id of the eurooffice instance
     * @param int $version The version number
     * @return \stdClass|false The version record or false if it does not exist
     */
    public static function get_version(int $instanceid, int $version) {
        global $DB;
        return $DB->get_record('eurooffice_versions', ['instanceid' => $instanceid, 'version' => $version]);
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
    public static function enforce_version_limit(int $instanceid): void {
        global $DB;

        $maxversions = (int) get_config('mod_eurooffice', 'maxversions');
        if ($maxversions <= 0) {
            return;
        }

        $versions = static::get_versions($instanceid);
        if (count($versions) <= $maxversions) {
            return;
        }

        // Index the versions by their version number.
        $byversion = [];
        foreach ($versions as $version) {
            $byversion[(int) $version->version] = $version;
        }

        // Keep the newest $maxversions versions plus always the initial version (version 1).
        $keep = array_slice($byversion, -$maxversions, null, true);
        if (isset($byversion[1])) {
            $keep[1] = $byversion[1];
        }

        $fs = get_file_storage();
        foreach ($byversion as $versionnumber => $version) {
            if (isset($keep[$versionnumber])) {
                continue;
            }
            if ($versionfile = $fs->get_file_by_hash($version->pathnamehash)) {
                $versionfile->delete();
            }
            $DB->delete_records('eurooffice_versions', ['id' => $version->id]);
        }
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
        $versions = static::get_versions(static::get_instanceid($context));

        $history = [];
        $currentversion = 0;
        foreach ($versions as $version) {
            $currentversion = max($currentversion, (int) $version->version);
            $user = \core_user::get_user($version->userid);
            $versiontoken = $crypt->get_hash([
                'userid'       => $USER->id,
                'contextid'    => $context->id,
                'pathnamehash' => $version->pathnamehash,
                'changecount'  => static::get_changecount(static::get_instanceid($context)),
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
                // The editor displays the created field as-is, so send a formatted date string.
                'created' => userdate((int) $version->timecreated, get_string('strftimedatetime', 'core_langconfig')),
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
     * Get the current changecount of the given eurooffice instance.
     *
     * The changecount is incremented on every version restore and is part of the
     * access tokens, so that tokens issued before a restore become invalid afterwards.
     *
     * @param int $instanceid The id of the eurooffice instance
     * @return int
     */
    public static function get_changecount(int $instanceid): int {
        global $DB;
        return (int) $DB->get_field('eurooffice', 'changecount', ['id' => $instanceid]);
    }

    /**
     * Increment the changecount of the given eurooffice instance.
     *
     * @param int $instanceid The id of the eurooffice instance
     */
    protected static function increment_changecount(int $instanceid): void {
        global $DB;
        $DB->set_field('eurooffice', 'changecount', static::get_changecount($instanceid) + 1, ['id' => $instanceid]);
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

        $instanceid = static::get_instanceid($context);

        $result = static::do_restore($context, $instanceid, $version, $userid);

        // Invalidate all access tokens issued before the restore, so other editors
        // cannot overwrite the restored version and have to reload the document.
        static::increment_changecount($instanceid);

        return $result;
    }

    /**
     * Perform the actual restore of a stored version as the current document.
     *
     * The restored content becomes the new current document and is also stored
     * as a new version, so the state before the restore is kept in the history.
     *
     * @param \context $context The context of the eurooffice module
     * @param int $instanceid The id of the eurooffice instance
     * @param int $version The version number to restore
     * @param int|null $userid The user who triggered the restore, defaults to the current user
     * @return array{currentVersion: int, history: array} The updated history data for the editor
     */
    protected static function do_restore(\context $context, int $instanceid, int $version, ?int $userid = null): array {
        global $USER;

        $record = static::get_version($instanceid, $version);
        if (!$record) {
            throw new \moodle_exception('versionnotfound', 'mod_eurooffice');
        }

        $fs = get_file_storage();
        if (!$versionfile = $fs->get_file_by_hash($record->pathnamehash)) {
            throw new \moodle_exception('versionnotfound', 'mod_eurooffice');
        }

        // Replace the current document with the restored version content first.
        // This must happen before storing the new version, because enforcing the
        // version limit could delete the version file we restore from.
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
            $newdocument = $fs->create_file_from_storedfile($filerec, $versionfile);
        } else {
            $newdocument = $versionfile;
        }

        // Store the restored content as a new version, so it becomes the current version
        // and the state before the restore is kept in the history.
        static::store_file_as_version($newdocument, $userid ?? $USER->id);

        return static::get_history_data($context);
    }

    /**
     * Delete all versions of the given eurooffice instance.
     *
     * Removes all version files from the versions filearea of the module context
     * and all records from the eurooffice_versions table.
     *
     * @param int $instanceid The id of the eurooffice instance
     */
    public static function delete_all_versions(int $instanceid): void {
        global $DB;

        if ($cm = get_coursemodule_from_instance('eurooffice', $instanceid, 0, false, IGNORE_MISSING)) {
            $context = \context_module::instance($cm->id);
            $fs = get_file_storage();
            $fs->delete_area_files($context->id, 'mod_eurooffice', filesystem::FILEAREA_VERSIONS);
        }
        $DB->delete_records('eurooffice_versions', ['instanceid' => $instanceid]);
    }
}
