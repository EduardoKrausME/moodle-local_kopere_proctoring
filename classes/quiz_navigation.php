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
 * Quiz settings navigation.
 * @package   local_kopere_proctoring
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_proctoring;

use context_module;
use moodle_url;
use navigation_node;
use pix_icon;

/**
 * Add proctoring links to the activity settings branch consumed by Moodle navigation.
 */
final class quiz_navigation {
    /**
     * Extend the quiz settings tree without changing the page authorization rules.
     *
     * @param navigation_node $navigationnode Root settings navigation.
     * @param \context $context Current page context.
     */
    public static function extend(navigation_node $navigationnode, \context $context): void {
        if (!$context instanceof context_module || !has_capability("mod/quiz:viewreports", $context)) {
            return;
        }

        // Both classic settings navigation and secondary navigation use this branch.
        // Do not create a root-level link when Moodle has omitted the activity settings.
        $modulenode = $navigationnode->get("modulesettings", navigation_node::TYPE_SETTING);
        if (!$modulenode) {
            return;
        }

        $cm = get_coursemodule_from_id("quiz", $context->instanceid, 0, false, IGNORE_MISSING);
        if (!$cm || !get_config("local_kopere_proctoring", "kopere_proctoring_enabled_{$cm->id}")) {
            return;
        }

        $keys = array_values($modulenode->get_children_key_list());
        $index = array_search("modedit", $keys, true);
        $beforekey = $index === false ? ($keys[0] ?? null) : ($keys[$index + 1] ?? null);

        self::add_link($modulenode, $cm->id, "kopere_proctoring_report", "report_title", "report.php", $beforekey);

        if (has_capability("local/kopere_proctoring:unlockattempts", $context)) {
            self::add_link(
                $modulenode,
                $cm->id,
                "kopere_proctoring_unlock",
                "unlock_page_title",
                "blocked-attempts.php",
                $beforekey
            );
        }
    }

    /**
     * Insert one link into the activity branch, without duplicating existing nodes.
     *
     * @param navigation_node $modulenode Activity settings branch.
     * @param int $cmid Course module ID.
     * @param string $key Navigation key.
     * @param string $label Language string identifier.
     * @param string $script Plugin page filename.
     * @param string|int|null $beforekey Optional insertion position.
     */
    private static function add_link(
        navigation_node $modulenode,
        int $cmid,
        string $key,
        string $label,
        string $script,
        $beforekey
    ): void {
        if ($modulenode->get($key, navigation_node::TYPE_SETTING)) {
            return;
        }
        $node = navigation_node::create(
            get_string($label, "local_kopere_proctoring"),
            new moodle_url("/local/kopere_proctoring/" . $script, ["cmid" => $cmid]),
            navigation_node::TYPE_SETTING,
            null,
            $key,
            new pix_icon("i/report", "")
        );
        $modulenode->add_node($node, $beforekey);
    }
}
