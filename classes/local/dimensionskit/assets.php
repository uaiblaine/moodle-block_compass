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

namespace block_compass\local\dimensionskit;

use core\output\pix_icon;

/**
 * What the filter bar needs from the server: its words in the page's language and its icons, rendered.
 *
 * A surface puts export() in its props as "assets". The icons are core's pix keys, so a theme's icon map and its pix
 * overrides reach the bar; the client writes them as HTML, and takes HTML from nowhere else.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assets {
    /**
     * The automatic view: a table beside two cards, which is what it chooses between.
     *
     * Font Awesome has no glyph of it, and a pix file would be an image, which takes no colour from its button.
     */
    private const AUTO_ICON = '<svg class="icon" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . '<path d="M2 3h7v10H2zM11 3h3v4h-3zM11 9h3v4h-3z"/></svg>';

    /**
     * The words and the icons.
     *
     * A surface may add icons of its own under keys of its own, rendered by the same renderer and never from text a
     * user wrote.
     *
     * @return array strings and icons, each name => value.
     */
    public static function export(): array {
        return ['strings' => self::strings(), 'icons' => self::icons()];
    }

    /**
     * The Font Awesome icons behind the pix keys core has no glyph for.
     *
     * The plugin's own icon map callback returns it. There is no pix file behind these keys: they are drawn by the
     * themes that render icons through Font Awesome.
     *
     * @return array Icon name => Font Awesome class.
     */
    public static function icon_map(): array {
        return [
            'block_compass:cards' => 'fa-grip',
            'block_compass:columns' => 'fa-table-columns',
            'block_compass:list' => 'fa-list',
            'block_compass:organise' => 'fa-arrow-down-wide-short',
        ];
    }

    /**
     * The words, with their placeholders: the client fills them, since only it knows the values.
     *
     * @return array Name => string.
     */
    private static function strings(): array {
        return [
            'allgroupings' => get_string('kit_allgroupings', 'block_compass'),
            'alwaysshown' => get_string('kit_alwaysshown', 'block_compass'),
            'any' => get_string('kit_any', 'block_compass'),
            'cards' => get_string('kit_cards', 'block_compass'),
            'clearall' => get_string('kit_clearall', 'block_compass'),
            'clearfilters' => get_string('kit_clearfilters', 'block_compass'),
            'cleartext' => get_string('kit_cleartext', 'block_compass'),
            'columns' => get_string('kit_columns', 'block_compass'),
            'columnsets' => get_string('kit_columnsets', 'block_compass'),
            'count' => get_string('kit_count', 'block_compass'),
            'defaultcolumns' => get_string('kit_defaultcolumns', 'block_compass'),
            'download' => get_string('kit_download', 'block_compass'),
            'facetchip' => get_string('kit_facetchip', 'block_compass'),
            'favourites' => get_string('kit_favourites', 'block_compass'),
            'favouritescount' => get_string('kit_favouritescount', 'block_compass'),
            'filters' => get_string('kit_filters', 'block_compass'),
            'filtersinforce' => get_string('kit_filtersinforce', 'block_compass'),
            'groupby' => get_string('kit_groupby', 'block_compass'),
            'grouping' => get_string('kit_grouping', 'block_compass'),
            'list' => get_string('kit_list', 'block_compass'),
            'more' => get_string('kit_more', 'block_compass'),
            'moregrouping' => get_string('kit_moregrouping', 'block_compass'),
            'new' => get_string('kit_new', 'block_compass'),
            'nomatch' => get_string('kit_nomatch', 'block_compass'),
            'organise' => get_string('kit_organise', 'block_compass'),
            'removefilter' => get_string('kit_removefilter', 'block_compass'),
            'resetwidths' => get_string('kit_resetwidths', 'block_compass'),
            'searchchip' => get_string('kit_searchchip', 'block_compass'),
            'searchoptions' => get_string('kit_searchoptions', 'block_compass'),
            'show' => get_string('kit_show', 'block_compass'),
            'showcount' => get_string('kit_showcount', 'block_compass'),
            'sortby' => get_string('kit_sortby', 'block_compass'),
            'startfilter' => get_string('kit_startfilter', 'block_compass'),
            'table' => get_string('kit_table', 'block_compass'),
            'view' => get_string('kit_view', 'block_compass'),
            'viewauto' => get_string('kit_viewauto', 'block_compass'),
            'viewautohint' => get_string('kit_viewautohint', 'block_compass'),
        ];
    }

    /**
     * The icons, each decorative: the control it is in has the name.
     *
     * @return array Name => HTML.
     */
    private static function icons(): array {
        global $OUTPUT;

        return [
            'auto' => self::AUTO_ICON,
            'cards' => $OUTPUT->render(new pix_icon('cards', '', 'block_compass')),
            'chevron' => $OUTPUT->render(new pix_icon('t/expanded', '')),
            'columns' => $OUTPUT->render(new pix_icon('columns', '', 'block_compass')),
            'download' => $OUTPUT->render(new pix_icon('t/download', '')),
            'eraser' => $OUTPUT->render(new pix_icon('e/clear_formatting', '')),
            'filter' => $OUTPUT->render(new pix_icon('i/filter', '')),
            'list' => $OUTPUT->render(new pix_icon('list', '', 'block_compass')),
            'organise' => $OUTPUT->render(new pix_icon('organise', '', 'block_compass')),
            'remove' => $OUTPUT->render(new pix_icon('e/cancel', '')),
            'reset' => $OUTPUT->render(new pix_icon('t/reset', '')),
            'search' => $OUTPUT->render(new pix_icon('i/search', '')),
            'star' => $OUTPUT->render(new pix_icon('i/star-o', '')),
            'staron' => $OUTPUT->render(new pix_icon('i/star', '')),
            'table' => $OUTPUT->render(new pix_icon('e/table', '')),
            'tick' => $OUTPUT->render(new pix_icon('i/checked', '')),
        ];
    }
}
