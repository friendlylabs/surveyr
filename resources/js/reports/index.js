/**
 * A report (app/reports: the editor, the reading page, the public link), bundled with the analytics engine
 * (resources/js/libs/surveyr_analytics) and the app's charts (charts/index.js): draws every card from #reportConfig, two across (one on a
 * narrow screen; app.css .pc-report-charts), redrawn when a resize changes their width. Printing (the Print button, or
 * the browser's own) puts each section's cards in rows of two and draws every chart at half the printed page's width
 * first, then puts them back, as Visualize does.
 *
 * Live numbers: with a data url (members' pages whose text asks something), each form's filtered responses are
 * fetched and SurveyQL (public/assets/js/vendor/surveyql, loaded after survey-core, which it needs on window.Survey)
 * answers every `query:{…}` span and the Queries panel's named queries. Only one-line answers show. Publish posts the
 * answers as shown, which the public link then shows.
 *
 * The editor is a studio (reports/studio.js); this file also runs the named query rows of the Queries panel, the chart
 * panels (charts/form.js) and copying the public link.
 */
import "../charts/index.js";
import { chartForms } from "../charts/form.js";
import { downloadCard, paintCard } from "../charts/cards.js";
import { studio } from "./studio.js";
import { createAnalytics } from "../libs/surveyr_analytics/src/index.js";

/**
 * A chart's width on paper: half an A4 page's content (186mm ≈ 703px, app.css @page, less the 16px between the two
 * cards of a row) less the card's padding and border (visualize/index.js's own).
 */
const PRINT_CHART_WIDTH = Math.floor((703 - 16) / 2) - 2 * 20 - 2;

