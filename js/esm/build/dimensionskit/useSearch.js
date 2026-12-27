import{useCallback as S,useEffect as d,useRef as f,useState as L}from"react";import{usePress as T}from"./usePress";/**
 * The search in place: when it opens and when it folds.
 *
 * The search opens on its button and on `/`. It folds on Escape, and when the reader leaves it, which waits for the
 * click of a press. A text left in it stays in force.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     block_compass/dimensionskit/useSearch
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const g=n=>{const o=n?.getBoundingClientRect();return o!==void 0&&o.width>0&&o.bottom>0&&o.top<window.innerHeight},H=()=>{const n=document.activeElement;return n instanceof HTMLElement&&(n.isContentEditable||n.matches("input, textarea, select"))},O=(n,o,p)=>{const m=f(null),v=f(null),a=f(!1),[h,c]=L(!1),{afterPress:E,forget:r}=T("block-compass-kit-fold"),l=o!==void 0,s=l&&h,u=S(()=>E(()=>c(!1)),[E]),i=S(()=>{r(),p(),c(!0),v.current?.focus()},[r,p]),b=()=>{r(),a.current=!0,c(!1)},y=()=>{r(),c(!1)};return d(()=>{a.current&&(a.current=!1,m.current?.focus())},[h]),d(()=>{if(!l)return;const e=t=>{t.key!=="/"||t.ctrlKey||t.metaKey||t.altKey||t.defaultPrevented||H()||!g(n.current)||(t.preventDefault(),i())};return document.addEventListener("keydown",e),()=>document.removeEventListener("keydown",e)},[l,i,n]),d(()=>{if(!s)return;const e=t=>{n.current?.contains(t.target)||u()};return document.addEventListener("pointerdown",e,!0),()=>document.removeEventListener("pointerdown",e,!0)},[s,u,n]),{searching:s,openSearch:i,closeSearch:b,dropSearch:y,leaveSearch:e=>{(o===""||e!==null&&!n.current?.contains(e))&&u()},keepSearch:r,escape:e=>{e.key==="Escape"&&!e.defaultPrevented&&s&&(e.preventDefault(),b())},button:m,input:v}};export{O as useSearch};
