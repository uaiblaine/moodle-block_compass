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
 * The institutional crests of courses and categories, from whichever theme or plugin answers the block's hooks.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

use block_compass\hook\category_badges;
use block_compass\hook\course_badges;
use core\hook\manager;

/**
 * The one door to the crests: the block's own hooks, each dispatched once per response.
 *
 * Compass names no theme: it dispatches {@see course_badges} with the course ids it is about to draw, or
 * {@see category_badges} with the open-courses line's categories (ADR-019 decision 1), and keeps what
 * the listeners add (ADR-013 decision 9, amended 2026-10-14). A site where nothing
 * listens pays nothing, and a listener that throws costs the response its crests, never the
 * response. The listener applies its own viewer rule - a course the reader may not discover gets
 * no crest - and names each image with a content-hashed URL and its alternative text, so Compass
 * builds no URL itself and only bounds and cleans what it is given.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class theme_badges {
    /** @var int Most crests a card shows: the theme card's own three. */
    public const MAX = 3;

    /**
     * The return structure of one course's crests, shared by every service that carries them.
     *
     * Optional, and omitted when the course has none: an absent key costs nothing on the wire.
     *
     * @return \core_external\external_multiple_structure
     */
    public static function structure(): \core_external\external_multiple_structure {
        return new \core_external\external_multiple_structure(
            new \core_external\external_single_structure([
                'url' => new \core_external\external_value(PARAM_URL, 'The crest image, its address carrying a content hash'),
                'alt' => new \core_external\external_value(PARAM_TEXT, 'Its alternative text, as the answerer gave it'),
            ]),
            'The course\'s institutional crests from the course_badges hook, at most ' . self::MAX . '; present only when any',
            VALUE_OPTIONAL
        );
    }

    /**
     * Whether any component answers either crest hook, which is when the setting that switches the crests is offered.
     *
     * The one setting switches the cards' crests and the open-courses line's (ADR-019, Q1), so a listener of
     * either hook offers it. A callback registered but disabled through $CFG->hooks_callback_overrides does
     * not count.
     *
     * @return bool
     */
    public static function has_answerer(): bool {
        $manager = \core\di::get(manager::class);
        foreach ([course_badges::class, category_badges::class] as $hook) {
            foreach ($manager->get_callbacks_for_hook($hook) as $definition) {
                if (empty($definition['disabled'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The crests of many courses, in one dispatch of the hook.
     *
     * Nothing is asked when the setting is off or no course is given. Each course keeps at most
     * MAX crests, in the order the answerers gave them; one whose URL is not an address on this site
     * ({@see category_link::local_url()}: an external image would leak the reader's address and break a strict
     * img-src) is dropped, and the alternative text is
     * cleaned to what a PARAM_TEXT return field accepts.
     *
     * @param int[] $courseids Course ids.
     * @param callable|null $source Stands in for the hook in tests: course ids in, course id => crests
     *     out; null to dispatch {@see course_badges}.
     * @return array Course id => list of ['url' => string, 'alt' => string], every positive id given present.
     */
    public static function for_courses(array $courseids, ?callable $source = null): array {
        $ids = [];
        foreach ($courseids as $courseid) {
            if ((int) $courseid > 0) {
                $ids[(int) $courseid] = true;
            }
        }
        $ids = array_keys($ids);
        $crests = array_fill_keys($ids, []);
        if (empty($ids) || !config::theme_badges_enabled()) {
            return $crests;
        }
        $source ??= static fn(array $asked): array => self::dispatch($asked);

        $answer = $source($ids);
        foreach ($ids as $courseid) {
            $given = is_array($answer) ? ($answer[$courseid] ?? []) : [];
            foreach (array_slice(array_values(is_array($given) ? $given : []), 0, self::MAX) as $crest) {
                $clean = self::clean_crest($crest);
                if ($clean !== null) {
                    $crests[$courseid][] = $clean;
                }
            }
        }

        return $crests;
    }

    /**
     * The first crest of each of many categories, in one dispatch of the category_badges hook (ADR-019).
     *
     * Nothing is asked when the setting is off or no category is given. The first crest with a URL on this site is
     * kept; its alternative text is cleaned as for_courses() cleans it.
     *
     * @param int[] $categoryids Category ids.
     * @param callable|null $source Stands in for the hook in tests: category ids in, category id =>
     *     crests out; null to dispatch {@see category_badges}.
     * @return array Category id => ['url' => string, 'alt' => string], for the categories that have one.
     */
    public static function for_categories(array $categoryids, ?callable $source = null): array {
        $ids = [];
        foreach ($categoryids as $categoryid) {
            if ((int) $categoryid > 0) {
                $ids[(int) $categoryid] = true;
            }
        }
        $ids = array_keys($ids);
        if (empty($ids) || !config::theme_badges_enabled()) {
            return [];
        }
        $source ??= static fn(array $asked): array => self::dispatch_categories($asked);

        $answer = $source($ids);
        $crests = [];
        foreach ($ids as $categoryid) {
            $given = is_array($answer) ? ($answer[$categoryid] ?? []) : [];
            foreach (array_values(is_array($given) ? $given : []) as $crest) {
                $clean = self::clean_crest($crest);
                if ($clean !== null) {
                    $crests[$categoryid] = $clean;
                    break;
                }
            }
        }

        return $crests;
    }

    /**
     * One crest as a listener gave it, cleaned, or null when it cannot be drawn.
     *
     * A listener's value is untrusted input: a crest that is not an array (an object, a string), a url that
     * is not an address on this site (local_url() takes a string or a core url and refuses the rest), and an alt
     * that is not a string (missing is an empty alt)
     * are dropped here, in one place for both loops, never thrown on.
     *
     * @param mixed $crest One member of a listener's answer.
     * @return array|null ['url' => string, 'alt' => string], or null to skip the crest.
     */
    private static function clean_crest(mixed $crest): ?array {
        if (!is_array($crest)) {
            return null;
        }
        $alt = $crest['alt'] ?? '';
        if (!is_string($alt)) {
            return null;
        }
        $url = category_link::local_url($crest['url'] ?? null) ?? '';
        if ($url === '') {
            return null;
        }

        return ['url' => $url, 'alt' => clean_param($alt, PARAM_TEXT)];
    }

    /**
     * Dispatches the category hook for the given ids and returns what the listeners added.
     *
     * @param int[] $categoryids Positive category ids, each once.
     * @return array Category id => list of crests as the listeners gave them, for the ids answered.
     */
    private static function dispatch_categories(array $categoryids): array {
        $hook = new category_badges($categoryids);
        try {
            \core\di::get(manager::class)->dispatch($hook);
        } catch (\Throwable $e) {
            debugging('block_compass: a category_badges listener failed: ' . $e->getMessage(), DEBUG_DEVELOPER);

            return [];
        }

        return $hook->get_badges();
    }

    /**
     * Dispatches the hook for the given ids and returns what the listeners added.
     *
     * A listener's exception is reported to developers and answered as no crests: the crests
     * decorate a card, and a broken theme or plugin must not take the first paint with it.
     *
     * @param int[] $courseids Positive course ids, each once.
     * @return array Course id => list of crests as the listeners gave them, for the ids answered.
     */
    private static function dispatch(array $courseids): array {
        $hook = new course_badges($courseids);
        try {
            \core\di::get(manager::class)->dispatch($hook);
        } catch (\Throwable $e) {
            debugging('block_compass: a course_badges listener failed: ' . $e->getMessage(), DEBUG_DEVELOPER);

            return [];
        }

        return $hook->get_badges();
    }
}
