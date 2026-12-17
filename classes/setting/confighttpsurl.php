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

namespace mod_eurooffice\setting;

/**
 * A setting that except only a https url.
 *
 * @package   mod_eurooffice
 * @author    Andreas Grabs <info@grabs-edv.de>
 * @copyright 2026 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class confighttpsurl extends \core_admin\setting\setting\configtext {
    /**
     * Config httpsurl constructor
     *
     * @param string $name unique ascii name, either:
     *      'mysetting' for settings that in config; or
     *      'myplugin/mysetting' for ones in config_plugins.
     * @param string $visiblename localised
     * @param string $description long localised info
     * @param string $defaultsetting
     * @param int $size default field size
     */
    public function __construct($name, $visiblename, $description, $defaultsetting, $size = null) {
        parent::__construct($name, $visiblename, $description, $defaultsetting, PARAM_URL, $size);
    }
    #[\Override]
    public function validate($data) {
        if (parent::validate($data) === true) {
            // Allow en empty setting.
            if ($data == '') {
                return true;
            }
            // Check the url has a https scheme.
            $url = new \moodle_url($data);
            if (strtolower($url->get_scheme()) == 'https') {
                return true;
            }
        }
        return get_string('error_confighttpsurl', 'mod_eurooffice');
    }
}
