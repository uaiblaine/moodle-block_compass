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
 * ({@see \block_compass\observer::capabilities_changed()}). The value is written at once, so another
 * node's next read sees it, at every change that comes a second or more after this process's last write
 * (COOLDOWN): a save of many capabilities, raised within a second, writes once, and a long process (cron
 * with keepalive, a sync script) still moves the value for a revocation an hour after an earlier one,
 * which a once-per-process write never did. It is written once more when the process ends, so an entry
 * another request built under the last write while a change of the same second followed is refused as
 * well; until then, that entry's window is the changes of one second after a write. Nothing is written
 * during the initial install or an upgrade: core assigns every capability of every plugin then, and the
 * upgrade purges every cache anyway.
 *
 * Store: a config value of this plugin (shared: the config table, served by core's config cache in
 * MUC, which set_config() invalidates on every node). Reading it is part of get_config('block_compass'),
 * which {@see config} reads on every call already: no read of its own while that cache is warm, one
 * after a bump. The value is a random token, never a counter: two nodes bumping at once must not both
 * write the same next number and leave an entry built between them current.
 *
 * Cluster: the last write's second and the shutdown registration are per process, held by core's DI
 * container (reset between PHPUnit tests); they only save writes, and nothing decides anything from them.
 * The time is core's clock (\core\clock), so a test can freeze and move it.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class capability_generation {
    /** @var string The config name under this plugin. */
    public const NAME = 'capgeneration';

    /** @var int Seconds after a write in which a further change of the same process writes nothing more now. */
    public const COOLDOWN = 1;

    /** @var int|null The clock's second of this process's last write; null before the first. */
    private ?int $writtenat = null;

    /** @var bool Whether this process has registered the write at its end. */
    private bool $registered = false;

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
     * A role's capabilities changed: move the generation now, unless this process wrote it less than COOLDOWN
     * seconds ago, and once more at the end of the process.
     *
     * @return void
     */
    public function bump(): void {
        global $CFG;

        if (during_initial_install() || !empty($CFG->upgraderunning)) {
            return;
        }
        $now = \core\di::get(\core\clock::class)->time();
        // A clock set back (a frozen test clock moved, NTP) is no reason to hold a write: only the same
        // forward window is.
        if ($this->writtenat !== null && $now >= $this->writtenat && $now - $this->writtenat < self::COOLDOWN) {
            return;
        }
        $this->writtenat = $now;
        self::write();
        if (!$this->registered) {
            $this->registered = true;
            \core_shutdown_manager::register_function([self::class, 'write']);
        }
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
