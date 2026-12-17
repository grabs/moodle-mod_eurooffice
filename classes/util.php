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

namespace mod_eurooffice;

/**
 * Utility class providing helper methods for the EuroOffice module.
 *
 * @package   mod_eurooffice
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class util {
    /**
     * Retrieves or generates the site secret key for the EuroOffice module.
     *
     * If no secret exists in the module configuration, a new 100-character
     * random string is generated and stored as the site secret.
     *
     * @return string The site secret key
     */
    public static function site_secret() {
        static $secret;
        if (empty($secret)) {
            $secret = get_config('mod_eurooffice', 'sitesecret');
            if (empty($secret)) {
                $secret = random_string(100);
                set_config('sitesecret', $secret, 'mod_eurooffice');
            }
        }
        return $secret;
    }

    /**
     * Get the eurooffice instance id for a given module context.
     *
     * @param \context $context The course module context
     * @return int The id of the eurooffice instance
     */
    public static function get_instanceid(\context $context): int {
        global $DB;

        static $instanceidcache = [];
        if (!isset($instanceidcache[$context->id])) {
            // Read the instance id directly from course_modules. get_coursemodule_from_id()
            // cannot be used here, because it joins the module instance table, which does
            // not always contain the record yet while a new activity is being created.
            $instanceidcache[$context->id] = (int) $DB->get_field(
                'course_modules',
                'instance',
                ['id' => $context->instanceid],
                MUST_EXIST
            );
        }
        return $instanceidcache[$context->id];
    }

    /**
     * Checks if the current user can view another user's profile.
     * This is a wrapper method which can be used in Moodle 5.3 and earlier versions.
     *
     * @param \stdClass $user The user whose profile is being viewed
     * @param \stdClass|null $course Optional course context to check permissions in
     * @return bool True if the current user can view the profile, false otherwise
     */
    public static function user_can_view_profile(\stdClass $user, ?\stdClass $course = null): bool {
        // Check whether the new method "\core\user::can_view_profile()" (introduced in Moodle 5.3) is available.
        if (method_exists('\core\user', 'can_view_profile')) {
            return \core\user::can_view_profile($user, $course);
        }
        return user_can_view_profile($user, $course);
    }
}
