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

namespace block_compass\local;

use advanced_testcase;
use core_cache\cache;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The TTL that bounds a re-store of a pre-commit read in the three shared course layers.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class cache_definitions_test extends advanced_testcase {
    /**
     * The definitions of db/caches.php.
     *
     * @return array
     */
    private function definitions(): array {
        global $CFG;

        $definitions = [];
        require($CFG->dirroot . '/blocks/compass/db/caches.php');

        return $definitions;
    }

    /**
     * The setting that tells administrators which caches to map names every definition, in both languages, and
     * so does the README.
     *
     * An unnamed one stays on the file store of each web node, where a delete on one node is not seen by the next.
     *
     * @return void
     */
    public function test_every_definition_is_named_where_an_administrator_maps_them(): void {
        $root = dirname(__DIR__, 2);
        $names = array_keys($this->definitions());
        $this->assertNotEmpty($names);
        $texts = ['README' => (string) file_get_contents($root . '/README.md')];
        foreach (['en', 'pt_br'] as $lang) {
            $string = [];
            if (is_readable("{$root}/lang/{$lang}/block_compass.php")) {
                require("{$root}/lang/{$lang}/block_compass.php");
                $texts[$lang] = $string['cachestores_desc'];
            }
        }
        $this->assertArrayHasKey('en', $texts);
        foreach ($texts as $where => $text) {
            $unnamed = array_filter($names, fn(string $name): bool => !preg_match("/\\b{$name}\\b/", $text));
            $this->assertSame([], array_values($unnamed), "{$where} does not name every cache definition.");
        }
    }

    /**
     * The three layers every reader fills on a miss.
     *
     * @return array
     */
    public static function layers(): array {
        return ['coursemeta' => ['coursemeta'], 'categorymeta' => ['categorymeta'], 'coursefields' => ['coursefields']];
    }

    /**
     * Each of the three layers declares a 600-second TTL (ADR-001, amendment of 2026-11-14).
     *
     * @param string $area The definition.
     * @return void
     */
    #[DataProvider('layers')]
    public function test_the_shared_course_layers_carry_a_ttl_of_ten_minutes(string $area): void {
        $definitions = $this->definitions();

        $this->assertArrayHasKey($area, $definitions);
        $this->assertSame(600, $definitions[$area]['ttl']);
    }

    /**
     * An entry older than the TTL is a miss and the next read refills it from the row.
     *
     * Core's clock for a TTL is cache::now(), fixed at the first call of the request; the test moves it
     * and drops the static copy, which core never checks against the TTL. The clock moves from the real
     * time, by twice the TTL: the file store of the test site compares the file's modification time, which
     * is real, and core's clock may have been fixed by a test that ran minutes earlier, so one second past
     * the TTL on core's clock is still a hit for an entry written a second after that clock was fixed.
     * Control: before the TTL the same read is a hit at zero database reads.
     *
     * @return void
     */
    public function test_an_entry_older_than_the_ttl_is_refilled(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $courseid = (int) $course->id;
        $coursemeta = cache::make('block_compass', 'coursemeta');
        $coursemeta->purge();
        course_meta::get_many([$courseid]);
        $this->forget_static_copies();

        $meter = budget::start();
        course_meta::get_many([$courseid]);
        $this->assertSame(0, $meter->reads(), 'Control: inside the TTL the entry is a hit.');

        $property = new \ReflectionProperty(cache::class, 'now');
        $original = $property->getValue();
        $property->setValue(null, microtime(true) + 1200);
        try {
            $this->forget_static_copies();
            $meter = budget::start();
            $entries = course_meta::get_many([$courseid]);
            $this->assertSame(1, $meter->reads(), 'Past the TTL the entry is refilled from the row.');
            $this->assertArrayHasKey($courseid, $entries);
        } finally {
            $property->setValue(null, $original);
        }
    }

    /**
     * Drop the per-process copies of the layer, which hold the unwrapped value and ignore the TTL.
     *
     * @return void
     */
    private function forget_static_copies(): void {
        \core_cache\factory::reset();
    }
}
