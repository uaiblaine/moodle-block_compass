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

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The block's link buttons carry no underline, at rest or hovered, in either colour mode (the Design System's D175,
 * D176), read from the stylesheet and the client's sources.
 *
 * They are actions that stand on their own, never a link inside prose: WCAG 1.4.1 asks a cue other than colour only of
 * the latter, so the pointer changes their ink instead and the focus ring marks the keyboard. Core's dark mode
 * underlines a .btn-link of the page's regions, and Bootstrap underlines it on hover, so each kind has a selector under
 * the two ids of the page and one of its own for Boost's block drawer.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class link_buttons_css_test extends \advanced_testcase {
    /** @var string The two ids every page's content sits under. */
    private const PAGE = '#page-wrapper #page ';

    /** @var string[] The kinds painted as links: the ink changes on hover. */
    private const LINKS = ['compass-linkbtn', 'compass-showmore', 'compass-strip-more'];

    /** @var string[] The icon-only kinds: the ink is their own rules', only the underline goes. */
    private const ICONS = ['compass-star', 'compass-archive'];

    /**
     * The stylesheet's rules, comments removed.
     *
     * @return array A list of [selectors, declarations as one normalised string].
     */
    private function rules(): array {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/styles.css');
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        preg_match_all('/([^{}]+)\{([^{}]*)\}/s', $css, $matches, PREG_SET_ORDER);
        $rules = [];
        foreach ($matches as $match) {
            $selectors = array_map(
                static fn(string $selector): string => trim((string) preg_replace('/\s+/', ' ', $selector)),
                explode(',', $match[1])
            );
            $rules[] = [$selectors, trim((string) preg_replace('/\s+/', ' ', $match[2]))];
        }
        $this->assertGreaterThanOrEqual(300, count($rules), 'Precondition: the stylesheet was read.');

        return $rules;
    }

    /**
     * The one rule whose selector list holds a selector, as [selectors, body].
     *
     * @param string $selector One selector, as written in the stylesheet.
     * @return array The rule's list and its body.
     */
    private function rule_of(string $selector): array {
        $found = array_values(array_filter(
            $this->rules(),
            static fn(array $rule): bool => in_array($selector, $rule[0], true)
        ));
        $this->assertCount(1, $found, "Precondition: exactly one rule lists {$selector}.");

        return $found[0];
    }

    /**
     * The selectors of a kind in every spelling the rule needs: under the page's two ids and bare, at rest and in the
     * two states that change the look.
     *
     * @param string $class The kind's class.
     * @return array The keys 'pagerest', 'pagehover', 'pagefocus', 'rest', 'hover', 'focus'.
     */
    private static function spellings(string $class): array {
        $bare = ".block_compass .{$class}";

        return [
            'pagerest' => self::PAGE . $bare,
            'pagehover' => self::PAGE . $bare . ':hover',
            'pagefocus' => self::PAGE . $bare . ':focus',
            'rest' => $bare,
            'hover' => $bare . ':hover',
            'focus' => $bare . ':focus',
        ];
    }

    /**
     * Every .btn-link the client draws, and the Clear all button, is a kind the rules list.
     *
     * The scan reads the templates, the client's sources and the classes for the word btn-link on any line, in any
     * spelling of a class attribute, and takes the kind from the block's own class on the same line.
     *
     * @return void
     */
    public function test_every_link_button_the_block_draws_is_in_the_lists(): void {
        $root = dirname(__DIR__, 2);
        $found = 0;
        $clearall = 0;
        foreach (['templates', 'js/esm/src', 'amd/src', 'classes'] as $dir) {
            if (!is_dir($root . '/' . $dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir));
            foreach ($iterator as $file) {
                if (!$file->isFile() || !preg_match('~\.(mustache|tsx?|js|php)$~', $file->getFilename())) {
                    continue;
                }
                foreach (file($file->getPathname()) as $number => $line) {
                    $where = substr($file->getPathname(), strlen($root) + 1) . ':' . ($number + 1);
                    if (preg_match('~[\'"{ ]compass-line-clearall[\'" }]~', $line)) {
                        $clearall++;
                    }
                    if (!preg_match('~(?<![\w-])btn-link(?![\w-])~', $line)) {
                        continue;
                    }
                    $found++;
                    $kinds = array_values(array_filter(
                        array_merge(self::LINKS, self::ICONS),
                        static fn(string $class): bool => preg_match('~(?<![\w-])' . $class . '(?![\w-])~', $line) === 1
                    ));
                    $this->assertCount(1, $kinds, "{$where} draws a btn-link of a kind the link buttons' rules do not list.");
                    $this->assert_listed($kinds[0], $where);
                }
            }
        }
        $this->assertGreaterThanOrEqual(8, $found, 'Precondition: the scan finds the btn-links the client draws today.');
        $this->assertGreaterThanOrEqual(1, $clearall, 'Precondition: the scan finds the Clear all button.');
        $this->assert_listed('compass-star', 'every star');
        $this->assert_listed('compass-archive', 'every archive control');
    }

    /**
     * A kind's selectors are in the rules that take its underline off.
     *
     * @param string $class The kind's class.
     * @param string $where What drew it, for the message.
     * @return void
     */
    private function assert_listed(string $class, string $where): void {
        $s = self::spellings($class);
        if (in_array($class, self::LINKS, true)) {
            [$rest] = $this->rule_of($s['pagerest']);
            [$state] = $this->rule_of($s['pagehover']);
            foreach (['pagerest', 'rest'] as $key) {
                $this->assertContains($s[$key], $rest, "{$where}: {$s[$key]} is in the rest rule.");
            }
            foreach (['pagehover', 'pagefocus', 'hover', 'focus'] as $key) {
                $this->assertContains($s[$key], $state, "{$where}: {$s[$key]} is in the state rule.");
            }
            return;
        }
        [$icons] = $this->rule_of($s['pagehover']);
        foreach (['pagerest', 'pagehover', 'pagefocus', 'hover', 'focus'] as $key) {
            $this->assertContains($s[$key], $icons, "{$where}: {$s[$key]} is in the icons' rule.");
        }
        [, $base] = $this->rule_of($s['rest']);
        $this->assertStringContainsString('text-decoration: none;', $base, "{$where}: the bare rule of {$class} has none.");
    }

    /**
     * The rules take the underline off at rest and hovered, change the ink of the link kinds on hover, and the token
     * they read is the family's chain.
     *
     * @return void
     */
    public function test_the_rules_have_no_underline_and_the_hover_ink(): void {
        [, $rest] = $this->rule_of(self::spellings('compass-linkbtn')['pagerest']);
        [, $state] = $this->rule_of(self::spellings('compass-linkbtn')['pagehover']);
        [, $icons] = $this->rule_of(self::spellings('compass-star')['pagehover']);
        $this->assertSame('text-decoration: none;', $rest);
        $this->assertSame('color: var(--block_compass-accent-hover); text-decoration: none;', $state);
        $this->assertSame('text-decoration: none;', $icons);
        foreach ([$rest, $state, $icons] as $body) {
            $this->assertStringNotContainsString('underline', $body);
        }
        // The icons keep their own ink: the rule that spares the underline sets no colour.
        $this->assertStringNotContainsString('color', $icons);

        $this->assertStringContainsString(
            '--block_compass-accent-hover: var(--dimensions-accent-hover, var(--bs-link-hover-color, #0c5699));',
            (string) file_get_contents(dirname(__DIR__, 2) . '/styles.css')
        );
    }

    /**
     * Each selector under the two ids outweighs core's dark-mode underline of a region's links, read from core's
     * stylesheet, and every :hover outweighs Bootstrap's .btn-link:hover; a bare selector outweighs its rest.
     *
     * @return void
     */
    public function test_the_selectors_outweigh_core_and_bootstrap(): void {
        $cores = $this->cores_dark_underline('#region-main');
        $bootstrap = self::specificity('.btn-link:hover');
        $this->assertSame([0, 2, 0], $bootstrap, 'Bootstrap\'s hover underline of a .btn-link.');
        $count = 0;
        foreach (array_merge(self::LINKS, self::ICONS, ['compass-line-clearall']) as $class) {
            $s = self::spellings($class);
            $count++;
            $this->assertGreaterThan(0, self::specificity($s['pagerest']) <=> $cores, "{$s['pagerest']} outweighs core.");
            $this->assertGreaterThan(0, self::specificity($s['pagehover']) <=> $cores, "{$s['pagehover']} outweighs core.");
            $this->assertGreaterThan(0, self::specificity($s['hover']) <=> $bootstrap, "{$s['hover']} outweighs Bootstrap.");
            $this->assertGreaterThan(
                0,
                self::specificity($s['rest']) <=> self::specificity('.btn-link'),
                "{$s['rest']} outweighs Bootstrap's underline of a .btn-link."
            );
        }
        $this->assertSame(6, $count, 'Precondition: the five kinds and Clear all.');
    }

    /**
     * Clear all has no underline at rest or hovered, the body ink at rest and the brand's ink under the pointer, and
     * its twin under the two ids outweighs core's dark-mode underline.
     *
     * @return void
     */
    public function test_clear_all_is_a_link_button_without_underline(): void {
        $s = self::spellings('compass-line-clearall');
        [, $rest] = $this->rule_of($s['rest']);
        $this->assertStringContainsString('color: var(--block_compass-ink);', $rest);
        $this->assertStringContainsString('text-decoration: none;', $rest);
        $this->assertStringNotContainsString('underline', $rest);

        [$listed, $twin] = $this->rule_of($s['pagerest']);
        $this->assertSame([$s['pagerest']], $listed);
        $this->assertSame('text-decoration: none;', $twin);

        [$hovered, $hover] = $this->rule_of($s['hover']);
        $this->assertSame([$s['hover'], $s['pagehover']], $hovered);
        $this->assertSame('color: var(--block_compass-brand-ink); text-decoration: none;', $hover);

        $cores = $this->cores_dark_underline('#region-main');
        $this->assertGreaterThan(0, self::specificity($s['pagerest']) <=> $cores);
        $this->assertGreaterThan(0, self::specificity($s['pagehover']) <=> self::specificity($s['pagerest']));
    }

    /**
     * A selector's specificity as [ids, classes, elements]: an attribute and a pseudo-class count as a class, a :not()
     * counts as its argument, and the universal selector and the combinators count nothing.
     *
     * @param string $selector One complex selector, no list.
     * @return int[]
     */
    private static function specificity(string $selector): array {
        $total = [0, 0, 0];
        while (preg_match('~:not\(([^()]*)\)~', $selector, $not)) {
            $inner = self::specificity($not[1]);
            foreach ($inner as $i => $count) {
                $total[$i] += $count;
            }
            $selector = str_replace($not[0], ' ', $selector);
        }
        $selector = (string) preg_replace('~\[[^\]]*\]~', ' .attr ', $selector);
        $total[0] += preg_match_all('~#[\w-]+~', $selector);
        $total[1] += preg_match_all('~\.[\w-]+|:(?!:)[\w-]+~', $selector);
        $total[2] += preg_match_all('/(?:^|[\s>+~])([a-z][\w-]*)/i', $selector);

        return $total;
    }

    /**
     * The weight of core's dark-mode underline of a region's links, read from core's stylesheet in either spelling 5.3
     * has shipped, as the heavier, today's selector weighs: the weight a plugin rule must outweigh on any 5.3 core.
     *
     * Core's rule (theme/boost/scss/moodle/dark.scss) underlines the links of #page-header, #region-main and
     * #page-footer. Up to 5.3.1+ of 2026-11-17 it spared every .btn, at (1,6,1); from 5.3.1+ of 2026-12-03 it spares a
     * .btn but a .btn-link, and a .btn-icon, at (1,8,1), and underlines a button.btn-link at (1,7,1) as well. Moodle 5.2
     * and older have no dark mode: the file is absent there and the weight is the constant.
     *
     * @param string $region The id core's rule names, with its '#'.
     * @return array The three counts of today's selector under that id, ids first: [1, 8, 1].
     */
    private function cores_dark_underline(string $region): array {
        global $CFG;
        $new = 'a:not(.btn:not(.btn-link)):not(.nav-link):not(.dropdown-item):not(.list-group-item):not(.page-link)'
            . ':not(.btn-icon)';
        $path = $CFG->dirroot . '/theme/boost/scss/moodle/dark.scss';
        $this->assertSame([0, 2, 0], self::specificity(':not(.btn:not(.btn-link))'), 'A nested :not() counts its argument.');
        $cores = self::specificity('[data-bs-theme="dark"] ' . $region . ' ' . $new);
        $this->assertSame([1, 8, 1], $cores, 'The helper reads core\'s weight as a browser does.');
        if (!file_exists($path)) {
            $this->assertFileDoesNotExist($path, 'No dark mode before 5.3: the weight is the constant.');
            return $cores;
        }

        $core = (string) file_get_contents($path);
        $old = 'a:not(.btn):not(.nav-link):not(.dropdown-item):not(.list-group-item):not(.page-link)';
        $spelt = [
            $old . " {\n            text-decoration: underline;",
            "a:not(.btn:not(.btn-link)),\n        button.btn-link {\n"
                . "            &:not(.nav-link):not(.dropdown-item):not(.list-group-item):not(.page-link):not(.btn-icon) {\n"
                . "                text-decoration: underline;",
        ];
        $this->assertTrue(
            str_contains($core, $spelt[0]) || str_contains($core, $spelt[1]),
            "Precondition: core's dark-mode underline of links, in one of the two spellings 5.3 has shipped."
        );
        $this->assertStringContainsString("    {$region},\n", $core, "Precondition: core's rule reaches {$region}.");
        $this->assertSame([1, 6, 1], self::specificity('[data-bs-theme="dark"] ' . $region . ' ' . $old));

        return $cores;
    }
}
