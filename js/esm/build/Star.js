import{useState as f}from"react";import{markup as m}from"./markup";import{fill as p}from"./str";import{jsx as s}from"react/jsx-runtime";var b=({courseid:a,fullname:r,favourite:o,config:i,onToggle:l})=>{let[t,e]=f(!1),{labels:u,icons:n}=i,c=async()=>{if(!t){e(!0);try{await l(a,!o,r)}finally{e(!1)}}};return s("button",{type:"button",className:"compass-star btn btn-link p-1","aria-disabled":t||void 0,"aria-pressed":o,"aria-label":p(u.favouritecourse,r),onClick:c,children:s("span",{className:"icon-no-margin",dangerouslySetInnerHTML:m(o?n.staron:n.staroff)})})},k=b;export{k as default};
/**
 * The favourite star: the core course star, toggled without a reload.
 *
 * The write goes to core_course_set_favourite_courses, so the star agrees with the
 * Course overview block and this plugin owns no favourite rows.
 *
 * The icons arrive as server-rendered markup, because there is no pix helper for ESM:
 * the shell renders each pix_icon once (classes/output/block.php) and ships the result.
 * Setting it as inner HTML is safe because it is core's own output, never user data.
 *
 * @module     block_compass/Star
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
//# sourceMappingURL=Star.js.map
