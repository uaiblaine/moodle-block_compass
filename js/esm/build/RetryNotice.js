import{useLayoutEffect as d,useRef as l}from"react";import{jsx as n,jsxs as m}from"react/jsx-runtime";var y=({message:u,retrying:e,config:i,onRetry:p,onLeave:r})=>{let{labels:o}=i,b=e?"btn btn-sm btn-outline-secondary disabled":"btn btn-sm btn-outline-secondary",a=l(null),s=l(r);return s.current=r,d(()=>()=>{let t=a.current;if(!t||document.activeElement!==t)return;if(s.current){s.current();return}let c=t.closest(".block_compass");(t.closest(".compass-group")?.querySelector("summary")??c?.querySelector(".compass-cal-toggle")??c?.querySelector(".compass-body")??null)?.focus()},[]),m("div",{className:"alert alert-warning compass-error compass-retry",role:"alert",children:[n("span",{className:"compass-retry-message",children:u}),m("span",{className:"compass-retry-actions",children:[n("button",{type:"button",ref:a,className:b,"aria-disabled":e||void 0,onClick:()=>{e||p()},children:e?o.reloading:o.retry}),n("button",{type:"button",className:"btn btn-link btn-sm compass-linkbtn",onClick:()=>window.location.reload(),children:o.reloadpage})]})]})},k=y;export{k as default};
/**
 * The way back from every failure.
 *
 * Amber rather than error red, because the failure is recoverable; role="alert", so it is
 * announced; "Try again", which replays the loader that failed; and "Reload page" as the last
 * resort. It is the block's only reload control, and it exists only once a load has failed: no
 * reload control is on the page before (ADR-014 amendment 11), as block_feedback_tracker does it.
 * The parent owns the retry callback and the in-flight flag; while a retry runs, Try again is
 * aria-disabled and refuses a second press, never disabled: the attribute would be applied in the
 * render the button's own click causes, and a focused element that becomes disabled drops the
 * keyboard to the body, so "Reloading…" would be said to nobody. The pointer-events: none of
 * Bootstrap's disabled class passes a click only to the alert beneath.
 *
 * @module     block_compass/RetryNotice
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
//# sourceMappingURL=RetryNotice.js.map
