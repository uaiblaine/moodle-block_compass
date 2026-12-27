import{num as n}from"./str";import{jsx as o}from"react/jsx-runtime";/**
 * A number that counts items: quiet beside what it counts, or loud on Filters.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     block_compass/dimensionskit/Counter
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const a=({value:e,loud:t=!1})=>e===void 0?null:t?o("span",{className:"block-compass-kit-badge","aria-hidden":"true",hidden:e===0,children:n(e)}):o("small",{className:"block-compass-kit-counter",children:n(e)});export{a as Counter};
