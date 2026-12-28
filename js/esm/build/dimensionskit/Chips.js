import{useRef as u}from"react";import{useKeptFocus as k}from"./focus";import{Icon as b}from"./Icon";import{fill as f}from"./str";import{jsx as s,jsxs as m}from"react/jsx-runtime";/**
 * The filters in force, each removed with one press, then "Clear all" from two up.
 *
 * The row stays in the page while it is empty, hidden: a chip that goes leaves the keyboard on the chip that takes
 * its place, or where the row's owner says when none is left.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     block_compass/dimensionskit/Chips
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const v=({assets:o,chips:l,onClearAll:p,aside:n,fallback:i})=>{const a=u(null),c=k(),r=t=>{const e=a.current?.querySelectorAll(".block-compass-kit-chip")??[];return e[Math.min(t,e.length-1)]??i?.()??null};return m("div",{className:"block-compass-kit-chips","data-region":"block-compass-kit-chips",hidden:l.length===0&&!n,ref:a,children:[l.map((t,e)=>m("button",{type:"button",className:"block-compass-kit-chip","aria-label":f(o.strings.removefilter,t.text),onClick:()=>{c(()=>r(e)),t.onRemove()},children:[s("span",{className:"block-compass-kit-chip-text",children:t.text}),s(b,{assets:o,name:"remove"})]},t.key)),l.length>1?s("button",{type:"button",className:"block-compass-kit-clearall",onClick:()=>{c(()=>r(0)),p()},children:o.strings.clearall}):null,n]})};export{v as Chips};
