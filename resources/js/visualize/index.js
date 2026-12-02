/**
 * Visualize (app/responses/visualize), bundled with its engine (resources/js/libs/surveyr_analytics) and the app's charts
 * (charts/index.js, window.pcCharts): draws the open tab's cards from #visualizeConfig. The engine keeps the visual each
 * chart shows (a viewer's switch, not saved); this script follows it: the chart pane or the table pane and the pressed
 * visual button. The add / edit chart panels are charts/form.js's.
 * Other texts page through ResponsesVisualizeController@answers; a chart downloads as a PNG. Printing (the Print
 * button, or the browser's own) lays the cards out in rows of two in the tab's order and redraws every chart at half
 * the printed page's width first, then puts the columns back (app.css @media print colours and breaks the pages).
 *
 * Masonry: the cards are dealt, in the tab's order, into as many columns as fit (each at least COLUMN_MIN wide; two
 * at most, each at most 720px, under THREE_COLUMNS_FROM charts),
 * every card to the column that's shortest so far, so the order reads across and the columns end close together.
 * The shorter columns then reach for the tallest: their charts are drawn taller first (each by at most GROW_SHARE of
 * its height); what that leaves, each card grows by at most STRETCH_MAX, its body pushed down so the charts line up
 * along the bottom; a gap bigger than that is left, rather than cards turning into empty boxes.
 * A line across many points (more than WIDE_POINTS) is drawn wide: a row of its own with one column beside it (2:1
 * with three columns, 1:1 with two), the charts after it stacked in that column until they reach its height.
 *
 * Tabs switch in place (switchTab): the next tab's board, bar and config are fetched and swapped in, without a reload.
 */
import "../charts/index.js";
import { chartForms } from "../charts/form.js";
import { downloadCard, paintCard } from "../charts/cards.js";
import { createAnalytics } from "../libs/surveyr_analytics/src/index.js";
import { mapCards } from "./map.js";

