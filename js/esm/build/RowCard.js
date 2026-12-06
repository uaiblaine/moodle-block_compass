import{memo as w,useEffect as B,useRef as F}from"react";import L from"./Archive";import{isComplete as S}from"./Card";import U from"./Crests";import z from"./Progress";import H from"./Star";import M,{InvisiblePill as O}from"./StatePill";import{titleTag as j}from"./heading";import{isEnrolled as q,relativeTime as G}from"./filter";import{fill as R}from"./str";import{rowUrl as J}from"./rowlink";import{DEFAULT_KIND_ICON as Q}from"./types";import{jsx as s,jsxs as i}from"react/jsx-runtime";/**
 * One card of the tier 3 cards view.
 *
 * The same row as the list draws, drawn as a card: it registers with the details store the
 * same way and shows the same batch's answer, which is what makes the switch between the
 * views free. What the card adds is what the batch already brings: the image, and progress.
 * Its category is the name of a group the payload already carries, so nothing new travels
 * for that either.
 *
 * The title's level comes from heading.ts, on the same rung as a tier 1 card's: one under
 * the panel title. The h6 class keeps the size, and the title is clamped to two lines with
 * the whole name in its title attribute. The star sits in the image's top-right corner on a
 * contrast disc, the badge in the top-left, and the category line follows the show_category
 * setting. The progress area follows the rule of Card.tsx completion(): a bar when there is one,
 * "No completion configured" only to a viewer who is not a learner of the course, else nothing.
 *
 * A card the learner cannot enter yet - an enrolment application awaiting a decision or on the
 * waiting list, or an enrolment that starts later - links to the course's enrolment page, says
 * which situation it is in with the state pill under its title (the corner holds the kind and New alone),
 * and has no star, no archive control and no progress. It registers for details like any other
 * card, and the batch answers it with its image and crests only.
 *
 * The card is the fleet's course card (moodle-dev/docs/course-card/CONTRACT.md), Card.tsx's anatomy: a
 * 150 px cover with the theme's crests in its bottom-right corner, slot 2's light chips (the course's kind
 * when a theme names one, then New; ADR-021 decision 2.4), the category, the title, the plugin slot (when
 * the course was last opened, after a clock), the state pill (the green seal once complete; beside it,
 * Hidden from students where a hidden course sits among visible ones) and the progress row; the stretched
 * title link is the card's one target.
 * An inventory card has no main action (D5): its foot holds the archive control alone, at the far right.
 * Boost Union's settings (CardFlags) take the cover away as Card.tsx's does, and the progress row.
 *
 * @module     block_compass/RowCard
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const V=({row:e,category:p,config:o,now:x,lang:C,detail:a,waiting:l,observe:k,kinds:T,markhidden:P,archived:_,onArchive:D,onToggleFavourite:E,busy:I,scope:$})=>{const{labels:n}=o,A=j(o.headinglevel),N=e.opened||0,r=q(e),K=J(e,$),h=F(null);B(()=>{const y=h.current;if(y)return k(e.id,y)},[k,e.id]);const c=!o.card.cover;let u=s("div",{className:"compass-card-img compass-card-img-empty card-img-top","aria-hidden":"true"});l?u=s("div",{className:"compass-card-img compass-skeleton card-img-top","aria-hidden":"true"}):a?.hasimage&&(u=s("img",{className:"compass-card-img card-img-top",src:a.imageurl,alt:"",loading:"lazy"}));const f=r&&!l&&a!==void 0,t=f&&S(a.progress);let d=null;e.pend?d=n.pendingmeta:e.lock!==void 0?d=e.lock===""?n.lockedmeta_step:R(n.lockedmeta_until,e.lock):r&&(d=N>0?R(n.lastopened,G(N,x,C)):n.neveropened);const g=e.new&&!t;let v=g?s("span",{className:"compass-card-kind",children:n.badge_new}):null;const m=e.kd===void 0?void 0:T[e.kd];m!==void 0&&(v=i("span",{className:"compass-card-kinds",children:[i("span",{className:"compass-card-kind",children:[m.icon!==void 0&&s("i",{className:`fa ${m.icon}`,"aria-hidden":"true"}),m.name]}),g&&s("span",{className:"compass-card-kind",children:n.badge_new})]}));let b;return!c&&!l&&a!==void 0&&!a.hasimage&&(b=e.kd===void 0?Q:m?.icon),i("div",{className:`compass-rowcard compass-card card h-100${r?"":" compass-row-pending"}${c?" compass-card-nocover":""}${t?" compass-card-done":""}`+(g?" compass-card-new":""),"data-course-id":e.id,ref:h,children:[!c&&u,b!==void 0&&s("i",{className:`fa ${b} compass-card-watermark`,"aria-hidden":"true"}),!c&&v,r&&o.favouritesenabled&&s(H,{courseid:e.id,fullname:e.name,favourite:e.fav,config:o,onToggle:E}),i("div",{className:"card-body d-flex flex-column",children:[c&&s("div",{className:"compass-card-top",children:v}),p&&o.showcategory&&s("span",{className:"compass-card-category compass-card-oneline",title:p,children:p}),s(A,{className:"compass-rowcard-title compass-clamp h6 mb-1",title:e.name,children:s("a",{href:K,className:"compass-row-link compass-card-link stretched-link",children:e.name})}),e.ev!==void 0&&s("p",{className:"compass-card-meta compass-card-oneline mb-2",title:e.ev,children:e.ev}),d!==null&&i("p",{className:"compass-card-extra mb-2",children:[s("i",{className:"fa-regular fa-clock","aria-hidden":"true"}),s("span",{className:"compass-card-extra-text",title:d,children:d})]}),s(M,{row:e,labels:n,complete:t}),P&&e.invis&&s(O,{label:n.hiddenfromstudents}),s(U,{badges:a?.badges,label:n.crests}),i("div",{className:"compass-rowcard-foot mt-auto d-flex align-items-center justify-content-between gap-2",children:[i("div",{className:"compass-row-progress flex-grow-1",children:[r&&e.comp&&l&&o.card.progress&&s("span",{className:"compass-skeleton compass-skeleton-progress","aria-hidden":"true"}),f&&o.card.progress&&!t&&a.hascompletion&&a.progress!==null&&s(z,{progress:a.progress,labels:n}),f&&!a.hascompletion&&a.teacher&&s("span",{className:"small text-muted",children:n.nocompletion})]}),r&&s("span",{className:"compass-card-action",children:s(L,{courseid:e.id,name:e.name,archived:_,busy:I,config:o,onArchive:D})})]})]})]})};var ce=w(V);export{ce as default};
