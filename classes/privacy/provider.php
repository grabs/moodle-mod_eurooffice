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

/**
 * Privacy class for requesting user data.
 *
 * @package   mod_eurooffice
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_eurooffice\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\metadata\provider as metadata_provider;
use core_privacy\local\request\helper as request_helper;
use core_privacy\local\request\writer;
use core_privacy\local\request\transform;
use core_privacy\local\request\plugin\provider as plugin_provider;
use mod_eurooffice\api\filesystem;

/**
 * Privacy class for requesting user data.
 *
 * @package   mod_eurooffice
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements core_userlist_provider, metadata_provider, plugin_provider {
    /**
     * Return meta data about this plugin.
     *
     * @param  collection $collection a list of information to add to
     * @return collection return the collection after adding to it
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        $collection->add_external_location_link('eurooffice_extsystem', [
                'UserFriendlyName' => 'privacy:metadata:eurooffice_extsystem:username',
                'LastModifiedTime' => 'privacy:metadata:eurooffice_extsystem:lastmodified',
                'FileContent'      => 'privacy:metadata:eurooffice_extsystem:filecontent',
        ], 'privacy:metadata:eurooffice_extsystem');
        $collection->add_database_table('eurooffice_version', [
                'userid'      => 'privacy:metadata:eurooffice_version:userid',
                'timecreated' => 'privacy:metadata:eurooffice_version:timecreated',
        ], 'privacy:metadata:eurooffice_version');

        return $collection;
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param  int         $userid the user to search
     * @return contextlist $contextlist  the contextlist containing the list of contexts used in this plugin
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        // Fetch all activity contexts.
        $sql = "SELECT c.id
                  FROM {context} c
            INNER JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
            INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
            INNER JOIN {eurooffice} eu ON eu.id = cm.instance
            INNER JOIN {eurooffice_version} ev ON ev.instanceid = eu.id
                 WHERE ev.userid = :userid";

        $params = [
            'modname'       => 'eurooffice',
            'contextlevel'  => CONTEXT_MODULE,
            'userid'        => $userid,
        ];

        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, $params);
        return $contextlist;
    }

    /**
     * Export all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist the approved contexts to export information for
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        if (empty($contextlist)) {
            return;
        }

        $user = $contextlist->get_user();
        $userid = $user->id;

        [$contextsql, $contextparams] = $DB->get_in_or_equal($contextlist->get_contextids(), SQL_PARAMS_NAMED);

        $sql = "SELECT
                    c.id AS contextid,
                    eu.*,
                    cm.id AS cmid
                  FROM {context} c
                  INNER JOIN {course_modules} cm ON cm.id = c.instanceid
                  INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  INNER JOIN {eurooffice} eu ON eu.id = cm.instance
                  INNER JOIN {eurooffice_version} ev ON ev.instanceid = eu.id
                 WHERE (
                    c.id {$contextsql} AND ev.userid = :userid
                )
        ";
        $params = [
            'userid'  => $userid,
            'modname' => 'eurooffice',
        ];
        $params += $contextparams;

        $eurooffices = $DB->get_recordset_sql($sql, $params);
        foreach ($eurooffices as $eurooffice) {
            $context = \context::instance_by_id($eurooffice->contextid);

            // Store the main forum data.
            $data = request_helper::get_context_data($context, $user);
            writer::with_context($context)->export_data([], $data);
            request_helper::export_context_files($context, $user);
            // Export versions.
            static::export_files($context, $eurooffice, $user, []);
        }
        $eurooffices->close();
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param \context $context the specific context to delete data for
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        // Check that this is a context_module.
        if (!$context instanceof \context_module) {
            return;
        }

        // Get the course module.
        if (!$cm = get_coursemodule_from_id('eurooffice', $context->instanceid)) {
            return;
        }

        // Delete the document file and the version files from the given context.
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'mod_eurooffice', filesystem::FILEAREA);
        $fs->delete_area_files($context->id, 'mod_eurooffice', filesystem::FILEAREA_VERSION);

        // Delete all version records.
        $DB->delete_records('eurooffice_version', ['instanceid' => $cm->instance]);
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist the approved contexts and user information to delete information for
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        // We don't delete files, because they were submitted as a group. We only set the userid to 0.
        $user = $contextlist->get_user();
        $userid = $user->id;
        foreach ($contextlist as $context) {
            $cm = $DB->get_record('course_modules', ['id' => $context->instanceid]);
            $select = 'instanceid = :instanceid AND userid = :userid';
            $params = [
                'instanceid' => $cm->instance,
                'userid' => $userid,
            ];
            $DB->set_field_select('eurooffice_version', 'userid', 0, $select, $params);
        }
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist the userlist containing the list of users who have data in this context/plugin combination
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();

        if (!$context instanceof \context_module) {
            return;
        }

        // Fetch all choice answers.
        $sql = "SELECT ev.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {eurooffice} eu ON eu.id = cm.instance
                  JOIN {eurooffice_version} ev ON ev.instanceid = eu.id
                 WHERE cm.id = :cmid";

        $params = [
            'cmid'      => $context->instanceid,
            'modname'   => 'eurooffice',
        ];

        $userlist->add_from_sql('userid', $sql, $params);
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist the approved context and user information to delete information for
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        // We don't delete files, because they were submitted as a group. We only remove the userid from the versions.

        $context = $userlist->get_context();

        if (!$context instanceof \context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('eurooffice', $context->instanceid);

        if (!$cm) {
            // Only choice module will be handled.
            return;
        }

        $userids = $userlist->get_userids();
        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);

        $select = "instanceid = :instanceid AND userid $usersql";
        $params = ['instanceid' => $cm->instance] + $userparams;
        $DB->set_field_select('eurooffice_version', 'userid', 0, $select, $params);
    }

    /**
     * Fetches all of the user's files and adds them to the export
     *
     * @param  \context_module $context
     * @param  \stdClass $eurooffice
     * @param  \stdClass $user
     * @param  array $path Current export structure path that we are exporting to.
     * @throws \dml_exception
     * @throws \coding_exception
     */
    protected static function export_files(\context_module $context, \stdClass $eurooffice, \stdClass $user, array $path) {
        global $DB;

        $history = new \mod_eurooffice\api\history($context);
        $versions = $history->get_versions_for_user($eurooffice->id, $user->id);
        $filebasepath = array_merge($path, [get_string('privacy:path:versionfiles', 'mod_eurooffice')]);
        foreach ($versions as $version) {
            $file = $history->get_version_file($version);
            $filepath = array_merge($filebasepath, [$file->get_filename(), 'v-' . $version->version]);
            static::export_file_metadata($context, $file, $filepath);
            writer::with_context($context)->export_custom_file($filepath, $file->get_filename(), $file->get_content());
        }
    }

    /**
     * Adds the metadata of a file to the export!
     *
     * @param \context_module $context
     * @param \stored_file $file
     * @param array $path
     * @throws \coding_exception
     */
    protected static function export_file_metadata(\context_module $context, \stored_file $file, array $path) {
        // Export file's metadata!
        $export = (object)[
                'timecreated' => transform::datetime($file->get_timecreated()),
                'filename' => $file->get_filename(),
                'contenthash' => $file->get_contenthash(),
        ];
        writer::with_context($context)->export_data($path, $export);
    }
}