/** Sets the page up; does nothing without #reportConfig. */
function report() {
  const configEl = document.getElementById("reportConfig");
  if (!configEl) return;

  const config = JSON.parse(configEl.textContent);
  const root = document.documentElement;
  let analytics = null;
  let cards = [];
  let byName = new Map();
  let studioHooks = null;

  chartForms(config);

  // --- cards ---------------------------------------------------------------------------------------------------

  const paintAll = () => cards.forEach((card) => paintCard(analytics, card));

  /**
   * (Re)draws the document's cards from the summaries given: on arrival, and after the studio swaps its panes in place
   * (a section or chart added, moved or removed).
   */
  function mount(summaries) {
    analytics = createAnalytics({ summaries, strings: config.strings, locale: root.lang, rtl: root.dir === "rtl" });
    analytics.on("change", ({ name }) => {
      const card = byName.get(name);
      if (card) paintCard(analytics, card);
      studioHooks?.visualChanged(name, analytics.visual(name));
    });
    cards = [...document.querySelectorAll("[data-report] [data-viz-card]")];
    byName = new Map(cards.map((card) => [card.dataset.vizCard, card]));
    resized.disconnect();
    widths.clear();
    paintAll();
    cards.forEach((card) => resized.observe(card));
  }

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
    if (event.target.closest("[data-report-print]")) {
      // laid out and drawn for paper first, then printed once the charts have painted
      printLayout();
      requestAnimationFrame(() => requestAnimationFrame(() => window.print()));
    }
  });

  // --- print ---------------------------------------------------------------------------------------------------

  let printing = false;

  /** Each section's cards in rows of two, every chart drawn at the print width. */
  function printLayout() {
    if (printing) return;
    printing = true;
    document.querySelectorAll("[data-report] .pc-report-charts").forEach((grid) => {
      const shown = [...grid.querySelectorAll(":scope > [data-viz-card]")];
      for (let index = 0; index < shown.length; index += 2) {
        const row = document.createElement("div");
        row.className = "pc-viz-print-row";
        row.append(...shown.slice(index, index + 2));
        grid.append(row);
      }
    });
    cards.forEach((card) => paintCard(analytics, card, PRINT_CHART_WIDTH));
  }

  /** Back to the screen's grid, every chart redrawn at its width. */
  function screenLayout() {
    if (!printing) return;
    printing = false;
    document.querySelectorAll("[data-report] .pc-viz-print-row").forEach((row) => row.replaceWith(...row.children));
    paintAll();
  }

  window.addEventListener("beforeprint", printLayout);
  window.addEventListener("afterprint", screenLayout);

  // a card whose width changes (a resize, a pane folded away in the studio) is redrawn at its new width
  const widths = new Map();
  let resizeTimer;
  const resized = new ResizeObserver((entries) => {
    entries.forEach((entry) => {
      const card = entry.target;
      if (widths.has(card) && widths.get(card) !== card.clientWidth) card.dataset.reportRedraw = "1";
      widths.set(card, card.clientWidth);
    });
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => {
      if (printing) return;
      cards.filter((card) => card.dataset.reportRedraw).forEach((card) => {
        delete card.dataset.reportRedraw;
        paintCard(analytics, card);
      });
    }, 150);
  });

  // --- live numbers ----------------------------------------------------------------------------------------------

  /** The answers shown, by query (what Publish posts). */
  const shown = {};

  /** One-line text of an answer, or null with the reason it can't be shown. */
  function answerText(answer) {
    if (!answer) return [null, config.strings.noEngine];
    if (!answer.ok) return [null, answer.error || ""];
    const text = String(answer.text ?? "").trim();
    return text.includes("\n") ? [null, config.strings.notOneLine] : [text, null];
  }

  /** Fills a token's span with its answer, or marks why it has none (the reason in its tooltip). */
  function fill(span, answer) {
    const [text, reason] = answerText(answer);
    span.classList.toggle("pc-report-query-failed", text === null);
    if (text === null) {
      // the editor shows the query itself, so it can be put right; readers see a dash
      span.textContent = config.editing ? `query:{${span.dataset.reportQuery}}` : "—";
      span.title = pc.t(config.strings.queryFailed, { reason });
      return;
    }
    span.textContent = text;
    span.title = span.dataset.reportQuery;
    shown[span.dataset.reportQuery] = text;
  }

  /** Loads survey-core onto window.Survey, then the SurveyQL query core. */
  async function loadEngine() {
    if (window.SurveyQL?.evaluateReport) return window.SurveyQL;
    const survey = await import("survey-core");
    window.Survey = survey.default && survey.default.Model ? survey.default : survey;
    await new Promise((resolve, reject) => {
      const script = document.createElement("script");
      script.src = config.surveyql;
      script.onload = resolve;
      script.onerror = reject;
      document.head.append(script);
    });
    return window.SurveyQL;
  }

  /** Every query the page asks (its spans, and the named queries in the Queries panel). */
  const spans = () => [...document.querySelectorAll("[data-report-query]")];

  /** The named queries as the Queries panel holds them now (unsaved edits included). */
  function expressions(saved) {
    const rows = [...document.querySelectorAll("[data-report-expression-item]")];
    if (!rows.length) return saved;
    return rows.map((row) => ({
      name: row.querySelector('[name$="[name]"]').value.trim(),
      svql: row.querySelector('[name$="[svql]"]').value.trim(),
    })).filter((expression) => expression.name && expression.svql);
  }

  let data = null;

  /** Answers the page's queries with SurveyQL over the report's data. */
  async function evaluate() {
    const tokens = [...new Set(spans().map((span) => span.dataset.reportQuery).filter(Boolean))];
    try {
      data ??= await fetch(config.dataUrl, { headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" } }).then((response) => {
        if (!response.ok) throw new Error(response.statusText);
        return response.json();
      });
      const engine = await loadEngine();
      const out = await engine.evaluateReport({
        sources: data.sources.map((source) => ({ name: source.name, survey: source.survey || {}, data: source.data || [] })),
        expressions: expressions(data.expressions),
        tokens,
      });
      spans().forEach((span) => fill(span, out.tokens?.[span.dataset.reportQuery]));
      document.querySelectorAll("[data-report-expression]").forEach((slot) => {
        const answer = out.expressions?.[slot.dataset.reportExpression];
        const [text, reason] = answerText(answer);
        slot.textContent = slot.dataset.reportExpression ? (text ?? pc.t(config.strings.queryFailed, { reason })) : "";
        slot.classList.toggle("pc-report-query-failed", text === null);
      });
      data.sources.forEach((source) => {
        const slot = document.querySelector(`[data-report-source="${CSS.escape(source.name)}"]`);
        if (!slot) return;
        slot.textContent = pc.t(config.strings.responsesCount, { count: source.total.toLocaleString(root.lang) })
          + (source.limited ? ` (${pc.t(config.strings.limited, { count: source.data.length.toLocaleString(root.lang) })})` : "");
      });
    } catch (error) {
      console.error("SurveyQL", error);
      spans().forEach((span) => fill(span, null));
    }
  }

  if (config.dataUrl) evaluate();

  // --- the studio (the editor) ---------------------------------------------------------------------------------

  studioHooks = studio({
    config,
    evaluate,
    answers: () => shown,
    // after the studio swaps its panes in: the new cards drawn, the new chart panels set up, the text answered
    remount: (scope) => {
      mount(JSON.parse(document.getElementById("reportConfig").textContent).summaries);
      chartForms(config, scope);
      if (config.dataUrl) evaluate();
    },
  });

  // named query rows: added from the template, removed, numbered queries[0][name], ...; answers follow the edits
  const expressionList = document.querySelector("[data-report-expressions]");
  const expressionRow = document.querySelector("[data-report-expression-row]");
  const renumber = () => expressionList?.querySelectorAll("[data-report-expression-item]").forEach((row, index) => {
    row.querySelectorAll("[name]").forEach((field) => (field.name = field.name.replace(/queries\[[^\]]*\]/, `queries[${index}]`)));
    row.querySelector(".pc-field-error").id = `queries${index}NameError`;
    row.querySelector('[name$="[name]"]').setAttribute("aria-describedby", `queries${index}NameError`);
  });
  document.querySelector("[data-report-expression-add]")?.addEventListener("click", () => {
    const row = expressionRow.content.firstElementChild.cloneNode(true);
    expressionList.append(row);
    renumber();
    row.querySelector("input").focus();
  });
  expressionList?.addEventListener("click", (event) => {
    const remove = event.target.closest("[data-report-expression-remove]");
    if (!remove) return;
    remove.closest("[data-report-expression-item]").remove();
    renumber();
  });
  let rerun;
  expressionList?.addEventListener("input", (event) => {
    const row = event.target.closest("[data-report-expression-item]");
    if (row) row.querySelector("[data-report-expression]").dataset.reportExpression = row.querySelector('[name$="[name]"]').value.trim();
    if (!config.dataUrl) return;
    clearTimeout(rerun);
    rerun = setTimeout(evaluate, 600);
  });

  // ?share=1 (Share on the reports list) opens the share dialog on arrival
  const url = new URL(location.href);
  if (url.searchParams.has("share") && document.getElementById("shareReport")) {
    url.searchParams.delete("share");
    history.replaceState(history.state, "", url);
    const open = () => window.pcModal?.open("shareReport");
    document.readyState === "complete" ? open() : window.addEventListener("load", open);
  }

  // copy the public link
  document.addEventListener("click", (event) => {
    const button = event.target.closest("[data-report-copy]");
    if (!button) return;
    navigator.clipboard?.writeText(button.dataset.reportCopy).then(() => window.toast?.success({ message: config.strings.copied }));
  });

  // drawn once the cards have their width; redrawn when it changes
  const start = () => mount(config.summaries);
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
  else start();
}

report();
