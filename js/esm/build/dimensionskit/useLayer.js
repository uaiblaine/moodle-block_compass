import{useCallback as y,useEffect as k,useLayoutEffect as $,useState as f}from"react";import{usePress as T}from"./usePress";/**
 * The one open layer of a bar: which it is, and what closes it. A layer the bar no longer offers is closed, not hidden:
 * it takes no key while it is away and does not open by itself when it is offered again.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     block_compass/dimensionskit/useLayer
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const M=(s,l,N,L=null)=>{const[o,S]=f(L),[u,p]=f(L!==null),[c,v]=f(null),n=o===null?null:`${s}-${o}`,{afterPress:E}=T("block-compass-kit-layer"),r=y(e=>{p(!1),S(e)},[]);o!==null&&!N[o]&&(r(null),v(o)),$(()=>{if(c!==null){const e=`${s}-${c}`;document.getElementById(e)?.contains(document.activeElement)&&l.current?.querySelector(`[aria-controls="${CSS.escape(e)}"]`)?.focus(),v(null)}},[s,l,c]);const a=y(()=>n===null?null:l.current?.querySelector(`[aria-controls="${CSS.escape(n)}"]`)??null,[n,l]),i=y(()=>{a()?.focus(),r(null)},[a,r]);return k(()=>{if(n===null)return;const e=t=>{const d=t.target;if(u&&t.type==="focusin"){p(!document.getElementById(n)?.contains(d));return}const g=document.getElementById(n),b=a();g?.contains(d)||b?.contains(d)||(r(null),t.type==="pointerdown"&&E(()=>{const m=document.activeElement;(m===null||m===document.body||g?.contains(m))&&b?.focus({preventScroll:!0})}))},w=t=>{t.key==="Escape"&&!t.defaultPrevented&&(t.preventDefault(),i())};return document.addEventListener("pointerdown",e,!0),document.addEventListener("focusin",e,!0),document.addEventListener("keydown",w),()=>{document.removeEventListener("pointerdown",e,!0),document.removeEventListener("focusin",e,!0),document.removeEventListener("keydown",w)}},[n,u,a,r,i,E]),{layer:o,setLayer:r,closeLayer:i,restored:u}};export{M as useLayer};