/** Sets the page up; does nothing on a page without #visualizeConfig. */
function visualize() {
  const configEl = document.getElementById("visualizeConfig");
  if (!configEl) return;

  // the open tab's state: read again when another tab is switched to in place (switchTab)
  let config = JSON.parse(configEl.textContent);
  const root = document.documentElement;
  let analytics = engine(config);
  let cards = cardsOnPage();
  let board = document.querySelector(".pc-viz");

  /** The analytics engine over a tab's summaries. */
  function engine(settings) {
    return createAnalytics({
      summaries: settings.summaries,
      strings: settings.strings,
      locale: root.lang,
      rtl: root.dir === "rtl",
    });
  }

  /** The cards on the page, by chart. */
  function cardsOnPage() {
    return new Map([...document.querySelectorAll("[data-viz-card]")].map((card) => [card.dataset.vizCard, card]));
  }

  // the add / edit chart panels
  chartForms(config);

  /** Narrowest a column gets, and the gap between columns and cards (app.css .pc-viz-column). */
  const COLUMN_MIN = 420;
  const GAP = 16;

  /** Most a card grows to line a column's bottom up with the tallest. */
  const STRETCH_MAX = 96;

  /** Most a chart is drawn taller to line a column's bottom up with the tallest, as a share of its own height. */
  const GROW_SHARE = 0.5;

  /** Fewer charts than this go in at most two columns (each at most 720px wide, app.css .pc-viz-two). */
  const THREE_COLUMNS_FROM = 6;

  /** How many columns fit a width: never more than the charts, and three only from THREE_COLUMNS_FROM charts. */
  const columnsAt = (width) =>
    Math.max(1, Math.min(cards.size < THREE_COLUMNS_FROM ? 2 : 3, cards.size, Math.floor((width + GAP) / (COLUMN_MIN + GAP))));

  /** Most points a line chart takes in one column; with more it's drawn across two. */
  const WIDE_POINTS = 10;

  /** Deals the shown cards into columns, shortest first, then evens out their bottoms. */
  function pack() {
    if (!board || !cards.size) return;
    // never more columns than charts, so one or two charts take the width there is
    const count = columnsAt(board.clientWidth);

    board.querySelectorAll(".pc-viz-columns").forEach((segment) => segment.remove());
    board.classList.add("pc-viz-packed");
    board.classList.toggle("pc-viz-two", count === 2);

    // runs of cards dealt into columns; a wide chart (with room for one) a band of its own between them
    let run = [];
    const flush = () => {
      if (!run.length) return;
      const holder = document.createElement("div");
      holder.className = "pc-viz-columns";
      const columns = Array.from({ length: Math.min(count, run.length) }, () => {
        const column = document.createElement("div");
        column.className = "pc-viz-column";
        holder.append(column);
        return column;
      });
      board.append(holder);
      // what the column's cards fill (the column itself is stretched to the row's height)
      const filled = (column) => [...column.children].reduce((sum, card) => sum + card.offsetHeight + GAP, 0);
      run.forEach((card) => columns.reduce((low, column) => (filled(column) < filled(low) ? column : low)).append(card));
      run = [];
    };
    const entries = [...cards.entries()];
    for (let index = 0; index < entries.length; index++) {
      const [name, card] = entries[index];
      card.style.minHeight = "";
      if (count < 2 || !isWide(name)) {
        run.push(card);
        continue;
      }
      flush();

      // the wide chart beside one column (2:1 with three columns, 1:1 with two), the charts after it stacked in that
      // column until they reach its height; the row is then evened like any run of columns
      const row = document.createElement("div");
      row.className = "pc-viz-columns pc-viz-wide-row";
      const band = document.createElement("div");
      band.className = count === 3 ? "pc-viz-column pc-viz-wide-column" : "pc-viz-column";
      band.dataset.vizWide = "";
      band.append(card);
      const side = document.createElement("div");
      side.className = "pc-viz-column";
      row.append(band, side);
      board.append(row);
      // measured by their cards: the columns themselves stretch to the row's height
      const stacked = () => [...side.children].reduce((sum, item) => sum + item.offsetHeight + GAP, 0);
      while (index + 1 < entries.length && !isWide(entries[index + 1][0]) && stacked() < card.offsetHeight) {
        const [, next] = entries[++index];
        next.style.minHeight = "";
        side.append(next);
      }
      if (!side.children.length) side.remove();
    }
    flush();
    even();
  }

  /** Whether a chart is drawn wide (two columns): a line across more than WIDE_POINTS groups or steps. */
  function isWide(name) {
    const summary = analytics.summary(name);
    const points = (summary.groups || summary.categories || []).length;
    return analytics.visual(name) === "line" && points > WIDE_POINTS;
  }

  /** Puts the cards back in the tab's order, unstretched (for print, which is one column). */
  function unpack() {
    if (!board?.classList.contains("pc-viz-packed")) return;
    cards.forEach((card) => {
      card.style.minHeight = "";
      board.append(card);
    });
    board.querySelectorAll(".pc-viz-columns").forEach((segment) => segment.remove());
    board.classList.remove("pc-viz-packed", "pc-viz-two");
  }
  /**
   * A chart's width on paper: half an A4 page's content (186mm ≈ 703px, app.css @page, less the 16px between the two
   * cards of a row) less the card's padding and border. Set, never measured: a chart measured at print time takes the
   * screen's size, as the legacy reports' did.
   */
  const PRINT_CHART_WIDTH = Math.floor((703 - GAP) / 2) - 2 * 20 - 2;

  let printing = false;

  /** Rows of two cards in the tab's order, every shown chart redrawn at the print width, legends beneath. */
  function printLayout() {
    if (printing) return;
    printing = true;
    unpack();

    const shown = [...cards.values()];
    for (let index = 0; index < shown.length; index += 2) {
      const row = document.createElement("div");
      row.className = "pc-viz-print-row";
      row.append(...shown.slice(index, index + 2));
      board.append(row);
    }

    shown.forEach((card) => paintCard(analytics, card, PRINT_CHART_WIDTH));
  }

  /** Back to the columns, every chart redrawn at its column's width. */
  function screenLayout() {
    if (!printing) return;
    printing = false;
    board.querySelectorAll(".pc-viz-print-row").forEach((row) => {
      row.replaceWith(...row.children);
    });
    pack();
    cards.forEach((_card, name) => paint(name));
    even();
  }

  window.addEventListener("beforeprint", printLayout);
  window.addEventListener("afterprint", screenLayout);

  /** Stretches the shorter columns' cards toward the tallest column, at most STRETCH_MAX each. */
  function even() {
    board?.querySelectorAll(".pc-viz-columns").forEach(evenColumns);
  }

  /** Evens one run of columns. */
  function evenColumns(holder) {
    const columns = [...holder.querySelectorAll(".pc-viz-column")];
    const shown = columns.map((column) => [...column.children]);
    shown.flat().forEach((card) => (card.style.minHeight = ""));
    columns.forEach((column) => column.classList.remove("pc-viz-column-even"));
    growCharts(shown);
    if (columns.length < 2) return;

    const heights = shown.map((list) => list.reduce((sum, card) => sum + card.offsetHeight, 0) + GAP * Math.max(0, list.length - 1));
    const tallest = Math.max(...heights);
    shown.forEach((list, index) => {
      const shortfall = tallest - heights[index];
      if (!list.length || shortfall < 1) return;
      const each = shortfall / list.length;
      // within reach: the column fills exactly (its cards share the room); beyond, each grows by the most allowed
      if (each <= STRETCH_MAX) columns[index].classList.add("pc-viz-column-even");
      else list.forEach((card) => (card.style.minHeight = `${card.offsetHeight + STRETCH_MAX}px`));
    });
  }

  /** A card's drawn chart (its canvas), or null when it shows a table, a map or figures. */
  const chartCanvas = (card) => card.querySelector('[data-viz-pane="chart"]:not([hidden]) [data-pc-chart-canvas]');

  /**
   * Draws the shorter columns' charts taller toward the tallest column: the shortfall shared by the column's charts,
   * each growing by at most GROW_SHARE of its own height. A card is only redrawn when its growth changes.
   */
  function growCharts(shown) {
    const grown = (card) => Number(card.dataset.vizGrow || 0);
    const heights = shown.map((list) => list.reduce((sum, card) => sum + card.offsetHeight - grown(card), 0) + GAP * Math.max(0, list.length - 1));
    const tallest = Math.max(...heights);

    shown.forEach((list, index) => {
      const charted = shown.length > 1 ? list.filter(chartCanvas) : [];
      const each = charted.length ? (tallest - heights[index]) / charted.length : 0;
      list.forEach((card) => {
        const canvas = charted.includes(card) && chartCanvas(card);
        const grow = canvas ? Math.floor(Math.min(each, (parseFloat(canvas.style.minHeight) - grown(card)) * GROW_SHARE)) : 0;
        if (grow === grown(card)) return;
        card.dataset.vizGrow = grow;
        paintCard(analytics, card);
      });
    });
  }

  /** Brings a card in line with the engine (charts/cards.js). */
  function paint(name) {
    const card = cards.get(name);
    if (card) paintCard(analytics, card);
  }

  /** A new visual changes the card's height, and maybe whether it's drawn wide: re-dealt when that changes. */
  function follow(engineToFollow) {
    engineToFollow.on("change", ({ name }) => {
      const card = cards.get(name);
      if (card && isWide(name) !== !!card.closest("[data-viz-wide]")) pack();
      paint(name);
      even();
    });
  }
  follow(analytics);

  // the map cards (Geo Location questions), drawn once the board is laid out
  let maps = { destroy() {} };

  document.addEventListener("click", (event) => {
    const card = event.target.closest("[data-viz-card]");
    const visualButton = event.target.closest("[data-viz-visual]");
    if (card && visualButton) {
      analytics.setVisual(card.dataset.vizCard, visualButton.dataset.vizVisual);
      return;
    }
    if (card && event.target.closest("[data-viz-png]")) {
      downloadCard(analytics, card);
      return;
    }
    const step = event.target.closest("[data-viz-step]");
    if (step) {
      turnPage(step.closest("[data-viz-answers]"), Number(step.dataset.vizStep));
      return;
    }
    if (event.target.closest("[data-viz-print]")) {
      // laid out and drawn for paper first, then printed once the charts have painted
      printLayout();
      requestAnimationFrame(() => requestAnimationFrame(() => window.print()));
    }
  });

  /** One answer row, as partials/answers renders it. */
  function answerRow(item) {
    const row = document.createElement("li");
    row.className = "pc-viz-answer";
    const text = document.createElement("p");
    text.className = "pc-viz-answer-text";
    text.textContent = item.text;
    const meta = document.createElement("span");
    meta.className = "pc-viz-answer-meta";
    const link = document.createElement("a");
    link.href = item.url;
    link.textContent = item.reference;
    meta.append(link, ` · ${item.date}`);
    row.append(text, meta);
    return row;
  }

  /** Loads the newer (-1) or older (1) page of a list of answers. */
  async function turnPage(box, step) {
    const page = Number(box.dataset.vizPage) + step;
    if (page < 1 || page > Number(box.dataset.vizLast)) return;

    const url = new URL(config.answersUrl, location.href);
    url.searchParams.set("question", box.dataset.vizAnswers);
    url.searchParams.set("page", String(page));
    if (box.dataset.vizOther === "1") url.searchParams.set("other", "1");

    box.setAttribute("aria-busy", "true");
    try {
      const response = await fetch(url, { headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" } });
      if (!response.ok) throw new Error(response.statusText);
      const { answers } = await response.json();
      box.querySelector("[data-viz-answers-list]").replaceChildren(...answers.items.map(answerRow));
      box.dataset.vizPage = answers.page;
      box.dataset.vizLast = answers.lastPage;
      const from = (answers.page - 1) * answers.perPage + 1;
      box.querySelector("[data-viz-range]").textContent = pc.t(config.strings.showing, {
        from: from.toLocaleString(root.lang),
        to: (from + answers.items.length - 1).toLocaleString(root.lang),
        total: answers.total.toLocaleString(root.lang),
      });
      box.querySelector('[data-viz-step="-1"]').disabled = answers.page <= 1;
      box.querySelector('[data-viz-step="1"]').disabled = answers.page >= answers.lastPage;
    } catch {
      window.toast?.error({ message: config.strings.failed });
    } finally {
      box.removeAttribute("aria-busy");
    }
  }

  // dealt first, so each chart is drawn at its column's width, then evened (again once the fonts have settled)
  const layout = () => {
    pack();
    cards.forEach((_card, name) => paint(name));
    even();
  };
  const start = () => {
    layout();
    maps = mapCards(analytics, board, config);
    document.fonts?.ready.then(even);
  };

  // a resize that changes how many columns fit re-deals and redraws them; otherwise only the heights move
  let resizeTimer;
  let lastWidth = board?.clientWidth;
  window.addEventListener("resize", () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => {
      if (!board || board.clientWidth === lastWidth) return;
      columnsAt(board.clientWidth) === columnsAt(lastWidth) ? even() : layout();
      lastWidth = board.clientWidth;
    }, 150);
  });
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
  else start();

  /*
   * Switching tabs in place: a tab's link fetches its page and swaps in what depends on the open tab (the board, the
   * tab bar, the config, the add chart panel's tab and the rename dialog), so the filters, scroll and panels stay put;
   * the address follows (back and forward too). Any failure falls back to loading the page.
   */
  async function switchTab(href, { push = true } = {}) {
    try {
      const html = await fetch(href, { headers: { Accept: "text/html" } }).then((response) => {
        if (!response.ok) throw new Error(response.statusText);
        return response.text();
      });
      const page = new DOMParser().parseFromString(html, "text/html");
      const freshBoard = page.querySelector(".pc-viz");
      const freshTabs = page.querySelector(".pc-viz-tabs");
      const freshConfig = page.getElementById("visualizeConfig");
      if (!freshBoard || !freshTabs || !freshConfig) throw new Error("not a Visualize page");

      board.replaceWith(freshBoard);
      document.querySelector(".pc-viz-tabs")?.replaceWith(freshTabs);
      document.getElementById("visualizeConfig").textContent = freshConfig.textContent;
      // the add chart panel adds to the open tab; the rename dialog renames it
      ["addChart", "updateTab"].forEach((id) => {
        const here = document.getElementById(id);
        const there = page.getElementById(id);
        if (!here || !there) return;
        here.querySelector("form")?.setAttribute("action", there.querySelector("form")?.getAttribute("action") || "");
        const subtitle = here.querySelector("[data-subtitle]");
        if (subtitle) subtitle.textContent = there.querySelector("[data-subtitle]")?.textContent || "";
        const name = here.querySelector('[name="name"]');
        if (name) name.value = there.querySelector('[name="name"]')?.value || "";
      });
      if (push) history.pushState({ vizTab: true }, "", href);

      maps.destroy();
      config = JSON.parse(freshConfig.textContent);
      analytics = engine(config);
      follow(analytics);
      board = freshBoard;
      cards = cardsOnPage();
      lastWidth = board.clientWidth;
      layout();
      maps = mapCards(analytics, board, config);
    } catch {
      window.pcPageLoader?.show();
      location.href = href;
    }
  }

  document.addEventListener("click", (event) => {
    const link = event.target.closest(".pc-viz-tab-link");
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (link.getAttribute("aria-current") === "page") return;
    switchTab(link.href);
  });
  window.addEventListener("popstate", () => switchTab(location.href, { push: false }));
}

visualize();
