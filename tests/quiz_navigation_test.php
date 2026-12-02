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
 * Regression tests for quiz settings navigation.
 * @package   local_kopere_proctoring
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_kopere_proctoring;

use advanced_testcase;
use context_course;
use context_module;
use moodle_url;
use navigation_node;

/**
 * Verify module navigation placement and the distinct report and unlock capabilities.
 *
 * @covers \local_kopere_proctoring\quiz_navigation
 */
final class quiz_navigation_test extends advanced_testcase {
    /**
     * Create an enabled quiz with teacher and student roles.
     *
     * @return array Course, quiz, teacher, student and activity context.
     */
    private function fixture(): array {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module("quiz", ["course" => $course->id]);
        $teacher = $this->getDataGenerator()->create_user();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, "editingteacher");
        $this->getDataGenerator()->enrol_user($student->id, $course->id, "student");
        set_config("kopere_proctoring_enabled_" . $quiz->cmid, 1, "local_kopere_proctoring");
        return [$course, $quiz, $teacher, $student, context_module::instance($quiz->cmid)];
    }

    /**
     * Reproduce the settings branch structure used by classic and secondary navigation.
     *
     * @param bool $edit Whether the edit node is present.
     * @return array Root and module settings branch.
     */
    private function settings_tree(bool $edit = true): array {
        $root = navigation_node::create("Settings");
        $module = $root->add("Quiz settings", null, navigation_node::TYPE_SETTING, null, "modulesettings");
        if ($edit) {
            $module->add("Edit", null, navigation_node::TYPE_SETTING, null, "modedit");
        }
        $module->add("Other", null, navigation_node::TYPE_SETTING, null, "other");
        return [$root, $module];
    }

    /**
     * Both authorized links belong inside modulesettings, with correct URLs and stable order.
     */
    public function test_teacher_links_are_activity_children(): void {
        [, $quiz, $teacher, , $context] = $this->fixture();
        $this->setUser($teacher);
        [$root, $module] = $this->settings_tree();
        quiz_navigation::extend($root, $context);
        quiz_navigation::extend($root, $context);

        $this->assertSame(
            ["modedit", "kopere_proctoring_report", "kopere_proctoring_unlock", "other"],
            array_values($module->get_children_key_list())
        );
        $links = [
            "kopere_proctoring_report" => ["report.php", "report_title"],
            "kopere_proctoring_unlock" => ["blocked-attempts.php", "unlock_page_title"],
        ];
        foreach ($links as $key => [$script, $label]) {
            $this->assertFalse((bool)$root->get($key));
            $node = $module->get($key, navigation_node::TYPE_SETTING);
            $this->assertInstanceOf(navigation_node::class, $node);
            $this->assertSame(get_string($label, "local_kopere_proctoring"), $node->text);
            $this->assertSame(
                (new moodle_url("/local/kopere_proctoring/" . $script, ["cmid" => $quiz->cmid]))->out(false),
                $node->action->out(false)
            );
        }
    }

    /**
     * Administrators can see both links even without an edit node to anchor insertion.
     */
    public function test_admin_without_edit_node(): void {
        [, , , , $context] = $this->fixture();
        $this->setAdminUser();
        [$root, $module] = $this->settings_tree(false);
        quiz_navigation::extend($root, $context);
        $this->assertSame(
            ["kopere_proctoring_report", "kopere_proctoring_unlock", "other"],
            array_values($module->get_children_key_list())
        );
    }

    /**
     * A teacher with report permission but without unlock permission sees only the report.
     */
    public function test_report_only_permission(): void {
        global $DB;
        [, , $teacher, , $context] = $this->fixture();
        $roleid = $DB->get_field("role", "id", ["shortname" => "editingteacher"], MUST_EXIST);
        assign_capability("local/kopere_proctoring:unlockattempts", CAP_PROHIBIT, $roleid, $context->id);
        $this->setUser($teacher);
        [$root, $module] = $this->settings_tree();
        quiz_navigation::extend($root, $context);
        $this->assertInstanceOf(navigation_node::class, $module->get("kopere_proctoring_report"));
        $this->assertFalse((bool)$module->get("kopere_proctoring_unlock"));
    }

    /**
     * Unlock permission alone is insufficient for either link.
     */
    public function test_unlock_only_permission(): void {
        global $DB;
        [, , $teacher, , $context] = $this->fixture();
        $roleid = $DB->get_field("role", "id", ["shortname" => "editingteacher"], MUST_EXIST);
        assign_capability("mod/quiz:viewreports", CAP_PROHIBIT, $roleid, $context->id);
        $this->setUser($teacher);
        [$root, $module] = $this->settings_tree();
        quiz_navigation::extend($root, $context);
        $this->assertSame(["modedit", "other"], array_values($module->get_children_key_list()));
    }

    /**
     * Students, disabled quizzes, other activities and missing branches must not expose links.
     */
    public function test_ineligible_contexts_do_not_add_links(): void {
        [$course, $quiz, $teacher, $student, $context] = $this->fixture();
        $this->setUser($student);
        [$root, $module] = $this->settings_tree();
        quiz_navigation::extend($root, $context);
        $this->assertSame(["modedit", "other"], array_values($module->get_children_key_list()));

        $this->setUser($teacher);
        set_config("kopere_proctoring_enabled_" . $quiz->cmid, 0, "local_kopere_proctoring");
        quiz_navigation::extend($root, $context);
        $this->assertSame(["modedit", "other"], array_values($module->get_children_key_list()));

        $this->setAdminUser();
        $page = $this->getDataGenerator()->create_module("page", ["course" => $course->id]);
        set_config("kopere_proctoring_enabled_" . $page->cmid, 1, "local_kopere_proctoring");
        quiz_navigation::extend($root, context_module::instance($page->cmid));
        quiz_navigation::extend($root, context_course::instance($course->id));
        $this->assertSame(["modedit", "other"], array_values($module->get_children_key_list()));

        set_config("kopere_proctoring_enabled_" . $quiz->cmid, 1, "local_kopere_proctoring");
        $emptyroot = navigation_node::create("Settings");
        quiz_navigation::extend($emptyroot, $context);
        $this->assertEmpty($emptyroot->get_children_key_list());
    }
}
