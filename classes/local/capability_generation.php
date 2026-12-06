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
 * The site-wide generation of role definitions and overrides the per-user entries were built under.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

/**
 * One value that moves whenever a role's capabilities change anywhere on the site.
 *
 * The calendarstrip and news entries hold answers decided by capabilities read at their build
 * (mod/<x>:view, mod/assign:grade, viewhiddenactivities, ignoreavailabilityrestrictions, viewhiddengroups,
 * viewhiddencategories, viewcourselist). A change of one user's roles drops that user's entries
 * ({@see \block_compass\observer::access_changed()}); a change of what a role allows, at the system
 * context or as an override anywhere, changes it for every holder at once and names no user. So each
 * entry records the generation read before its build, and is_fresh() refuses an entry of another one
 * ({@see calendar_cache::is_fresh()}, {@see news_cache::is_fresh()}).
 *
 * Core raises capability_assigned and capability_unassigned once per capability (a role saved from
 * its definition page raises one per changed row, outside any transaction) and role_deleted once
 * ({@see \block_compass\observer::capabilities_changed()}). The value is written at the first of them
 * in a process, at once, so another node's next read sees it; and once more when the process ends, so
 * an entry another request built between the first change and the last one of the same save, under
 * the value of the first write, is refused as well. Two writes per process at most, however many
 * capabilities the save changed. Nothing is written during the initial install or an upgrade: core
 * assigns every capability of every plugin then, and the upgrade purges every cache anyway.
 *
 * Store: a config value of this plugin (shared: the config table, served by core's config cache in
 * MUC, which set_config() invalidates on every node). Reading it is part of get_config('block_compass'),
 * which {@see config} reads on every call already: no read of its own while that cache is warm, one
 * after a bump. The value is a random token, never a counter: two nodes bumping at once must not both
 * write the same next number and leave an entry built between them current.
 *
 * Cluster: the "already bumped" flag is per process, held by core's DI container (reset between
 * PHPUnit tests); it only saves writes, and nothing decides anything from it.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class capability_generation {
    /** @var string The config name under this plugin. */
    public const NAME = 'capgeneration';

    /** @var bool Whether this process has bumped the value once already. */
    private bool $bumped = false;

    /**
     * The process's instance, from core's DI container.
     *
     * @return self
     */
    public static function instance(): self {
        return \core\di::get(self::class);
    }

    /**
     * The generation now: an empty string until the first bump.
     *
     * @return string
     */
    public static function current(): string {
        return (string) get_config('block_compass', self::NAME);
    }

    /**
     * A role's capabilities changed: move the generation, at most once now and once at the end of the process.
     *
     * @return void
     */
    public function bump(): void {
        global $CFG;

        if (during_initial_install() || !empty($CFG->upgraderunning) || $this->bumped) {
            return;
        }
        $this->bumped = true;
        self::write();
        \core_shutdown_manager::register_function([self::class, 'write']);
    }

    /**
     * Write a new generation.
     *
     * @return void
     */
    public static function write(): void {
        set_config(self::NAME, random_string(20), 'block_compass');
    }
}
