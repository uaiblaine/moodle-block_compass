import{Counter as y}from"./Counter";import{Icon as a}from"./Icon";import{previews as E}from"./preview";import{jsx as n,jsxs as k}from"react/jsx-runtime";/**
 * A control with an icon and no visible word: its accessible name, and the tooltip that repeats it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     block_compass/dimensionskit/IconButton
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const w=({assets:t,icon:s,label:r,tip:i,chevron:l=!1,badge:p,pressed:c,popup:d,expanded:m,controls:u,held:e=!1,preview:o,onClick:b,onKeyDown:f,ref:v})=>k("button",{type:"button",className:"block-compass-kit-iconbtn","aria-label":r,"data-block-compass-kit-tip":i??r,"aria-pressed":c,"aria-haspopup":d,"aria-expanded":m,"aria-controls":u,"aria-disabled":e||void 0,ref:v,onClick:e?void 0:b,onKeyDown:e?void 0:f,...o?E(o.onPreview,o.criterion):{},children:[n(a,{assets:t,name:s}),l?n(a,{assets:t,name:"chevron",className:"block-compass-kit-chevron"}):null,n(y,{value:p,loud:!0})]});export{w as IconButton};
