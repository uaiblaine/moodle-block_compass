import{memo as _,useEffect as $,useRef as A}from"react";import D from"./Archive";import{isComplete as I}from"./Card";import K from"./Crests";import B from"./Progress";import S from"./Star";import z,{InvisiblePill as F}from"./StatePill";import{isEnrolled as H,relativeTime as L}from"./filter";import{fill as h}from"./str";import{rowUrl as M}from"./rowlink";import{jsx as s,jsxs as t}from"react/jsx-runtime";/**
 * One row of the tier 3 list view.
 *
 * A row registers itself with the details store when it mounts and stops when it goes: the
 * observer decides when the row is close enough to the viewport to be worth a request, and
 * the batch that answers brings progress, the image and the theme's crests.
 *
 * Every row is two lines of fixed height, at every width (ADR-026): the thumbnail spans both at
 * the row's start; the first line is the course's name, cut to one line with the whole name in
 * its title, and the controls (the star, the archive control) at its end; the second line holds
 * the qualifiers in the owner's order - the kind and New chips, the state label, Hidden from
 * students, one crest, the date, the progress bar, the teacher's "no completion" note - and never
 * wraps: what does not fit gives way (styles.css says in which order) or is clipped at its end.
 * The grid places the parts; the DOM keeps the reading order, the name's link first, then the
 * second line (nothing in it is focusable), then the controls, so the focus goes name, star,
 * archive, as the eye does on the first line.
 *
 * A row the learner cannot enter yet - an enrolment application awaiting a decision or on the
 * waiting list, or an enrolment that starts later - is a row like the others except where it
 * cannot be: its name links to the course's enrolment page, not into the course, the state label
 * on the second line says which situation it is in, and it has no star, no archive control and no
 * progress; the batch answers it with its image and crest only. It keeps the same two lines.
 *
 * Nothing that arrives with the batch moves the row or its controls: the two lines have a fixed
 * height and the controls their own cell, so the answer only fills the second line in - the
 * skeleton in the bar's place while the batch is out, then the bar, or the completed label and
 * no bar, which reserves no width.
 *
 * The row is the course card contract's list surface (moodle-dev/docs/course-card/CONTRACT.md, section 1):
 * once complete, the bar goes and the state label is the green seal (D4). Boost Union's settings (CardFlags)
 * take the thumbnail away (a 4 px inline-start edge instead, green once complete) and the progress bar.
 * Slot 2, the course's kind and then New, both the light chip (ADR-021 decision 2.6), leads the second line;
 * a course hidden from students says so beside the state label wherever it sits among visible ones
 * (decision 1.8).
 *
 * @module     block_compass/Row
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const U=({row:e,config:a,now:k,lang:N,detail:n,waiting:r,observe:u,kinds:R,markhidden:w,archived:y,onArchive:P,onToggleFavourite:x,busy:C,scope:E})=>{const{labels:o}=a,f=e.opened||0,m=H(e),T=M(e,E),v=A(null);$(()=>{const g=v.current;if(g)return u(e.id,g)},[u,e.id]);const c=m&&!r&&n!==void 0,p=c&&I(n.progress),b=!a.card.thumb;let d=s("span",{className:"compass-row-thumb-fill compass-card-img-empty"});r?d=s("span",{className:"compass-row-thumb-fill compass-skeleton"}):n?.hasimage&&(d=s("img",{className:"compass-row-thumb-fill",src:n.imageurl,alt:"",loading:"lazy"}));let l=null;e.pend?l=o.pendingmeta:e.lock!==void 0?l=e.lock===""?o.lockedmeta_step:h(o.lockedmeta_until,e.lock):m&&(l=f>0?h(o.lastopened,L(f,k,N)):o.neveropened);const i=e.kd===void 0?void 0:R[e.kd];return t("div",{className:`compass-row${m?"":" compass-row-pending"}${b?" compass-row-nothumb":""}${p?" compass-row-done":""}`,"data-course-id":e.id,ref:v,children:[!b&&s("span",{className:"compass-row-thumb","aria-hidden":"true",children:d}),s("a",{href:T,className:"compass-row-link text-reset text-decoration-none",children:s("span",{className:"compass-row-name",title:e.name,children:e.name})}),t("div",{className:"compass-row-line",children:[i!==void 0&&t("span",{className:"compass-card-kind compass-row-chip",title:i.name,children:[i.icon!==void 0&&s("i",{className:`fa ${i.icon}`,"aria-hidden":"true"}),i.name]}),e.new&&s("span",{className:"compass-card-kind compass-row-chip",title:o.badge_new,children:o.badge_new}),e.ev!==void 0&&s("span",{className:"compass-row-ev small text-muted",title:e.ev,children:e.ev}),s(z,{row:e,labels:o,complete:p}),w&&e.invis&&s(F,{label:o.hiddenfromstudents}),s(K,{badges:n?.badges,label:o.crests,inline:!0}),l!==null&&s("span",{className:"compass-row-meta small text-muted",title:l,children:l}),m&&e.comp&&a.card.progress&&r&&s("div",{className:"compass-row-progress",children:s("span",{className:"compass-skeleton compass-skeleton-progress","aria-hidden":"true"})}),m&&e.comp&&a.card.progress&&c&&!p&&n.hascompletion&&n.progress!==null&&s("div",{className:"compass-row-progress",children:s(B,{progress:n.progress,labels:o,compact:!0})}),c&&!n.hascompletion&&n.teacher&&s("span",{className:"compass-row-nocompletion small text-muted",title:o.nocompletion,children:o.nocompletion})]}),m&&t("span",{className:"compass-row-controls",children:[a.favouritesenabled&&s(S,{courseid:e.id,fullname:e.name,favourite:e.fav,config:a,onToggle:x}),s(D,{courseid:e.id,name:e.name,archived:y,busy:C,config:a,onArchive:P})]})]})};var j=_(U);export{j as default};
