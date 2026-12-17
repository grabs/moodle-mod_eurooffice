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
 * View page
 *
 * @package   mod_eurooffice
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$contentchanged = optional_param('contentchanged', false, PARAM_BOOL);
$cmid = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'eurooffice');

$eurooffice = $DB->get_record('eurooffice', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = \CONTEXT_MODULE::instance($cm->id);
$myurl = new \moodle_url('/mod/eurooffice/view.php', ['id' => $cm->id]);

// If the content has changed and no editor is loaded this param is set to true.
// To load the editor with the new content, we increase the resetcount and reload the page with the new resetcount set.
if ($contentchanged) {
    require_sesskey();
    // This operation is only allowed for users, who can edit documents.
    require_capability('mod/eurooffice:edit', $context);
    $resetcount = (int) $DB->get_field('eurooffice', 'resetcount', ['id' => $eurooffice->id]);
    $DB->set_field('eurooffice', 'resetcount', $resetcount + 1, ['id' => $eurooffice->id]);
    // Load this page again without the contentchanged param.
    redirect($myurl);
}

require_capability('mod/eurooffice:view', $context);

$mycfg = get_config('mod_eurooffice');

\mod_eurooffice\event\course_module_viewed::trigger_from_course_cm($course, $cm, $eurooffice);
// Handle completion.
$completion = new completion_info($course);
$completion->set_module_viewed($cm);

$PAGE->set_url($myurl);
$PAGE->set_title($eurooffice->name);
$PAGE->set_heading($course->fullname);
// This method exits since Moodle 5.3!
if (method_exists('moodle_page', 'set_show_navigation_footer')) {
    $PAGE->set_show_navigation_footer(false); // Don't show the course navigation as footer.
}

echo $OUTPUT->header();

if (!\mod_eurooffice\api\api::test_connection($mycfg->url)) {
    \core\notification::error(get_string('error_connecting', 'mod_eurooffice'));
} else {
    mod_eurooffice\api\filesystem::store_file_from_initial($cm->id);

    $templatecontext = [
        'cmid' => $cmid,
    ];
    echo $OUTPUT->render_from_template('mod_eurooffice/content', $templatecontext);
    $courseurl = new \moodle_url('/course/view.php', ['id' => $course->id]);
    $refreshurl = new \moodle_url($myurl, ['contentchanged' => true, 'sesskey' => sesskey()]);
    $PAGE->requires->js_call_amd(
        'mod_eurooffice/eurooffice_editor',
        'init',
        [
            $context->id,
            $cmid,
            $refreshurl->out(false),
            $courseurl->out(false),
        ]
    );
}

echo $OUTPUT->footer();
