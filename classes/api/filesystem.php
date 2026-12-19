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

use mod_eurooffice\util;

/**
 * Editor class
 *
 * @package   mod_eurooffice
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class filesystem {
    /**
     * The filearea use for stored_file objects.
     */
    public const FILEAREA = 'document';
    /**
     * The filearea use for stored_file objects.
     */
    public const FILEAREA_INITIAL = 'initial';
    /**
     * The filearea used to store the document versions for the version history.
     */
    public const FILEAREA_VERSION = 'version';

    /** Define the eurooffice initialfiletype for individual files */
    public const FILETYPE_UPLOAD = 'upload';
    /** Define the eurooffice initialfiletype as simple text */
    public const FILETYPE_TEXT = 'textonly';
    /** Define the eurooffice initialfiletype as spreadsheet */
    public const FILETYPE_SPREADSHEET = 'spreadsheet';
    /** Define the eurooffice initialfiletype as wordprocessor */
    public const FILETYPE_WORDPROCESSOR = 'wordprocessor';
    /** Define the eurooffice initialfiletype as presentation */
    public const FILETYPE_PRESENTATION = 'presentation';

    /**
     * Get an array which defines all accepted file types, this activity can handle.
     *
     * @return array
     */
    public static function get_accepted_types() {
        return [
            // Plain text.
            '.txt',
            // Textprocesser files.
            '.rtf',
            '.doc',
            '.docx',
            '.odt',
            // Spreadsheet files.
            '.xls',
            '.xlsx',
            '.ods',
            // Presentation files.
            '.ppt',
            '.pptx',
            '.odp',
            '.odg',
        ];
    }

    /**
     * Get options for the filemanger.
     *
     * @return array
     */
    public static function get_filemanager_opts() {
        return [
            'subdirs'        => 0,
            'maxbytes'       => 0,
            'maxfiles'       => 1,
            'accepted_types' => static::get_accepted_types(),
        ];
    }

    /**
     * Stores the initial file for a eurooffice Online activity.
     *
     * This method is responsible for handling the storage of the initial file for a eurooffice Online activity,
     * based on the activity's initialfiletype setting. It supports four different formats:
     * - upload,
     * - textonly,
     * - wordprocessor
     * - spreadsheet
     * - presentation
     *
     * @param \stdClass $eurooffice The eurooffice Online activity object.
     * @param int $moduleid The ID of the module instance.
     * @return bool True if the initial file was successfully stored, false otherwise.
     */
    public static function store_initial_file($eurooffice, $moduleid): bool {
        $context = \context_module::instance($moduleid);
        $fs      = get_file_storage();

        // Store the initial file from the uploaded file.
        if ($eurooffice->initialfiletype == static::FILETYPE_UPLOAD) {
            try {
                file_postupdate_standard_filemanager(
                    $eurooffice,
                    'initialfile',
                    static::get_filemanager_opts(),
                    $context,
                    'mod_eurooffice',
                    static::FILEAREA_INITIAL,
                    0
                );
                return true;
            } catch (\moodle_exception $e) {
                return false;
            }
        }

        // The common filerecord for the other initial files.
        $filerec = (object) [
            'contextid' => $context->id,
            'component' => 'mod_eurooffice',
            'filearea'  => static::FILEAREA_INITIAL,
            'itemid'    => 0,
            'filepath'  => '/',
        ];

        // If the initialfiletype is different to "upload", we use a blank file with the given file type.
        $templates = static::get_templates();
        if ($filepath = ($templates[$eurooffice->initialfiletype] ?? '')) {
            $ext = strtolower(pathinfo($filepath, PATHINFO_EXTENSION));
            $filerec->filename = clean_filename(format_string($eurooffice->name)) . '.' . $ext;
            if ($fs->create_file_from_pathname($filerec, $filepath)) {
                return true;
            }
            return false;
        }
        return false;
    }

    /**
     * Create the file the user will work on from the initial file.
     * @param int $cmid
     * @return \stored_file
     */
    public static function store_file_from_initial(int $cmid) {
        global $DB;
        $context = \context_module::instance($cmid);
        $fs    = get_file_storage();

        // First check whether the file already exists.
        $files = $fs->get_area_files(
            $context->id, // Param contextid.
            'mod_eurooffice', // Param component.
            static::FILEAREA, // Param filearea.
            false, // Param itemid.
            '', // Param sort.
            false // Param includedirs.
        );
        if ($file = reset($files)) {
            static::ensure_initial_version($context, $file);
            return $file;
        }

        // Get the initial file and build the document file from it.
        $files = $fs->get_area_files(
            $context->id, // Param contextid.
            'mod_eurooffice', // Param component.
            static::FILEAREA_INITIAL, // Param filearea.
            false, // Param itemid.
            '', // Param sort.
            false // Param includedirs.
        );
        $file = reset($files);
        if (!$file) {
            throw new \moodle_exception('missingfile', 'mod_eurooffice');
        }

        $filerec = (object) [
            'contextid' => $context->id,
            'component' => 'mod_eurooffice',
            'filearea'  => static::FILEAREA,
            'itemid'    => 0,
            'filepath'  => '/',
        ];
        $fs->delete_area_files($context->id, 'mod_eurooffice', static::FILEAREA);
        $document = $fs->create_file_from_storedfile($filerec, $file);

        // Store the initial document as the first version of the version history.
        if ($document) {
            static::ensure_initial_version($context, $document);
        }
        return $document;
    }

    /**
     * Store the given document as the initial version (version 1) of the version history,
     * if no version exists yet for the instance.
     *
     * During activity creation the eurooffice record does not exist yet and the course
     * module instance id is still 0, so nothing is stored then. The initial version is
     * created on the first regular view of the activity instead.
     *
     * @param \context $context The course module context
     * @param \stored_file $file The document file
     */
    protected static function ensure_initial_version(\context $context, \stored_file $file): void {
        global $DB;

        $instanceid = (int) $DB->get_field('course_modules', 'instance', ['id' => $context->instanceid]);
        if ($instanceid <= 0) {
            return;
        }
        $history = new history($context);
        if (!$history->get_versions($instanceid)) {
            static::store_file_as_version($file);
        }
    }

    /**
     * Stores the given file as a new version in the version history.
     *
     * The file content is copied into the "versions" filearea and a record
     * is added to the eurooffice_version table with the next version number
     * for the given instance. Afterwards the configured version limit is enforced.
     *
     * @param \stored_file $file The file whose content should be stored as a version
     * @param int|null $userid The user who created the version, defaults to the current user
     * @return int The new version number
     */
    public static function store_file_as_version(\stored_file $file, ?int $userid = null): int {
        global $DB, $USER;

        $context = \context::instance_by_id($file->get_contextid());
        $instanceid = util::get_instanceid($context);

        // Prevent a race condition and add a locking.
        $timeout = 10;
        $locktype = 'mod_eurooffice_version_increase';
        $resouce = 'euroofficeinstance:' . $instanceid;
        $lockfactory = \core\lock\lock_config::get_lock_factory($locktype);
        $versionlock = $lockfactory->get_lock($resouce, $timeout, MINSECS);
        if (!$versionlock) {
            throw new \moodle_exception('error_failed_to_create_version', 'mod_eurooffice');
        }

        try {
            $version = (int) $DB->get_field('eurooffice_version', 'MAX(version)', ['instanceid' => $instanceid]) + 1;

            $fs = get_file_storage();
            // Keep the original filename for all versions; the version number is
            // stored in the itemid instead, so every version is a distinct file record.
            $filename = $file->get_filename();
            // Remove a leftover file with the same itemid, e.g. if the database was reset.
            $existing = $fs->get_file(
                $file->get_contextid(),
                'mod_eurooffice',
                static::FILEAREA_VERSION,
                $version,
                '/',
                $filename
            );
            if ($existing) {
                $existing->delete();
            }
            $filerec = [
                'contextid' => $file->get_contextid(),
                'component' => 'mod_eurooffice',
                'filearea'  => static::FILEAREA_VERSION,
                'itemid'    => $version,
                'filepath'  => '/',
                'filename'  => $filename,
            ];
            $versionfile = $fs->create_file_from_storedfile($filerec, $file);
        } catch (\moodle_exception $e) {
            $versionfile = null;
        }
        if (empty($versionfile)) {
            $versionlock->release();
            throw new \moodle_exception('error_failed_to_create_version', 'mod_eurooffice');
        }

        // Fall back to the file owner and then to the current user, so that
        // the version never ends up with userid 0 (e.g. in callback requests
        // without a logged-in session).
        if (empty($userid)) {
            $userid = $file->get_userid() ?: ($USER->id ?? 0);
        }

        try {
            $DB->insert_record('eurooffice_version', (object) [
                'instanceid'   => $instanceid,
                'version'      => $version,
                'userid'       => (int) $userid,
                'timecreated'  => time(),
            ]);
        } catch (\moodle_exception $e) {
            $versionlock->release();
            throw $e;
        }

        $versionlock->release();

        $history = new history($context);
        $history->enforce_version_limit($instanceid);

        return $version;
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
     * @return array{currentVersion: int, history: array} The updated history data for the editor
     */
    public static function do_restore(\context $context, int $instanceid, int $version): array {
        global $USER, $DB;

        $history = new history($context);
        $version = $history->get_version($instanceid, $version);
        if (!$version) {
            throw new \moodle_exception('versionnotfound', 'mod_eurooffice');
        }

        $fs = get_file_storage();
        if (!$versionfile = $history->get_version_file($version)) {
            throw new \moodle_exception('versionnotfound', 'mod_eurooffice');
        }

        // Replace the current document with the restored version content first.
        // This must happen before storing the new version, because enforcing the
        // version limit could delete the version file we restore from.
        $files = $fs->get_area_files(
            $context->id,
            'mod_eurooffice',
            static::FILEAREA,
            0,
            'id',
            false
        );
        $document = reset($files);
        $transaction = $DB->start_delegated_transaction();
        if ($document) {
            $document->delete();
        } else {
            $document = static::store_file_from_initial($context->instanceid);
        }
        $filerec = [
            'contextid'   => $context->id,
            'component'   => $document->get_component(),
            'filearea'    => $document->get_filearea(),
            'itemid'      => $document->get_itemid(),
            'filename'    => $document->get_filename(),
            'filepath'    => $document->get_filepath(),
            'userid'      => $document->get_userid(),
            'timecreated' => $document->get_timecreated(),
        ];
        $newdocument = $fs->create_file_from_storedfile($filerec, $versionfile);
        $transaction->allow_commit();

        // Store the restored content as a new version, so it becomes the current version
        // and the state before the restore is kept in the history.
        static::store_file_as_version($newdocument, $USER->id);
        $history = new history($context);

        return $history->get_history_data();
    }

    /**
     * Delete all versions of the given eurooffice instance.
     *
     * Removes all version files from the versions filearea of the module context
     * and all records from the eurooffice_version table.
     *
     * @param int $instanceid The id of the eurooffice instance
     */
    public static function delete_all_versions(int $instanceid): void {
        global $DB;

        if ($cm = get_coursemodule_from_instance('eurooffice', $instanceid, 0, false, IGNORE_MISSING)) {
            $context = \context_module::instance($cm->id);
            $fs = get_file_storage();
            $fs->delete_area_files($context->id, 'mod_eurooffice', static::FILEAREA_VERSION);
        }
        $DB->delete_records('eurooffice_version', ['instanceid' => $instanceid]);
    }


    /**
     * Choose an appropriate filetype icon based on the mimetype of the given stored_file.
     * @param \stored_file $file
     * @return string icon URL to be used in `cached_cm_info` or false if there is no appropriate icon
     */
    public static function get_module_icon(\stored_file $file) {
        $mimetype = $file->get_mimetype();
        switch ($mimetype) {
            case 'application/vnd.oasis.opendocument.text': // ODT.
            case 'application/msword': // DOC.
            case 'application/vnd.openxmlformats-officedocument.wordprocessingml.document': // DOCX.
            case 'text/rtf': // RTF.
                return 'textprocessing';
            case 'application/vnd.oasis.opendocument.spreadsheet': // ODS.
            case 'application/vnd.ms-excel': // XLS.
            case 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': // XLSX.
                return 'calc';
            case 'application/vnd.oasis.opendocument.presentation': // ODP.
            case 'application/vnd.ms-powerpoint': // PPT.
            case 'application/vnd.openxmlformats-officedocument.presentationml.presentation': // PPTX.
                return 'presentation';
            case 'text/plain': // Text.
                return 'text';

            default:
                return 'unknown';
        }
    }

    /**
     * The menu to choose one of the initialfiletypes.
     *
     * @return array
     */
    public static function format_menu() {
        return [
            static::FILETYPE_SPREADSHEET   => get_string('template_' . static::FILETYPE_SPREADSHEET, 'mod_eurooffice'),
            static::FILETYPE_WORDPROCESSOR => get_string('template_' . static::FILETYPE_WORDPROCESSOR, 'mod_eurooffice'),
            static::FILETYPE_PRESENTATION  => get_string('template_' . static::FILETYPE_PRESENTATION, 'mod_eurooffice'),
            static::FILETYPE_TEXT          => get_string('template_' . static::FILETYPE_TEXT, 'mod_eurooffice'),
            static::FILETYPE_UPLOAD        => get_string('template_' . static::FILETYPE_UPLOAD, 'mod_eurooffice'),
        ];
    }

    /**
     * Returns a list of legacy templates.
     * This method returns an array of templates that can be used as initial file for eurooffice Online activities.
     * The keys of the array are the initialfiletype IDs and the values are the file paths of the templates.
     *
     * @return array List of legacy templates.
     */
    public static function get_templates() {
        global $CFG;
        return [
            static::FILETYPE_TEXT          => $CFG->dirroot . '/mod/eurooffice/blankfiles/blanktextonly.txt',
            static::FILETYPE_SPREADSHEET   => $CFG->dirroot . '/mod/eurooffice/blankfiles/blankspreadsheet.ods',
            static::FILETYPE_WORDPROCESSOR => $CFG->dirroot . '/mod/eurooffice/blankfiles/blankwordprocessor.odt',
            static::FILETYPE_PRESENTATION  => $CFG->dirroot . '/mod/eurooffice/blankfiles/blankpresentation.odp',
        ];
    }
}
