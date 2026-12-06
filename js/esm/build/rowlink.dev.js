var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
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
 */
import { isEnrolled } from "./filter";
const RELEASED_UNDER_PROGRAMS = "course";
const programPage = /* @__PURE__ */ __name((row) => {
  const root = `${window.M.cfg.wwwroot}/`;
  return row.purl !== void 0 && row.purl.startsWith(root) ? row.purl : null;
}, "programPage");
const rowUrl = /* @__PURE__ */ __name((row, scope) => {
  const program = programPage(row);
  if (row.lock !== void 0 && program !== null) {
    return program;
  }
  if (isEnrolled(row)) {
    if (scope === "programs" && program !== null && RELEASED_UNDER_PROGRAMS === "program") {
      return program;
    }
    return `${window.M.cfg.wwwroot}/course/view.php?id=${row.id}`;
  }
  return `${window.M.cfg.wwwroot}/enrol/index.php?id=${row.id}`;
}, "rowUrl");
export {
  RELEASED_UNDER_PROGRAMS,
  rowUrl
};
//# sourceMappingURL=rowlink.dev.js.map
