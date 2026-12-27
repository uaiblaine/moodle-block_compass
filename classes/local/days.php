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
 * Calendar days and the instants they begin at.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

/**
 * The first instant of a day in a zone, and days counted on the calendar, apart from each other.
 *
 * Counting days on an instant goes wrong in the zones whose clock changes at midnight. Where it skips midnight
 * (Cairo, Santiago) a move from the day that begins at 01:00 keeps that hour; where it repeats it (the Azores,
 * Havana) DateTimeImmutable::setTime(0, 0) keeps the offset it had, and so answers the second midnight for an
 * instant after it. So a date is moved as a date, and only then asked when it begins.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class days {
    /**
     * The first instant of a day: midnight, the first of two, or the hour the clock skips to.
     *
     * @param string $date Y-m-d.
     * @param \DateTimeZone $tz The zone.
     * @return int Unix time.
     */
    public static function start(string $date, \DateTimeZone $tz): int {
        return (new \DateTimeImmutable($date . ' 00:00:00', $tz))->getTimestamp();
    }

    /**
     * A date moved on the calendar, in no zone.
     *
     * @param string $date Y-m-d.
     * @param string $move A relative format of PHP's, such as '+1 day'.
     * @return string Y-m-d.
     */
    public static function move(string $date, string $move): string {
        return (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->modify($move)->format('Y-m-d');
    }
}
