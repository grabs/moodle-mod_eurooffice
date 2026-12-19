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
 * Lang definition
 *
 * @package   mod_eurooffice
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['allowcollaboraserverexplicit'] = 'Explicitly allow Euro-Office url';
$string['allowcollaboraserverexplicit_help'] = '<strong>Note:</strong> This setting can be a security risk. You only should activate it if your Euro-Office server is running in a private net or on the same host as Moodle.<br>
If your Euro-Office server is accessed by one of the in <strong>$CFG->curlsecurityblockedhosts</strong> defined hosts you have to enable this setting or remove the host from the blocked list.';
$string['defaultfiletype'] = 'Default file type';
$string['dnduploadeurooffice'] = 'Create a new Euro-Office document';
$string['document'] = 'Document';
$string['error_confighttpsurl'] = 'This value is not a valid https url.';
$string['error_connecting'] = 'Can not connect to the Euro-Office document server. Please contact your admin.';
$string['error_downloadfailed'] = 'Download failed';
$string['error_failed_to_create_version'] = 'Failed to create version';
$string['error_invalidcontext'] = 'Invalid context';
$string['error_loading_api'] = 'The Euro-Office API Could not be loaded. Please contact your admin.';
$string['error_missing_file'] = 'Could not find the stored file!';
$string['error_savefile'] = 'Could not save file!';
$string['error_secrettoshort'] = 'JWT secret key is too short (minimum 32 characters required).';
$string['eurooffice:addinstance'] = 'Add a new Euro-Office document to the course';
$string['eurooffice:edit'] = 'Edit Euro-Office document';
$string['eurooffice:manageversions'] = 'Manage Euro-Office version history';
$string['eurooffice:view'] = 'View Euro-Office document';
$string['euroofficeurl'] = 'Euro-Office url';
$string['euroofficeurl_help'] = 'The url to the Euro-Office document server. Only "https" is allowed here.';
$string['fullscreen'] = 'Fullscreen';
$string['initialfile'] = 'Initial file';
$string['initialfiletype'] = 'The initial filetyp';
$string['maxversions'] = 'Maximum number of versions';
$string['maxversions_help'] = 'The maximum number of document versions kept per activity. If set to a value greater than 0, older versions are deleted automatically so that only the newest versions are kept. The initial version (the original file) is always kept. Set to 0 to keep all versions.';
$string['missingfile'] = 'Missing file';
$string['modulename'] = 'Euro-Office document';
$string['modulename_help'] = 'Euro-Office is an open-source, browser-based office suite that lets multiple users edit documents, spreadsheets, presentations and drawings together in real time.

###### Key capabilities include:

- Real-time collaborative editing with comments and change tracking, so teams can work on the same file simultaneously.
- Broad file format support (ODF, modern and older Microsoft Office formats), preserving layout and formatting as much as possible.';
$string['modulenameplural'] = 'Euro-Office documents';
$string['pluginadministration'] = 'Euro-Office document settings';
$string['pluginname'] = 'Euro-Office document';
$string['privacy:metadata:core_files'] = 'mod_eurooffice stores the collaborative files.';
$string['privacy:metadata:eurooffice_extsystem'] = 'File infos and content are shared with Euro-Office document server to allow collaborative work';
$string['privacy:metadata:eurooffice_extsystem:filecontent']  = 'The content of the file';
$string['privacy:metadata:eurooffice_extsystem:lastmodified'] = 'The time when the file was last modified';
$string['privacy:metadata:eurooffice_extsystem:username'] = 'The Username';
$string['privacy:metadata:eurooffice_version'] = 'Information about the stored document versions of the version history.';
$string['privacy:metadata:eurooffice_version:timecreated'] = 'The time the version was created.';
$string['privacy:metadata:eurooffice_version:userid'] = 'The id of the user who created the version.';
$string['privacy:path:versionfiles']  = 'Version files';
$string['secret'] = 'Shared secret';
$string['secret_help'] = 'The secret is used to authenticate against the Euro-Office document server.';
$string['secretnotset'] = 'The secret is not set.';
$string['template_presentation'] = 'Presentation';
$string['template_spreadsheet'] = 'Spreadsheet';
$string['template_textonly'] = 'Simple text file';
$string['template_upload'] = 'Upload your own file';
$string['template_wordprocessor'] = 'Wordprocessor';
$string['unknownuser'] = 'Unknown user';
$string['versionnotfound'] = 'The requested document version was not found.';
