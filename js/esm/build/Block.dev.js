var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * Tier 1: one request on first paint, then the strips.
 *
 * Everything the block shows is rendered from here: the loading and error states,
 * the four strips, the cards, the one ghost card, the pending notice, the empty state,
 * the live region - and, once a ghost or a heading link has been pressed, tier 3. Opening
 * tier 3 is a state change, and no code outside React touches the block's DOM.
 *
 * The block also owns the "Reconnecting…" line the repository's bounded retry reports through,
 * and the amber notice with a way back from a failed first paint. There is no permanent reload
 * control: a way back appears only once a load has failed, as RetryNotice (ADR-014 amendment 11).
 *
 * While tier 1's request travels, its place is held by the skeleton the shell drew before any JavaScript ran
 * (ADR-018): Tier1Skeleton draws the same markup from the model in the props, so React's mount swaps like for
 * like, and the cards then replace it. The loading announcement is a visually hidden status region, so it
 * leaves no height behind. Once tier 1 has settled (answered, no card's progress still on its way, no
 * failure), the shape it settled to is written to the block_compass_tier1 preference, only when it differs
 * from the one the shell shipped (tier1shape.ts), for the next first paint.
 *
 * Where the shell shipped the calendar props, the calendar strip sits first, above the status line
 * (ADR-014 decision 2). It reserves its place from the first paint and asks for its counts or its
 * days only once tier 1's request has settled, answered or failed: the turn handed down is 0 until
 * then, and Try again on tier 1 bumps it once tier 1 has been asked again, so the strip asks again
 * for whatever of its own failed.
 *
 * Where the shell shipped the news props, the open-courses line (ADR-017, OpenCourses.tsx) is asked for
 * once tier 1 has settled: with the calendar, in the same request as the strip's first read (amendment 1),
 * which the block starts at that moment and hands out, the strip's share to CalendarStrip and the news to
 * useNews(), each awaited under its consumer's own sequence number; without the calendar, alone. It is
 * drawn where decision 7 puts it once the strip's answer is in, from what the block already holds and with
 * no request for it: with no active course, in tier
 * 1's empty state as tiles; without the calendar here, the full line at the top of the content; while Up
 * next shows, the compact sentence below tier 1's first strip; otherwise under the calendar, the full line
 * when the counts in hand show nothing late, today or tomorrow, the compact sentence when they do.
 *
 * @module     block_compass/Block
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { Fragment, useCallback, useEffect, useMemo, useRef, useState } from "react";
import CalendarStrip, { calendarNarrow } from "./CalendarStrip";
import OpenCourses, { newsNarrow, useNews } from "./OpenCourses";
import Strip from "./Strip";
import Ghost from "./Ghost";
import Explore from "./Explore";
import RetryNotice from "./RetryNotice";
import Tier1Skeleton from "./Tier1Skeleton";
import { notify } from "./notify";
import { cardColumns } from "./columns";
import { fill, fillCount, fillObject } from "./str";
import { seedCalendarPreference } from "./calendarpref";
import { ghostDrawn, rememberShape, settledShape } from "./tier1shape";
import { getAttention, getCardDetails, getStripWithNews, isTransportFailure, onRetry, setFavourite } from "./repository";
const CHIP_OF_KIND = {
  tier2: null,
  "new": "new",
  favourites: "favourites",
  pending: "pending",
  scheduled: "scheduled"
};
const specialLine = /* @__PURE__ */ __name((labels, counts) => [
  counts.locked > 0 ? fillCount(labels, "ghost_locked", counts.locked) : "",
  counts.invisible > 0 ? fillCount(labels, "ghost_invisible", counts.invisible) : "",
  counts.archived > 0 ? fillCount(labels, "ghost_archived", counts.archived) : ""
].filter((part) => part !== "").join(" \xB7 "), "specialLine");
const DETAILS_BATCH = 24;
const bracketsOf = /* @__PURE__ */ __name((width) => ({
  columns: cardColumns(width),
  newsnarrow: newsNarrow(width),
  calnarrow: calendarNarrow(width)
}), "bracketsOf");
const sameBrackets = /* @__PURE__ */ __name((a, b) => a.columns === b.columns && a.newsnarrow === b.newsnarrow && a.calnarrow === b.calnarrow, "sameBrackets");
const withCard = /* @__PURE__ */ __name((data, courseid, change) => {
  const strip = /* @__PURE__ */ __name((cards) => cards.map((card) => card.id === courseid ? change(card) : card), "strip");
  return {
    ...data,
    "continue": strip(data.continue),
    "new": strip(data.new),
    favourites: strip(data.favourites),
    scheduled: strip(data.scheduled)
  };
}, "withCard");
const detailsWanted = /* @__PURE__ */ __name((payload, generated) => {
  const cards = [payload.continue, payload.new, payload.favourites, payload.scheduled].flat();
  const pending = new Set(cards.filter((card) => card.pending).map((card) => card.id));
  const imageless = generated ? cards.filter((card) => !card.hasimage).map((card) => card.id) : [];
  return { pending, ids: Array.from(/* @__PURE__ */ new Set([...pending, ...imageless])) };
}, "detailsWanted");
const Block = /* @__PURE__ */ __name((config) => {
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [exploring, setExploring] = useState(false);
  const [chip, setChip] = useState(null);
  const [reveal, setReveal] = useState(0);
  const [starred, setStarred] = useState(null);
  const [reconnecting, setReconnecting] = useState(null);
  const kept = useRef(null);
  const [announcement, setAnnouncement] = useState({ text: "", at: 0 });
  const seq = useRef(0);
  const root = useRef(null);
  const [brackets, setBrackets] = useState(() => bracketsOf(0));
  const blockwidth = useRef(0);
  const [calendarturn, setCalendarturn] = useState(0);
  const [first, setFirst] = useState(null);
  const settled = useRef(false);
  const stripopen = useRef(config.calendar?.state.open ?? false);
  const [pointed, setPointed] = useState(null);
  const [dayCourses, setDayCourses] = useState([]);
  const [weight, setWeight] = useState(null);
  const { labels } = config;
  useState(() => {
    seedCalendarPreference(config.calendar, config.news);
    return true;
  });
  const newsready = calendarturn > 0 && (!config.calendar || first !== null);
  const news = useNews(config.news, newsready, calendarturn, first?.news ?? null);
  const onWeight = useCallback((next) => {
    setWeight((current) => ({ ...next, weighed: next.weighed || (current?.weighed ?? false) }));
  }, []);
  const announce = useCallback((text) => {
    setAnnouncement((current) => ({ text, at: current.at + 1 }));
  }, []);
  useEffect(() => {
    onRetry((attempt, attempts) => setReconnecting(attempt === 0 ? null : { attempt, attempts }));
    return () => onRetry(null);
  }, []);
  const settleTier1 = useCallback(() => {
    if (settled.current) {
      return;
    }
    settled.current = true;
    const line = config.news;
    if (config.calendar && line && line.enabled && line.signin <= 0) {
      setFirst(getStripWithNews(stripopen.current));
    }
    setCalendarturn(1);
  }, [config.calendar, config.news]);
  const load = useCallback(async (keep = false) => {
    const mine = seq.current + 1;
    seq.current = mine;
    setError(null);
    if (!keep) {
      setData(null);
    }
    let payload;
    try {
      payload = await getAttention();
    } catch (e) {
      if (seq.current === mine) {
        setError((isTransportFailure(e) ? labels.connectionlost : labels.loaderror) || "");
        settleTier1();
      }
      return;
    }
    if (seq.current !== mine) {
      return;
    }
    setData(payload);
    settleTier1();
    const generated = config.card.generated && config.card.cover;
    const { pending, ids } = detailsWanted(payload, generated);
    for (let at = 0; at < ids.length; at += DETAILS_BATCH) {
      const batch = ids.slice(at, at + DETAILS_BATCH);
      let answer;
      try {
        answer = await getCardDetails(batch, generated);
      } catch (e) {
        const left = ids.slice(at).filter((id) => pending.has(id));
        if (seq.current === mine && left.length) {
          setError(labels.progresserror || "");
          setData((current) => current ? left.reduce(
            (into, id) => withCard(into, id, (card) => ({ ...card, pending: false })),
            current
          ) : current);
        }
        return;
      }
      if (seq.current !== mine) {
        return;
      }
      setData((current) => current ? answer.details.reduce(
        (into, detail) => withCard(into, detail.id, (card) => ({
          ...card,
          // The progress only where it was asked for: the rest of the card is get_attention's.
          ...pending.has(detail.id) ? {
            pending: false,
            hascompletion: detail.hascompletion,
            progress: detail.progress,
            teacher: detail.teacher
          } : {},
          // The generated image only where the card had none.
          ...!card.hasimage && detail.hasimage ? { imageurl: detail.imageurl, hasimage: true } : {}
        })),
        current
      ) : current);
    }
  }, [labels, settleTier1, config.card.generated, config.card.cover]);
  useEffect(() => {
    load();
  }, [load]);
  useEffect(() => {
    const shape = data && error === null ? settledShape(data, config.strips, config.favouritesenabled, config.pendingenabled) : null;
    if (shape) {
      rememberShape(config.tier1, shape);
    }
  }, [data, error, config.strips, config.favouritesenabled, config.pendingenabled, config.tier1]);
  useEffect(() => {
    const element = root.current;
    if (!element || typeof ResizeObserver === "undefined") {
      return void 0;
    }
    const observer = new ResizeObserver((entries) => {
      const width = entries[0].contentRect.width;
      blockwidth.current = width;
      const next = bracketsOf(width);
      setBrackets((current) => sameBrackets(current, next) ? current : next);
    });
    observer.observe(element);
    return () => observer.disconnect();
  }, []);
  useEffect(() => {
    const again = /* @__PURE__ */ __name(() => {
      if (error !== null) {
        load();
      }
    }, "again");
    window.addEventListener("online", again);
    return () => window.removeEventListener("online", again);
  }, [error, load]);
  const refreshAttention = useCallback(() => load(true), [load]);
  const retry = useCallback(async () => {
    await load();
    setCalendarturn((current) => current + 1);
  }, [load]);
  const toggleFavourite = useCallback(async (courseid, favourite, fullname) => {
    try {
      await setFavourite(courseid, favourite);
    } catch (e) {
      await notify(labels.favouriteerror || "");
      return;
    }
    setData((current) => current ? withCard(current, courseid, (card) => ({ ...card, isfavourite: favourite })) : current);
    setStarred({ courseid, favourite });
    announce(fill(favourite ? labels.favouriteadded : labels.favouriteremoved, fullname));
  }, [labels, announce]);
  const explore = useCallback(async (kind) => {
    setChip(CHIP_OF_KIND[kind]);
    setExploring(true);
    setReveal((current) => current + 1);
  }, []);
  const shown = data ? data.continue.length + data.new.length + data.favourites.length + data.scheduled.length : 0;
  const overflows = useMemo(() => {
    const stripoverflow = /* @__PURE__ */ __name((kind, count, text, label) => {
      if (count <= 0) {
        return null;
      }
      return { count, kind, text: fillCount(labels, text, count), label: fillCount(labels, label, count) };
    }, "stripoverflow");
    return data ? {
      "continue": null,
      "new": stripoverflow("new", data.counts.newmore, "strip_more_new", "strip_more_new_label"),
      favourites: stripoverflow(
        "favourites",
        data.counts.favouritesmore,
        "strip_more_favourites",
        "strip_more_favourites_label"
      ),
      scheduled: stripoverflow(
        "scheduled",
        data.counts.scheduledmore,
        "strip_more_scheduled",
        "strip_more_scheduled_label"
      )
    } : {};
  }, [data, labels]);
  const activestrips = config.strips.filter((strip) => strip.name !== "scheduled");
  const ghost = useMemo(() => {
    const ghosttext = data && data.counts.more === 1 && labels.ghost_more_one ? labels.ghost_more_one : labels.ghost_more;
    return data && ghostDrawn(data.counts) && !exploring ? { count: data.counts.more, text: ghosttext, cta: labels.ghost_explore, line: specialLine(labels, data.counts) } : null;
  }, [data, exploring, labels]);
  const specialonly = data !== null && data.counts.more === 0 && specialLine(labels, data.counts) !== "";
  const laststrip = data ? [...activestrips].reverse().find((strip) => data[strip.name].length > 0)?.name ?? null : null;
  const { columns } = brackets;
  const pendingcount = data && config.pendingenabled ? data.counts.pending : 0;
  let newsplace = null;
  let newsmode = "full";
  if (data && shown === 0 && data.counts.total === 0) {
    newsplace = "empty";
    newsmode = "tiles";
  } else if (!config.calendar) {
    newsplace = "top";
  } else if (weight !== null && weight.weighed) {
    newsplace = weight.upnext && data ? "below" : "under";
    newsmode = weight.upnext || weight.busy ? "compact" : "full";
  }
  const firststrip = data ? config.strips.find((strip) => data[strip.name].length > 0)?.name ?? null : null;
  const newsAt = /* @__PURE__ */ __name((place) => config.news && newsplace === place ? /* @__PURE__ */ jsxDEV(OpenCourses, { config, news: config.news, state: news, mode: newsmode, narrow: brackets.newsnarrow }, void 0, false, {
    fileName: "public/blocks/compass/js/esm/src/Block.tsx",
    lineNumber: 636,
    columnNumber: 9
  }) : null, "newsAt");
  const notice = /* @__PURE__ */ __name((kind, text, label, view) => /* @__PURE__ */ jsxDEV("p", { className: "compass-strip-note small text-muted", "data-region": `${kind}-notice`, children: [
    text,
    " \xB7 ",
    /* @__PURE__ */ jsxDEV(
      "button",
      {
        type: "button",
        className: "btn btn-link btn-sm p-0 align-baseline compass-linkbtn",
        "aria-label": label,
        onClick: () => explore(kind),
        children: view
      },
      void 0,
      false,
      {
        fileName: "public/blocks/compass/js/esm/src/Block.tsx",
        lineNumber: 654,
        columnNumber: 13
      }
    )
  ] }, void 0, true, {
    fileName: "public/blocks/compass/js/esm/src/Block.tsx",
    lineNumber: 651,
    columnNumber: 9
  }), "notice");
  return /* @__PURE__ */ jsxDEV("div", { ref: root, className: "compass-body", tabIndex: -1, children: [
    config.calendar && /* @__PURE__ */ jsxDEV(
      CalendarStrip,
      {
        config,
        calendar: config.calendar,
        turn: calendarturn,
        narrow: brackets.calnarrow,
        blockwidth,
        pointedCourse: pointed,
        onOpenCourses: setDayCourses,
        batched: first?.strip ?? null,
        stripopen,
        onWeight
      },
      void 0,
      false,
      {
        fileName: "public/blocks/compass/js/esm/src/Block.tsx",
        lineNumber: 670,
        columnNumber: 17
      }
    ),
    newsAt("top"),
    newsAt("under"),
    reconnecting !== null && /* @__PURE__ */ jsxDEV("div", { className: "compass-status compass-reconnecting text-muted small", role: "status", "aria-live": "polite", children: fillObject(labels.reconnecting, {
      attempt: String(reconnecting.attempt),
      attempts: String(reconnecting.attempts)
    }) }, void 0, false, {
      fileName: "public/blocks/compass/js/esm/src/Block.tsx",
      lineNumber: 686,
      columnNumber: 17
    }),
    !data && error === null && reconnecting === null && /* @__PURE__ */ jsxDEV("div", { className: "compass-status visually-hidden", role: "status", "aria-live": "polite", children: labels.loading }, void 0, false, {
      fileName: "public/blocks/compass/js/esm/src/Block.tsx",
      lineNumber: 696,
      columnNumber: 17
    }),
    !data && error === null && /* @__PURE__ */ jsxDEV(Tier1Skeleton, { skeleton: config.tier1.skeleton }, void 0, false, {
      fileName: "public/blocks/compass/js/esm/src/Block.tsx",
      lineNumber: 700,
      columnNumber: 41
    }),
    error !== null && /* @__PURE__ */ jsxDEV(RetryNotice, { message: error, retrying: false, config, onRetry: retry }, void 0, false, {
      fileName: "public/blocks/compass/js/esm/src/Block.tsx",
      lineNumber: 702,
      columnNumber: 17
    }),
    data && config.strips.map((strip) => /* @__PURE__ */ jsxDEV(Fragment, { children: [
      /* @__PURE__ */ jsxDEV(
        Strip,
        {
          name: strip.name,
          title: strip.title,
          cards: data[strip.name],
          ghost: strip.name !== "scheduled" && strip.name === laststrip ? ghost : null,
          overflow: overflows[strip.name] || null,
          columns,
          config,
          onToggleFavourite: toggleFavourite,
          onExplore: explore,
          litIds: dayCourses,
          onPoint: setPointed
        },
        void 0,
        false,
        {
          fileName: "public/blocks/compass/js/esm/src/Block.tsx",
          lineNumber: 706,
          columnNumber: 21
        }
      ),
      strip.name === "new" && pendingcount > 0 && notice(
        "pending",
        fillCount(labels, "pendingnotice", pendingcount),
        labels.pendingnoticelabel,
        labels.pendingnoticeview
      ),
      strip.name === firststrip && newsAt("below")
    ] }, strip.name, true, {
      fileName: "public/blocks/compass/js/esm/src/Block.tsx",
      lineNumber: 705,
      columnNumber: 17
    })),
    data && firststrip === null && newsAt("below"),
    ghost && laststrip === null && /* @__PURE__ */ jsxDEV("div", { className: `compass-ghost-wrap compass-cards-${columns}`, children: /* @__PURE__ */ jsxDEV(
      Ghost,
      {
        count: ghost.count,
        text: ghost.text,
        cta: ghost.cta,
        line: ghost.line,
        kind: "tier2",
        onExplore: explore
      },
      void 0,
      false,
      {
        fileName: "public/blocks/compass/js/esm/src/Block.tsx",
        lineNumber: 735,
        columnNumber: 21
      }
    ) }, void 0, false, {
      fileName: "public/blocks/compass/js/esm/src/Block.tsx",
      lineNumber: 734,
      columnNumber: 17
    }),
    data && shown === 0 && !specialonly && /* @__PURE__ */ jsxDEV("p", { className: "compass-empty text-muted", children: data.counts.total === 0 && !ghostDrawn(data.counts) ? labels.nocourses : labels.emptyattention }, void 0, false, {
      fileName: "public/blocks/compass/js/esm/src/Block.tsx",
      lineNumber: 746,
      columnNumber: 17
    }),
    newsAt("empty"),
    exploring && /* @__PURE__ */ jsxDEV("div", { className: "compass-explore-wrap", children: /* @__PURE__ */ jsxDEV(
      Explore,
      {
        config,
        chip,
        reveal,
        starred,
        reconnecting,
        kept,
        announce,
        onChanged: refreshAttention
      },
      void 0,
      false,
      {
        fileName: "public/blocks/compass/js/esm/src/Block.tsx",
        lineNumber: 753,
        columnNumber: 21
      }
    ) }, void 0, false, {
      fileName: "public/blocks/compass/js/esm/src/Block.tsx",
      lineNumber: 752,
      columnNumber: 17
    }),
    /* @__PURE__ */ jsxDEV("span", { className: "visually-hidden", role: "alert", "aria-live": "assertive", children: /* @__PURE__ */ jsxDEV("span", { children: announcement.text }, announcement.at, false, {
      fileName: "public/blocks/compass/js/esm/src/Block.tsx",
      lineNumber: 768,
      columnNumber: 17
    }) }, void 0, false, {
      fileName: "public/blocks/compass/js/esm/src/Block.tsx",
      lineNumber: 767,
      columnNumber: 13
    })
  ] }, void 0, true, {
    fileName: "public/blocks/compass/js/esm/src/Block.tsx",
    lineNumber: 668,
    columnNumber: 9
  });
}, "Block");
var Block_default = Block;
export {
  Block_default as default
};
//# sourceMappingURL=Block.dev.js.map
