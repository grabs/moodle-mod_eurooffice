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
 * Upgrade functions
 *
 * @package   mod_eurooffice
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade function for mod_eurooffice.
 *
 * @param string $oldversion the version we are upgrading from
 */
function xmldb_eurooffice_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026110500) {
        // Define table eurooffice_versions to be created.
        $table = new xmldb_table('eurooffice_versions');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('contextid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('version', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('pathnamehash', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $table->add_index('contextversion', XMLDB_INDEX_UNIQUE, ['contextid', 'version']);
        $table->add_index('pathnamehash', XMLDB_INDEX_NOTUNIQUE, ['pathnamehash']);

        // Conditionally launch create table for eurooffice_versions.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Eurooffice savepoint reached.
        upgrade_mod_savepoint(true, 2026110500, 'eurooffice');
    }

    if ($oldversion < 2026110600) {
        $table = new xmldb_table('eurooffice_versions');
        $field = new xmldb_field('contextid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'id');

        // Migrate the eurooffice_versions table from context binding to instance binding:
        // convert the stored context ids to the id of the eurooffice instance.
        if ($dbman->field_exists($table, $field)) {
            $sql = "UPDATE {eurooffice_versions} ev
                       SET contextid = (SELECT cm.instance
                                          FROM {context} ctx
                                          JOIN {course_modules} cm ON cm.id = ctx.instanceid
                                         WHERE ctx.id = ev.contextid
                                           AND ctx.contextlevel = :contextlevel)";
            $DB->execute($sql, ['contextlevel' => CONTEXT_MODULE]);

            $dbman->drop_index($table, new xmldb_index('contextversion', XMLDB_INDEX_UNIQUE, ['contextid', 'version']));

            // Rename the field contextid to instanceid.
            $dbman->rename_field($table, $field, 'instanceid');
        }

        // Add the new index on instanceid and version.
        $index = new xmldb_index('instanceversion', XMLDB_INDEX_UNIQUE, ['instanceid', 'version']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Eurooffice savepoint reached.
        upgrade_mod_savepoint(true, 2026110600, 'eurooffice');
    }

    if ($oldversion < 2026110700) {
        // Add the changecount field to the eurooffice table.
        $table = new xmldb_table('eurooffice');
        $field = new xmldb_field('changecount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timemodified');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Eurooffice savepoint reached.
        upgrade_mod_savepoint(true, 2026110700, 'eurooffice');
    }

    return true;
}
