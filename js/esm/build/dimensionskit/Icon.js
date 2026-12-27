import{useMemo as r}from"react";import{jsx as c}from"react/jsx-runtime";/**
 * An icon of the assets, always decorative: the control it is in has the name.
 *
 * The only place that writes HTML. It takes a key of the assets' icons and no markup, so nothing but what PHP's
 * renderer wrote there can reach it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     block_compass/dimensionskit/Icon
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const a=({assets:s,name:e,className:n=""})=>{const t=Object.hasOwn(s.icons,e)?s.icons[e]:null,o=r(()=>({__html:t??""}),[t]);return t===null?null:c("span",{className:`block-compass-kit-icon ${n}`.trim(),"aria-hidden":"true",dangerouslySetInnerHTML:o})};export{a as Icon};
