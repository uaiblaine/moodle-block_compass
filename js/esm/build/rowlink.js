import{isEnrolled as t}from"./filter";/**
 * Where a tier 3 row leads: the one decision every surface that links a row asks (Row, RowCard, the preview).
 *
 * A course the learner can enter opens the course; one they cannot enter yet - an application, an enrolment that
 * starts later - opens its enrolment page; one they wait for in a program (lock) opens the page that leads to their
 * program (purl, built by local_unlistedcourses on the server: the one program's page, or the list of their programs
 * when several hold the course). A released course of their programs, under the Programs scope, opens what
 * RELEASED_UNDER_PROGRAMS says: the owner has not decided yet, and the recommendation, the course, is what ships.
 *
 * The program page's address comes from the server, so it is followed only when it is this site's: anything else
 * falls back to the address built from the id.
 *
 * @module     block_compass/rowlink
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const e="course",i=r=>{const o=`${window.M.cfg.wwwroot}/`;return r.purl!==void 0&&r.purl.startsWith(o)?r.purl:null},l=(r,o)=>{const n=i(r);return r.lock!==void 0&&n!==null?n:t(r)?o==="programs"&&n!==null&&e==="program"?n:`${window.M.cfg.wwwroot}/course/view.php?id=${r.id}`:`${window.M.cfg.wwwroot}/enrol/index.php?id=${r.id}`};export{e as RELEASED_UNDER_PROGRAMS,l as rowUrl};
