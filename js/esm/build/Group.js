import{memo as D,useCallback as G,useEffect as P,useRef as b}from"react";import K from"./RetryNotice";import q from"./RowList";import{failureText as j,fillCount as z}from"./str";import{markup as c}from"./markup";import{jsx as o,jsxs as n}from"react/jsx-runtime";var J=({id:r,name:f,count:y,rows:v,open:u,loading:e,failed:a,hasmore:t,config:l,now:w,lang:h,view:N,columns:k,details:R,onToggle:T,onShowMore:x,onRetry:L,focusfrom:i,anchor:M,toolbar:H,kinds:C,markhidden:I,archived:S,onArchive:A,onToggleFavourite:E,busy:F})=>{let{labels:s,icons:m}=l,p=b(null),d=b(null),B=G(()=>"",[]);return P(()=>{if(i===null||e)return;if(t){p.current?.focus();return}d.current?.querySelectorAll(".compass-row-link")?.[i]?.focus()},[i,e,t]),n("details",{className:"compass-group",id:M,open:u,onToggle:g=>T(r,g.currentTarget.open),children:[n("summary",{className:"compass-group-summary d-flex justify-content-between align-items-center",children:[n("span",{className:"compass-group-name fw-bold",children:[n("span",{className:u?"compass-group-chevron icons-collapse-expand":"compass-group-chevron icons-collapse-expand collapsed","aria-hidden":"true",children:[o("span",{className:"expanded-icon icon-no-margin p-1",dangerouslySetInnerHTML:c(m.expanded)}),n("span",{className:"collapsed-icon icon-no-margin p-1",children:[o("span",{className:"dir-rtl-hide",dangerouslySetInnerHTML:c(m.collapsed)}),o("span",{className:"dir-ltr-hide",dangerouslySetInnerHTML:c(m.collapsedrtl)})]})]}),f]}),o("span",{className:"compass-group-count small text-muted",children:z(s,"coursesingroup",y)})]}),H,a&&o("div",{className:"compass-group-retry",children:o(K,{message:j(s,a),retrying:e,config:l,onRetry:()=>L(r)})}),o("div",{className:"compass-rows-shell",ref:d,"aria-busy":e||void 0,children:o(q,{rows:v,view:N,columns:k,categoryof:B,config:l,now:w,lang:h,details:R,kinds:C,markhidden:I,archived:S,onArchive:A,onToggleFavourite:E,busy:F})}),(t||e)&&!a&&o("button",{type:"button",ref:p,className:"btn btn-link btn-sm compass-showmore",disabled:e,onClick:()=>x(r),children:e?s.loadingrows:s.showmore})]})},X=D(J);export{X as default};
/**
 * One category group of tier 3: a disclosure holding its rows.
 *
 * The chevron in the summary is core's own pair, the two a course section header draws,
 * shown and hidden by core's icons-collapse-expand rule with less padding around the glyph.
 * The disclosure stays a native details/summary: core's button and its aria-expanded exist
 * for a div that cannot disclose on its own.
 *
 * @module     block_compass/Group
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
//# sourceMappingURL=Group.js.map
