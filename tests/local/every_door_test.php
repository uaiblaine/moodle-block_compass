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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every door, found in the tree, asks for a login and applies the block's own refusals.
 *
 * The refusal tests enter the doors ({@see session_guard_test}, each service's own test, output\page_test); they
 * run over a list written by hand. This test lists the doors by glob and by db/services.php, so a new page or
 * service fails here until it is given its gate and joins the list the refusals run over. A gate is read in
 * the door's code with the comments taken out.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class every_door_test extends basic_testcase {
    /** @var string The gate of a service: a login, no guest, then the block's own refusals, before the context. */
    private const SERVICE = '/require_login\(\);\s*if \(isguestuser\(\)\) \{\s*throw [^;]+;\s*\}\s*'
        . 'session_guard::require_service\(\);.*self::validate_context\(/s';

    /**
     * @var array Every page the globs list, with the gate its code must hold, or null for a file that is no
     *     door: declarations, callbacks and the settings page core puts behind moodle/site:config.
     */
    private const PAGES = [
        'block_compass.php' => '/function get_content\(\).*?if \(!isloggedin\(\) \|\| isguestuser\(\)\) \{'
            . '.*?session_guard::confined_to\(\) !== null/s',
        'cli/core_parity.php' => '/define\(\'CLI_SCRIPT\', true\);/',
        'index.php' => '/require_login\(null, false\);\s*\\\\block_compass\\\\output\\\\page::require_access\(\);/',
        'lib.php' => null,
        'settings.php' => null,
        'version.php' => null,
    ];

    /**
     * Every page with a gate.
     *
     * @return array Path => [path].
     */
    public static function pages(): array {
        $gated = array_keys(array_filter(self::PAGES));

        return array_combine($gated, array_map(fn(string $path): array => [$path], $gated));
    }

    /**
     * Every external class of the tree.
     *
     * @return array Path => [path].
     */
    public static function services(): array {
        $paths = self::found(['classes/external/*.php']);

        return array_combine($paths, array_map(fn(string $path): array => [$path], $paths));
    }

    /**
     * The pages listed above are the tree's: a new one fails here until it is given its gate.
     *
     * @return void
     */
    public function test_every_page_is_listed(): void {
        $this->assertEqualsCanonicalizing(array_keys(self::PAGES), self::found(['*.php', 'cli/*.php']));
    }

    /**
     * Each page holds its own gate.
     *
     * @param string $path The page, relative to the plugin's root.
     * @return void
     */
    #[DataProvider('pages')]
    public function test_every_page_holds_its_gate(string $path): void {
        $this->assertMatchesRegularExpression(self::PAGES[$path], self::code_of($path), "{$path} does not hold its gate.");
    }

    /**
     * Each external class asks for a login, refuses the guest and applies the block's refusals before the context.
     *
     * @param string $path The class file, relative to the plugin's root.
     * @return void
     */
    #[DataProvider('services')]
    public function test_every_service_holds_the_gate(string $path): void {
        $this->assertMatchesRegularExpression(self::SERVICE, self::code_of($path), "{$path} does not hold the gate.");
    }

    /**
     * The services declared, the classes in the tree and the list the refusals run over are one set.
     *
     * @return void
     */
    public function test_every_declared_service_is_one_the_refusals_enter(): void {
        // Not loaded by an autoloader when this file runs alone.
        require_once(__DIR__ . '/session_guard_test.php');
        $functions = [];
        require(self::root() . '/db/services.php');
        $this->assertNotEmpty($functions);

        $declared = array_map(fn(array $function): string => $function['classname'], $functions);
        $classes = array_map(
            fn(string $path): string => 'block_compass\\external\\' . basename($path, '.php'),
            self::found(['classes/external/*.php'])
        );
        $this->assertEqualsCanonicalizing($classes, array_values($declared), 'A class no service declares, or the reverse.');
        $this->assertEqualsCanonicalizing(
            array_keys($functions),
            array_column(session_guard_test::services(), 0),
            'A service session_guard_test does not enter, or one that is gone.'
        );
    }

    /**
     * The files some globs list, relative to the plugin's root.
     *
     * @param string[] $globs Patterns relative to the root.
     * @return string[]
     */
    private static function found(array $globs): array {
        $found = [];
        foreach ($globs as $glob) {
            foreach (glob(self::root() . '/' . $glob) as $file) {
                $found[] = substr($file, strlen(self::root()) + 1);
            }
        }

        return $found;
    }

    /**
     * A file's PHP with its comments taken out, so a gate named in a comment counts for nothing.
     *
     * @param string $path The file, relative to the plugin's root.
     * @return string
     */
    private static function code_of(string $path): string {
        $code = '';
        foreach (token_get_all((string) file_get_contents(self::root() . '/' . $path)) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }

    /**
     * The plugin's root directory.
     *
     * @return string
     */
    private static function root(): string {
        return dirname(__DIR__, 2);
    }
}
