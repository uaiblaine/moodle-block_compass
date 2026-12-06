import{memo as R}from"react";import k from"./Row";import h from"./RowCard";import{jsx as i}from"react/jsx-runtime";/**
 * The rows of one group, or of the flat list, in the view the reader chose.
 *
 * The one place that knows there are two views. The cards view is a grid whose column
 * count the caller decides - three without the category index, two with it, one under 640 px
 * of section width - so a lone card on the last line keeps its column.
 *
 * @module     block_compass/RowList
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const N=({rows:e,view:u,columns:b,categoryof:f,config:r,now:s,lang:a,details:y,kinds:n,markhidden:t,archived:d,onArchive:m,onToggleFavourite:l,busy:c,scope:v})=>{const{records:g,waiting:p,observe:w}=y;return u==="cards"?i("div",{className:`compass-rowcards compass-rowcards-${b}`,role:"list",children:e.map(o=>i("div",{className:"compass-rowcards-item",role:"listitem",children:i(h,{row:o,category:f(o),config:r,now:s,lang:a,detail:g[o.id],waiting:!!p[o.id],observe:w,kinds:n,markhidden:t,archived:d,onArchive:m,onToggleFavourite:l,busy:c,scope:v})},o.id))}):i("div",{className:"compass-rows",role:"list",children:e.map(o=>i("div",{className:"compass-rows-item",role:"listitem",children:i(k,{row:o,config:r,now:s,lang:a,detail:g[o.id],waiting:!!p[o.id],observe:w,kinds:n,markhidden:t,archived:d,onArchive:m,onToggleFavourite:l,busy:c,scope:v})},o.id))})};var P=R(N);export{P as default};
