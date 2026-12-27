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

use basic_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * What tier 3 does with the filter bar's choices, pinned by reading the client (ADR-015, ADR-023, ADR-031).
 *
 * The bar itself is the family's (js/esm/src/dimensionskit, a generated copy): how it draws, folds and moves the
 * keyboard is tested in local_dimensionskit, and what this block tells it in js/esm/tests/ExploreBar.test.tsx. What is
 * left here is Explore.tsx's: what a choice asks the server, how the rows follow it and what is remembered. Each method
 * names the change that must redden it, and mutations/gates.conf makes that change.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class filter_line_rules_test extends basic_testcase {
    /**
     * One client source, whole.
     *
     * @param string $name File name under js/esm/src.
     * @return string Its contents.
     */
    private function source(string $name): string {
        $contents = file_get_contents(dirname(__DIR__, 2) . '/js/esm/src/' . $name);
        $this->assertNotFalse($contents, $name);

        return $contents;
    }

    /**
     * The stylesheet with its comments removed: comments are prose and may name what the rules forbid.
     *
     * @return string The stylesheet.
     */
    private function css(): string {
        return preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(dirname(__DIR__, 2) . '/styles.css'));
    }

    /**
     * The stylesheet's rules, comments removed, in source order; an @media block's rules on their own.
     *
     * @return array A list of [selector list, declaration body].
     */
    private function rules(): array {
        preg_match_all('/([^{}]+)\{([^{}]*)\}/s', $this->css(), $matches, PREG_SET_ORDER);
        $rules = [];
        foreach ($matches as $match) {
            $rules[] = [trim(preg_replace('/\s+/', ' ', $match[1])), $match[2]];
        }

        return $rules;
    }

    /**
     * The body of the first rule whose selector list is exactly the one given (an @media rule of the same
     * selector comes later).
     *
     * @param string $selector The selector list, its whitespace collapsed.
     * @return string The declarations.
     */
    private function rule(string $selector): string {
        $found = array_values(array_filter($this->rules(), static fn(array $rule): bool => $rule[0] === $selector));
        $this->assertNotEmpty($found, "the stylesheet has no rule {$selector}");

        return $found[0][1];
    }

    /**
     * The text from one marker to the next occurrence of another.
     *
     * @param string $source The file.
     * @param string $start The text the slice starts with.
     * @param string $end The text that ends it.
     * @return string The slice.
     */
    private function slice(string $source, string $start, string $end): string {
        $from = strpos($source, $start);
        $this->assertNotFalse($from, "{$start} not found");
        $to = strpos($source, $end, $from + strlen($start));
        $this->assertNotFalse($to, "{$end} not found after {$start}");

        return substr($source, $from, $to - $from);
    }

    /**
     * Favourites are a pressed toggle ANDed with the scope, never one of its values (ADR-015 decision 1).
     *
     * Changes that must make it fail: the star keeping a course the
     * favourites chip would not (an application, a later start), the criteria ORing the star, or the
     * scope's vocabulary taking favourites back.
     *
     * @return void
     */
    public function test_the_star_is_a_pressed_toggle_anded_with_the_scope(): void {
        $filter = $this->source('filter.ts');
        $this->assertStringContainsString(
            "export const passesStar = (star: boolean, row: RowFacts): boolean => !star || passesChip('favourites', row);",
            $filter
        );
        $this->assertMatchesRegularExpression(
            '/passesChip\(criteria\.scope, row\)\s*&& passesStar\(criteria\.star, row\)\s*&& passesSelection/',
            $filter,
            'the criteria do not AND the scope, the star and the selection'
        );
        $this->assertStringContainsString(
            "const SCOPES = ['all', 'new', 'pending', 'scheduled', 'programs'];",
            $this->source('Explore.tsx')
        );
    }

    /**
     * The preview lights the rows it holds and asks the server nothing.
     *
     * Contract section 6, ADR-015 decision 6. Which pointer previews is the bar's. Changes that must make it fail: the
     * preview reaching the repository, or no longer marking the rows.
     *
     * @return void
     */
    public function test_the_preview_marks_the_rows_and_asks_nothing(): void {
        $preview = $this->slice($this->source('Explore.tsx'), 'const preview = useCallback(', '}, [scope, star, selection, held');
        $this->assertDoesNotMatchRegularExpression(
            '/\b(getInventory|getInventoryRows|searchInventory|setExplorePreference)\(/',
            $preview
        );
        $this->assertStringContainsString("node.classList.toggle('compass-preview-lit', keep);", $preview);
        $this->assertStringContainsString("node.classList.toggle('compass-preview-dim', !keep);", $preview);
    }

    /**
     * The preview's dim remaps the text token and never fades with opacity.
     *
     * Changes that must make it fail: opacity on a lit or dimmed row or card, or the dim no longer
     * remapping the text.
     *
     * @return void
     */
    public function test_the_preview_dim_remaps_the_text_and_never_fades(): void {
        preg_match_all('/([^{}]+)\{([^{}]*)\}/s', $this->css(), $rules, PREG_SET_ORDER);
        $read = 0;
        foreach ($rules as [, $selector, $body]) {
            if (!preg_match('/\.compass-preview-(lit|dim)\b/', $selector)) {
                continue;
            }
            $read++;
            $this->assertDoesNotMatchRegularExpression(
                '/(?<![-\w])opacity\s*:/',
                $body,
                trim($selector) . ' fades with opacity'
            );
            if (str_contains($selector, 'compass-preview-dim')) {
                $this->assertMatchesRegularExpression('/(?<![-\w])color:\s*var\(--block_compass-ink-dim\)/', $body);
            }
        }
        $this->assertSame(2, $read, 'the lit and the dim rules were not both read');
    }

    /**
     * Paged mode asks for no page that it knows keeps nothing: the star with Awaiting or Scheduled.
     *
     * Non-negotiable 5 and ADR-015 decision 4: the favourites chip keeps only a course the learner
     * can enter, so the pair is empty by construction, and the browser says so without a request. The
     * server is told the star's chip, or else the scope's.
     *
     * Changes that must make it fail: the fetch effect asking with the pair in force, or the server told
     * the scope while the star is pressed.
     *
     * @return void
     */
    public function test_paged_mode_asks_nothing_for_a_pair_that_keeps_nothing(): void {
        $explore = $this->source('Explore.tsx');

        $this->assertStringContainsString("const keepsnothing = star && (scope === 'pending' || scope === 'scheduled');", $explore);
        $this->assertStringContainsString("const serverchip = star ? 'favourites' : scope;", $explore);
        $this->assertStringContainsString(
            'if (!open[group.id] || page.loading || page.failed || (paged && keepsnothing)) {',
            $explore
        );
        $this->assertStringContainsString('paged ? serverchip : \'all\',', $explore);
    }

    /**
     * A pending-notice link with the feature off opens All: the bar does not draw that scope cell.
     *
     * Changes that must make it fail: the link pressing a pending scope the bar has no cell for.
     *
     * @return void
     */
    public function test_a_pending_link_with_the_feature_off_opens_all(): void {
        $explore = $this->source('Explore.tsx');
        $this->assertStringContainsString(
            "value === 'pending' && !config.pendingenabled ? 'all' : value",
            $explore
        );
    }

    /**
     * Paged mode never writes the grouping, and the toolbar's two choices are remembered with the rest (ADR-025).
     *
     * Paged mode is always grouped, so the stored grouping is kept for the day the list is held whole again.
     *
     * Changes that must make it fail: the stored grouping written or drawn while paged, a member of the remembered
     * toolbar dropped.
     *
     * @return void
     */
    public function test_paged_mode_keeps_the_stored_grouping(): void {
        $explore = $this->source('Explore.tsx');
        $this->assertMatchesRegularExpression(
            '/const chooseGroup = \(value: string\): void => \{\s*if \(paged\) \{\s*return;\s*\}\s*setGroup\(value\);/',
            $explore,
            'paged mode writes the grouping'
        );
        $this->assertStringContainsString("const grouped = paged ? hits === null && !searchlost : group === 'category';", $explore);
        $this->assertStringContainsString(
            'const state: ExploreState = {group, sort, scope, star, cf: selection, panel: panelopen};',
            $explore,
            'the grouping is not remembered'
        );
        $this->assertStringContainsString('explore: {group, sort, scope, star, cf: selection, panel: panelopen},', $explore);
        $this->assertStringContainsString('group: config.explore.group,', $explore, 'the remembered copy has no grouping');
    }

    /**
     * Sort by orders every list the browser holds, inside each group as over the flat list (ADR-025).
     *
     * One comparator (rowOrder()) for the flat list and for each group's rows in full mode: by name, or by the last
     * access, newest first, a course never opened last and a tie by name. The archive and the Hidden group, held once
     * fetched, follow it too. By name a group keeps the server's order, which is the same. Paged mode sends the sort
     * with every page, and a change asks for the open groups again.
     *
     * Changes that must make it fail: a group's rows left in the server's order by recency, the tie by name dropped,
     * the flat list sorted by another comparator, the sort no longer sent with a page or a change not refetching.
     *
     * @return void
     */
    public function test_the_sort_orders_inside_each_group_as_over_the_flat_list(): void {
        $explore = $this->source('Explore.tsx');
        $order = $this->slice($explore, 'const rowOrder = ', "\n};\n");
        $this->assertMatchesRegularExpression(
            "/return sort === 'recent'\\s*\\? \\(a, b\\) => \\(\\(b\\.opened \\|\\| 0\\) - \\(a\\.opened \\|\\| 0\\)\\) "
                . '\\|\\| byname\\(a, b\\)\\s*: byname;/',
            $order,
            'recency: newest first, never opened last, a tie by name'
        );
        $this->assertStringContainsString('const order = useMemo(() => rowOrder(sort, normalised), [sort, normalised]);', $explore);
        $this->assertStringContainsString('Array.from(visible.values()).flat().sort(order)', $explore, 'the flat list\'s order');
        $this->assertStringContainsString(
            "const ordered = sort === 'recent' ? [...rows].sort(order) : rows;",
            $explore,
            'a group\'s rows by recency'
        );
        $this->assertStringContainsString(
            "rows: sort === 'recent' ? [...fetched].sort(order) : fetched,",
            $explore,
            'the archive\'s and the Hidden group\'s rows by recency'
        );
        $this->assertStringContainsString("paged ? sort : 'name',", $explore, 'a page in the server\'s order for the sort');
        $this->assertMatchesRegularExpression(
            '/if \(paged && value !== sort\) \{\s*resetGroups\(\);/',
            $explore,
            'a sort change leaves the open groups in the old order'
        );
    }

    /**
     * A suggestion's count is the count without the typed text, because choosing it empties the field.
     *
     * Contract section 3. Changes that must make it fail: the suggestions counted under the applied
     * query, or a chosen filter leaving the text in the field.
     *
     * @return void
     */
    public function test_a_suggestion_counts_without_the_typed_text(): void {
        $explore = $this->source('Explore.tsx');
        $this->assertStringContainsString("const untyped = useMemo(() => countFacets(''), [countFacets]);", $explore);
        $this->assertStringContainsString('untyped={untyped}', $explore, 'the bar is not handed those counts');
        $this->assertMatchesRegularExpression(
            "/const eraseQuery = .*?setQuery\\(''\\);\\s*setApplied\\(''\\);/s",
            $explore,
            'a chosen filter leaves the text narrowing the list until the debounce'
        );
        $this->assertStringContainsString("text === '' ? eraseQuery() : setQuery(text)", $explore);
    }

    /**
     * The words this block gives the bar are the contract's, in both languages (contract section 7).
     *
     * Changes that must make it fail: a word changed in either pack.
     *
     * @return void
     */
    public function test_the_words_are_the_contracts(): void {
        $root = dirname(__DIR__, 2);
        $strings = [];
        foreach (self::languages() as $lang) {
            $string = [];
            include($root . '/lang/' . $lang . '/block_compass.php');
            $strings[$lang] = $string;
        }
        $words = [
            'searchplaceholder' => ['Search courses…', 'Buscar cursos…'],
            'clearfilters' => ['Clear filters', 'Limpar filtros'],
            'view_list' => ['List', 'Lista'],
            'view_cards' => ['Cards', 'Cartões'],
            'chip_favourites' => ['Favourites', 'Favoritos'],
            'line_suggestcourses' => ['Courses', 'Cursos'],
            'organise_group_none' => ['No grouping', 'Sem agrupamento'],
        ];
        foreach ($words as $key => [$en, $ptbr]) {
            $this->assertSame($en, $strings['en'][$key] ?? null, "en {$key}");
            if (isset($strings['pt_br'])) {
                $this->assertSame($ptbr, $strings['pt_br'][$key] ?? null, "pt_br {$key}");
            }
        }
    }

    /**
     * The languages whose pack the plugin directory carries: English always, Portuguese in a git checkout.
     *
     * The release package ships English only (lang/pt_br is export-ignored, and translations reach
     * sites through AMOS), so a run from the package checks the English pack alone.
     *
     * @return string[]
     */
    private static function languages(): array {
        return is_file(dirname(__DIR__, 2) . '/lang/pt_br/block_compass.php') ? ['en', 'pt_br'] : ['en'];
    }
}
