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
 * Source rules of the client's half of a course locked in a program.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Where a row leads, the Programs scope and the locked pill, read from the sources: no JavaScript runner holds them.
 *
 * One function decides where every tier 3 row leads (js/esm/src/rowlink.ts): a locked row leads to its program page,
 * and only to one of this site's; a released row under the Programs scope leads where the owner's open decision says,
 * the course until they answer. The Programs scope is drawn only for a viewer the payload says has programs, and falls
 * back to All when a remembered one outlives their programs. A locked row is not enrolled, so it gets no progress, no
 * star and no archive action, and its pill is the scheduled triple.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class program_client_rules_test extends advanced_testcase {
    /**
     * One file of the plugin.
     *
     * @param string $path The path under the plugin root.
     * @return string Its contents.
     */
    private function source(string $path): string {
        $file = dirname(__DIR__, 2) . '/' . $path;
        $this->assertFileExists($file);

        return file_get_contents($file);
    }

    /**
     * A locked row leads to the program page the server sent, only when it is this site's; a released row under
     * the Programs scope leads to the course until the owner decides otherwise.
     *
     * @return void
     */
    public function test_a_locked_row_leads_to_its_program_page_on_this_site_alone(): void {
        $source = $this->source('js/esm/src/rowlink.ts');

        $this->assertStringContainsString("export const RELEASED_UNDER_PROGRAMS: string = 'course';", $source);
        $this->assertStringContainsString('const root = ' . chr(96) . '${window.M.cfg.wwwroot}/' . chr(96) . ';', $source);
        $this->assertStringContainsString(
            "return row.purl !== undefined && row.purl.startsWith(root) ? row.purl : null;",
            $source
        );
        $this->assertStringContainsString("if (row.lock !== undefined && program !== null) {\n        return program;", $source);
        $this->assertStringContainsString(
            "if (scope === 'programs' && program !== null && RELEASED_UNDER_PROGRAMS === 'program') {",
            $source
        );
    }

    /**
     * Every surface that links a row asks rowUrl(), and none builds the course or enrolment address itself.
     *
     * @return void
     */
    public function test_every_row_link_comes_from_row_url(): void {
        foreach (['Row.tsx', 'RowCard.tsx'] as $file) {
            $source = $this->source('js/esm/src/' . $file);
            $this->assertStringContainsString('const url = rowUrl(row, scope);', $source, $file);
            $this->assertStringNotContainsString('/course/view.php?id=', $source, $file);
            $this->assertStringNotContainsString('/enrol/index.php?id=', $source, $file);
        }
        $explore = $this->source('js/esm/src/Explore.tsx');
        $this->assertStringContainsString('url: rowUrl(row, scope)}', $explore);
        $this->assertStringNotContainsString('/course/view.php?id=', $explore);
    }

    /**
     * A locked row is not enrolled, so it gets no progress, star or archive action and the favourites chip leaves it
     * out, as the server's does; the Programs chip keeps the rows that carry a program page.
     *
     * @return void
     */
    public function test_a_locked_row_is_not_enrolled_and_the_chip_keeps_program_rows(): void {
        $source = $this->source('js/esm/src/filter.ts');

        $this->assertMatchesRegularExpression('/export const isEnrolled = [^;]*row\.lock === undefined/s', $source);
        $this->assertStringContainsString("if (chip === 'programs') {\n        return row.prog;", $source);
        $explore = $this->source('js/esm/src/Explore.tsx');
        $this->assertSame(2, substr_count($explore, "prog: row.purl !== undefined,\n        lock: row.lock,"));
    }

    /**
     * The Programs scope is drawn only for a viewer with programs, and a remembered one without them falls back to
     * All.
     *
     * @return void
     */
    public function test_the_programs_scope_follows_the_payload(): void {
        $source = $this->source('js/esm/src/Explore.tsx');

        $this->assertStringContainsString("const programs = !!data?.programs;", $source);
        $this->assertStringContainsString("(key !== 'programs' || programs)", $source);
        $this->assertStringContainsString(
            "if (data !== null && !programs && scope === 'programs') {\n            chooseCriteria('all', star);",
            $source
        );
    }

    /**
     * The locked pill says "not yet released" with its own class, painted with the scheduled triple, and its meta
     * line says when or after what.
     *
     * @return void
     */
    public function test_the_locked_pill_and_its_meta_line(): void {
        $pill = $this->source('js/esm/src/StatePill.tsx');
        $this->assertStringContainsString('compass-state compass-state-locked', $pill);
        $this->assertStringContainsString('{labels.state_locked}', $pill);
        $css = $this->source('styles.css');
        $this->assertStringContainsString(
            ".block_compass .compass-state-scheduled,\n.block_compass .compass-state-locked {\n"
                . "    border-color: var(--block_compass-scheduled-edge);",
            $css
        );
        foreach (['Row.tsx', 'RowCard.tsx'] as $file) {
            $this->assertStringContainsString(
                "meta = row.lock === '' ? labels.lockedmeta_step : fill(labels.lockedmeta_until, row.lock);",
                $this->source('js/esm/src/' . $file),
                $file
            );
        }
    }
}
