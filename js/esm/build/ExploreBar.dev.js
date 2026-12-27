var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * The filter bar of "All courses": the family's bar (kit.ts) with this block's facts and nouns (ADR-031).
 *
 * The bar draws, folds and owns the keyboard; Explore owns what is in force, its counts and where it is kept.
 * This turns the one into the other: the scopes, the star, the course fields as single-value facets, Organise,
 * the view, and what the open search offers. Paged mode holds no rows to count (ADR-004): no count anywhere, and
 * No grouping in its place, off, with the reason.
 *
 * @module     block_compass/ExploreBar
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useId, useMemo } from "react";
import { FilterBar } from "./kit";
import { fillCount } from "./str";
const searchFloor = /* @__PURE__ */ __name((paged) => paged ? 2 : 1, "searchFloor");
const scopeLabel = /* @__PURE__ */ __name((labels, scope) => ({
  all: labels.chip_all,
  "new": labels.chip_new,
  pending: labels.chip_pending,
  scheduled: labels.chip_scheduled,
  programs: labels.chip_programs
})[scope] ?? scope, "scopeLabel");
const cellsOf = /* @__PURE__ */ __name(({ config, scopes, scope, facets }) => scopes.map((value) => {
  const count = facets.status === null ? void 0 : facets.status[value] ?? 0;
  return {
    value,
    label: scopeLabel(config.labels, value),
    count: value === "all" && scope !== "all" && count === 0 ? void 0 : count
  };
}), "cellsOf");
const facetOf = /* @__PURE__ */ __name((field, counts) => ({
  key: field.key,
  label: field.label,
  kind: "single",
  options: field.values.map((value) => ({
    value: String(value.key),
    label: value.label,
    count: counts === null ? void 0 : counts.get(value.key) ?? 0
  }))
}), "facetOf");
const valuesOf = /* @__PURE__ */ __name((selection) => Object.fromEntries(
  Object.entries(selection).map(([field, value]) => [field, [String(value)]])
), "valuesOf");
const selectionOf = /* @__PURE__ */ __name((values) => Object.fromEntries(
  Object.entries(values).map(([field, [value]]) => [field, Number(value)])
), "selectionOf");
const isSame = /* @__PURE__ */ __name((one, other) => {
  const keys = Object.keys(one);
  return keys.length === Object.keys(other).length && keys.every((key) => one[key] === other[key]);
}, "isSame");
const filtersOf = /* @__PURE__ */ __name(({ config, scopes, scope, star, fields, selection, untyped }) => {
  const { labels } = config;
  const filters = scopes.filter((value) => value !== scope).map((value) => ({
    key: `scope-${value}`,
    label: scopeLabel(labels, value),
    group: labels.status,
    count: untyped.status === null ? void 0 : untyped.status[value] ?? 0,
    candidate: { scope: value }
  }));
  if (config.favouritesenabled && !star) {
    filters.push({ key: "star", label: labels.chip_favourites, count: untyped.star ?? void 0, candidate: { star: true } });
  }
  fields.forEach((field) => {
    const counts = untyped.fields?.get(field.key) ?? null;
    field.values.filter((value) => selection[field.key] !== value.key).forEach((value) => filters.push({
      key: `cf-${field.key}-${value.key}`,
      label: value.label,
      group: field.label,
      count: counts === null ? void 0 : counts.get(value.key) ?? 0,
      candidate: { field: field.key, value: value.key }
    }));
  });
  return filters;
}, "filtersOf");
const candidateOf = /* @__PURE__ */ __name((criterion, filters) => {
  switch (criterion.kind) {
    case "scope":
      return { scope: criterion.value };
    case "favourites":
      return { star: true };
    case "facet":
      return { field: criterion.facet, value: Number(criterion.value) };
    case "item":
      return { courseid: Number(criterion.key) };
    default:
      return filters.find((filter) => filter.key === criterion.key)?.candidate ?? null;
  }
}, "candidateOf");
const ExploreBar = /* @__PURE__ */ __name((props) => {
  const { config, paged, shown, scope, star, fields, selection, facets, untyped, courses, onCriteria, onSelection } = props;
  const { labels } = config;
  const id = useId();
  const filters = useMemo(() => filtersOf(props), [config, props.scopes, scope, star, fields, selection, untyped]);
  const applyFilter = /* @__PURE__ */ __name((key) => {
    const candidate = filters.find((filter) => filter.key === key)?.candidate;
    if (candidate?.field !== void 0 && candidate.value !== void 0) {
      onSelection({ ...selection, [candidate.field]: candidate.value });
    } else if (candidate) {
      onCriteria(candidate.scope ?? scope, candidate.star ?? star);
    }
  }, "applyFilter");
  const changeFields = /* @__PURE__ */ __name((values) => {
    const next = selectionOf(values);
    if (!isSame(next, selection)) {
      onSelection(next);
    }
  }, "changeFields");
  const openCourse = /* @__PURE__ */ __name((key) => {
    const course = courses.find((entry) => String(entry.id) === key);
    if (course) {
      window.location.assign(course.url);
    }
  }, "openCourse");
  const checkScope = /* @__PURE__ */ __name((value) => onCriteria(value, star), "checkScope");
  const toggleStar = /* @__PURE__ */ __name(() => onCriteria(scope, !star), "toggleStar");
  return /* @__PURE__ */ jsxDEV("div", { className: "compass-explore-filters", children: /* @__PURE__ */ jsxDEV(
    FilterBar,
    {
      id,
      label: labels.filterby,
      assets: config.assets,
      words: { things: labels.line_things, thingsOne: labels.line_thing },
      count: paged ? { total: null, silent: true } : { total: shown, spoken: fillCount(labels, "resultsshown", shown), silent: true },
      scope: {
        label: labels.status,
        value: scope,
        cells: cellsOf(props),
        onChange: checkScope
      },
      favourites: config.favouritesenabled ? {
        pressed: star,
        count: facets.star ?? void 0,
        onToggle: toggleStar
      } : void 0,
      facets: fields.map((field) => facetOf(field, facets.fields?.get(field.key) ?? null)),
      values: valuesOf(selection),
      onFacets: changeFields,
      onPreview: (criterion) => props.onPreview(criterion === null ? null : candidateOf(criterion, filters)),
      panelOpen: props.panelopen,
      onPanel: props.onPanel,
      organise: {
        group: {
          // The rows of paged mode come a page of one group at a time: it is grouped whatever is stored.
          value: paged ? "category" : props.group,
          choices: [
            { value: "category", label: labels.organise_group_category, icon: "groupcategory" },
            {
              value: "none",
              label: labels.organise_group_none,
              icon: "groupnone",
              unavailable: paged ? labels.organise_group_none_paged : void 0
            }
          ],
          onChange: props.onGroup
        },
        sort: {
          value: props.sort,
          choices: [
            { value: "name", label: labels.organise_sort_name, icon: "sortname" },
            { value: "recent", label: labels.organise_sort_recent, icon: "sortrecent" }
          ],
          onChange: props.onSort
        }
      },
      view: { value: props.view, choices: [{ value: "cards" }, { value: "list" }], onChange: props.onView },
      search: config.showsearch ? {
        value: props.query,
        min: searchFloor(paged),
        placeholder: labels.searchcourses,
        "short": labels.searchplaceholder,
        busy: props.searching,
        onChange: props.onQuery,
        suggestions: {
          filters,
          items: courses.map((course) => ({ key: String(course.id), label: course.name })),
          itemsLabel: labels.line_suggestcourses,
          onFilter: applyFilter,
          onItem: openCourse
        }
      } : void 0,
      onClearFilters: props.onClearFilters,
      onClearAll: props.onClearAll
    },
    void 0,
    false,
    {
      fileName: "public/blocks/compass/js/esm/src/ExploreBar.tsx",
      lineNumber: 308,
      columnNumber: 13
    }
  ) }, void 0, false, {
    fileName: "public/blocks/compass/js/esm/src/ExploreBar.tsx",
    lineNumber: 307,
    columnNumber: 9
  });
}, "ExploreBar");
var ExploreBar_default = ExploreBar;
export {
  ExploreBar_default as default,
  searchFloor
};
//# sourceMappingURL=ExploreBar.dev.js.map
