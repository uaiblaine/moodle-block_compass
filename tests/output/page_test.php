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

namespace block_compass\output;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The block's own page: its shell one rung under an h1, in the stylesheet's scope, behind its gates.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(page::class)]
#[CoversClass(block::class)]
final class page_test extends advanced_testcase {
    /**
     * Render a shell through the core renderer and decode the props it ships.
     *
     * @param block $shell The renderable.
     * @return array The rendered HTML and the decoded props.
     */
    private function render(block $shell): array {
        global $PAGE;

        $PAGE->set_url('/');
        $html = $PAGE->get_renderer('core')->render($shell);
        preg_match('/data-react-props=\'(.*?)\'/', $html, $matches);

        return [$html, json_decode(html_entity_decode($matches[1]), true)];
    }

    /**
     * The page's shell is the block's, asking for the second rung, inside the stylesheet's scope.
     *
     * The wrapper carries block_compass, the class styles.css scopes the block's rules to, and
     * not core's block card chrome; the mount point is the same bundle; and the props are the
     * block's own with headinglevel 2.
     *
     * @return void
     */
    public function test_the_page_shell_is_the_blocks_one_rung_under_an_h1(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());

        [$html, $props] = $this->render(new page());

        $this->assertMatchesRegularExpression('/<div class="block_compass compass-page">/', $html);
        // Tier 1's skeleton draws the cards' own markup inside the mount point (ADR-018); outside it, no card.
        $this->assertStringContainsString('<div class="compass-preload" aria-hidden="true">', $html);
        $outside = preg_replace('/<div class="compass-preload".*?(<p class="compass-noscript">)/s', '$1', $html);
        $this->assertStringNotContainsString('compass-preload', $outside, 'the skeleton was not cut out');
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*\bcard\b/', $outside, 'the page reproduces no card chrome');
        $this->assertStringContainsString('data-react-component="@moodle/lms/block_compass/bundle"', $html);
        $this->assertSame(2, $props['headinglevel']);
        // The page keeps its own remembered shape apart from the Dashboard's (ADR-018 decision 2).
        $this->assertSame('page', $props['tier1']['surface']);
        $this->assertArrayHasKey('labels', $props);
        $this->assertArrayHasKey('explore', $props);
    }

    /**
     * The Dashboard's shell decides between 4 and 3 from hide_block_title; a level asked for wins.
     *
     * @return void
     */
    public function test_the_dashboard_shell_keeps_its_two_rungs(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());

        [, $props] = $this->render(new block());
        $this->assertSame(4, $props['headinglevel'], 'under core\'s block title the sections are h4');

        set_config('hide_block_title', 1, 'block_compass');
        [, $props] = $this->render(new block());
        $this->assertSame(3, $props['headinglevel'], 'without the block title they move one rung up');

        [, $props] = $this->render(new block(headinglevel: 2));
        $this->assertSame(2, $props['headinglevel'], 'a level asked for wins over the setting');
    }

    /**
     * The block's page is the page surface of calendar_where, the Dashboard block the other.
     *
     * Rendered through the same renderer, the two shells differ only in where they say they are:
     * the page's props carry the strip where calendar_where names the page, and the Dashboard's
     * do not, and the reverse for the Dashboard.
     *
     * @return void
     */
    public function test_the_calendar_strip_follows_the_surface(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        set_config('calendar_enabled', 1, 'block_compass');

        $expected = [
            'both' => [true, true],
            'page' => [true, false],
            'dashboard' => [false, true],
        ];
        foreach ($expected as $where => [$onpage, $ondashboard]) {
            set_config('calendar_where', $where, 'block_compass');
            [, $props] = $this->render(new page());
            $this->assertSame($onpage, array_key_exists('calendar', $props), "page, calendar_where = {$where}");
            [, $props] = $this->render(new block());
            $this->assertSame($ondashboard, array_key_exists('calendar', $props), "Dashboard, calendar_where = {$where}");
        }

        set_config('calendar_enabled', 0, 'block_compass');
        set_config('calendar_where', 'page', 'block_compass');
        [, $props] = $this->render(new page());
        $this->assertArrayNotHasKey('calendar', $props, 'off is off on the page too');
    }

    /**
     * With the title shown the theme gets the name and the body only the page's own class; hidden,
     * the theme gets an empty heading, the body gets the no-title class too, and the page renders the
     * name as a hidden h1.
     *
     * The control is the shown half: the same page without the setting hands the theme the name
     * and renders no h1 of its own, so the h1 that appears is the setting's doing.
     *
     * @return void
     */
    public function test_the_hidden_title_stays_in_the_page_as_a_visually_hidden_h1(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $name = get_string('pluginname', 'block_compass');

        $shown = new page();
        $this->assertSame($name, $shown->theme_heading());
        $this->assertSame([page::PAGE_CLASS], $shown->body_classes(), 'the page rules key on the page class alone');
        [$html] = $this->render($shown);
        $this->assertDoesNotMatchRegularExpression('/<h1\b/', $html, 'the page renders no h1 while the theme shows one');

        set_config('hide_page_title', 1, 'block_compass');
        $hidden = new page();
        $this->assertSame('', $hidden->theme_heading(), 'an empty heading is how core renders no heading element');
        $this->assertSame([page::PAGE_CLASS, page::NOTITLE_CLASS], $hidden->body_classes());
        [$html, $props] = $this->render($hidden);
        $this->assertStringContainsString('<h1 class="visually-hidden">' . $name . '</h1>', $html);
        $this->assertSame(2, $props['headinglevel'], 'the sections stay one rung under the hidden h1');
        $this->assertLessThan(
            strpos($html, 'data-react-component='),
            strpos($html, '<h1 class="visually-hidden">'),
            'the hidden h1 comes before the content it heads'
        );
    }

    /**
     * Assert that require_access() redirects: under CLI redirect() throws rather than sending a header.
     *
     * @return void
     */
    private function assert_redirects(): void {
        try {
            page::require_access();
            $this->fail('require_access() let the viewer through');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
    }

    /**
     * A guest whose home page is this page is refused, not redirected: '/' would come straight back.
     *
     * The controls are the next two tests: the same guest with another home page is redirected.
     *
     * @return void
     */
    public function test_a_guest_whose_home_page_is_this_page_is_refused(): void {
        global $CFG;

        $this->resetAfterTest();
        set_config('enable_page', 1, 'block_compass');
        $CFG->defaulthomepage = '/blocks/compass/index.php';
        $this->setGuestUser();

        $this->assertTrue(page::guest_home_is_this_page());
        try {
            page::require_access();
            $this->fail('a guest looping through the front page was let through');
        } catch (\moodle_exception $e) {
            $this->assertSame('noguest', $e->errorcode);
        }
    }

    /**
     * A guest whose home page is the site is redirected to the front page.
     *
     * @return void
     */
    public function test_a_guest_with_the_site_home_page_is_redirected(): void {
        global $CFG;

        $this->resetAfterTest();
        set_config('enable_page', 1, 'block_compass');
        $CFG->defaulthomepage = HOMEPAGE_SITE;
        $this->setGuestUser();

        $this->assertFalse(page::guest_home_is_this_page());
        $this->assert_redirects();
    }

    /**
     * A guest whose home page is another URL is redirected; a URL with a query string on this
     * page still counts as this page.
     *
     * @return void
     */
    public function test_a_guest_with_another_home_url_is_redirected(): void {
        global $CFG;

        $this->resetAfterTest();
        set_config('enable_page', 1, 'block_compass');
        $CFG->defaulthomepage = '/course/index.php';
        $this->setGuestUser();

        $this->assertSame(HOMEPAGE_URL, get_home_page());
        $this->assertFalse(page::guest_home_is_this_page());
        $this->assert_redirects();

        $CFG->defaulthomepage = '/blocks/compass/index.php?x=1';
        $this->assertTrue(page::guest_home_is_this_page(), 'the query string does not make it another page');

        foreach (['/blocks/compass/', '/blocks/compass', '/blocks/compass/?x=1', '/blocks/compass/index.php/'] as $directory) {
            $CFG->defaulthomepage = $directory;
            $this->assertTrue(page::guest_home_is_this_page(), 'The directory form "' . $directory . '" is this page.');
        }

        $CFG->defaulthomepage = '/blocks/compass2/';
        $this->assertFalse(page::guest_home_is_this_page(), 'A sibling directory is another page.');
    }

    /**
     * A logged-in user is not touched by the guest branch, even with this page as the home page.
     *
     * @return void
     */
    public function test_a_logged_in_user_is_unaffected(): void {
        global $CFG;

        $this->resetAfterTest();
        set_config('enable_page', 1, 'block_compass');
        $CFG->defaulthomepage = '/blocks/compass/index.php';
        $this->setUser($this->getDataGenerator()->create_user());

        page::require_access();
        $this->assertTrue(true, 'the user passes through');
    }

    /**
     * While the page is off it redirects to the Dashboard; on, it lets the viewer through.
     *
     * The control is the enabled half: the same viewer passes once the setting is stored, so the
     * redirect is the setting's doing and not a broken login.
     *
     * @return void
     */
    public function test_the_page_redirects_to_the_dashboard_while_it_is_off(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());

        set_config('enable_page', 1, 'block_compass');
        page::require_access();
        $this->assertTrue(true, 'the enabled page lets a logged-in user through');

        unset_config('enable_page', 'block_compass');
        try {
            page::require_access();
            $this->fail('the page let a viewer in while it was off');
        } catch (\moodle_exception $e) {
            // Under CLI redirect() throws rather than sending a header (lib/weblib.php:2110-2112);
            // the exception is the redirect.
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
    }

    /**
     * While the block type is hidden on Manage blocks the page redirects to the Dashboard.
     *
     * Every service the page's client calls refuses then, so the page would be a shell of failed
     * reads. The page is on throughout; the control is the same viewer passing once the type is
     * enabled again, so the redirect is the block type's doing.
     *
     * @return void
     */
    public function test_the_page_redirects_to_the_dashboard_while_the_block_is_hidden(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        set_config('enable_page', 1, 'block_compass');

        \core\plugininfo\block::enable_plugin('compass', 0);
        $this->assertFalse(\block_compass\local\session_guard::block_enabled());
        $this->assert_redirects();

        \core\plugininfo\block::enable_plugin('compass', 1);
        page::require_access();
        $this->assertTrue(true, 'the enabled block type lets a logged-in user through');
    }

    /**
     * The shell ships Boost Union's card settings as flags, read under the theme of the page that renders it.
     *
     * Under Boost the flags are the compass's own rule, whatever Boost Union's settings say; the tier 1 skeleton draws
     * covers and progress rows. Under Boost Union (installed on the dev stacks, skipped where it is not) the same
     * settings turn the progress row and the card view's cover off, and the skeleton follows: no cover, no row.
     *
     * @return void
     */
    public function test_the_card_flags_follow_boost_union_under_its_theme_only(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        set_config('courseoverviewshowcourseprogress', 'no', 'theme_boost_union');
        set_config('courseoverviewshowcourseimages', 'list,summary', 'theme_boost_union');

        [$html, $props] = $this->render(new block());
        $this->assertSame(['progress' => true, 'cover' => true, 'thumb' => true, 'generated' => false], $props['card']);
        $this->assertFalse($props['tier1']['skeleton']['nocover']);
        $this->assertStringContainsString('compass-progress-row', $html, 'control: the skeleton draws a progress row');
        $this->assertStringContainsString('compass-card-img compass-skeleton', $html, 'control: and a cover');

        if (\core_component::get_component_directory('theme_boost_union') === null) {
            $this->markTestSkipped('Boost Union is not installed.');
        }
        $page = new \moodle_page();
        $page->set_url('/');
        $page->set_context(\core\context\system::instance());
        $page->force_theme('boost_union');
        $html = $page->get_renderer('core')->render(new block());
        preg_match('/data-react-props=\'(.*?)\'/', $html, $matches);
        $props = json_decode(html_entity_decode($matches[1]), true);

        $this->assertSame(['progress' => false, 'cover' => false, 'thumb' => true, 'generated' => true], $props['card']);
        $this->assertTrue($props['tier1']['skeleton']['nocover']);
        $this->assertStringContainsString('<div class="compass-card card h-100 compass-card-nocover">', $html);
        $this->assertStringNotContainsString('compass-progress-row', $html, 'the progress row is off');
        $this->assertStringNotContainsString('compass-card-img compass-skeleton', $html, 'the cover is off');
    }

    /**
     * The props string carries no character that could close the attribute it is printed in or open a tag
     * (re-audit 2026-12-07, R-03): an apostrophe, a quote inside a value, an angle bracket and an ampersand leave
     * as \u escapes.
     *
     * Core's react helper decodes and re-encodes the props today; the shell's own encoding is the defence that
     * does not depend on it. The label is overridden through the site's local language pack, the way an
     * administrator would. Control: the label travels whole, decoded, so the string tested holds it.
     *
     * @return void
     */
    public function test_the_props_carry_no_character_that_closes_an_attribute_or_opens_a_tag(): void {
        global $CFG, $PAGE;

        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $label = 'O\'Brien\'s <b>"courses"</b> & more';
        $dir = $CFG->langlocalroot . '/en_local';
        check_dir_exists($dir);
        file_put_contents($dir . '/block_compass.php', "<?php\n\$string['ghost_more'] = " . var_export($label, true) . ";\n");
        get_string_manager()->reset_caches(true);
        try {
            $PAGE->set_url('/');
            $props = (new block())->export_for_template($PAGE->get_renderer('core'))['props'];
        } finally {
            unlink($dir . '/block_compass.php');
            get_string_manager()->reset_caches(true);
        }

        $this->assertSame($label, json_decode($props, true)['labels']['ghost_more'], 'Control: the label travels whole.');
        foreach (['<', '>', '&', "'", '\\"'] as $character) {
            $this->assertStringNotContainsString($character, $props);
        }
    }
}
