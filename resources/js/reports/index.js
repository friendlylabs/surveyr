/**
 * A report (app/reports: the editor, the reading page, the public link), bundled with the analytics engine
 * (resources/js/libs/surveyr_analytics) and the app's charts (charts/index.js): draws every card from #reportConfig, two across (one on a
 * narrow screen; app.css .pc-report-charts), redrawn when a resize changes their width. Download ([data-report-pdf])
 * loads reports/pdf and makes the report a PDF of 16:9 pages from what the page shows.
 *
 * Live numbers: with a data url (members' pages whose text asks something), each form's filtered responses are
 * fetched and SurveyQL (public/assets/js/vendor/surveyql, loaded after survey-core, which it needs on window.Survey)
 * answers every `query:{…}` span and the Queries panel's named queries. Only one-line answers show. Publish posts the
 * answers as shown, which the public link then shows.
 *
 * The editor is a studio (reports/studio.js, its Design panel reports/design.js, its rich text reports/richtext.js);
 * this file also runs the named query rows of the Queries panel, the chart panels (charts/form.js) and copying the
 * public link.
 */
import "../charts/index.js";
import { chartForms } from "../charts/form.js";
import { downloadCard, paintCard } from "../charts/cards.js";
import { studio } from "./studio.js";
import { designPanel } from "./design.js";
import { richText, richTextMounted } from "./richtext.js";
import { createAnalytics } from "../libs/surveyr_analytics/src/index.js";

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
    const pdfButton = event.target.closest("[data-report-pdf]");
    if (pdfButton && !pdfButton.disabled) exportPdf(pdfButton);
  });

  // --- PDF -------------------------------------------------------------------------------------------------------

  /** Builds and downloads the PDF, the button busy meanwhile. */
  async function exportPdf(button) {
    const label = button.innerHTML;
    button.style.minWidth = `${button.offsetWidth}px`;
    button.disabled = true;
    button.setAttribute("aria-busy", "true");
    button.innerHTML = '<span class="pc-spinner" aria-hidden="true"></span>';
    try {
      const pdf = await import("./pdf/index.js");
      await pdf.exportPdf({ analytics, root: document.querySelector("[data-report]"), meta: config.pdf });
    } catch (error) {
      console.error("PDF", error);
      window.toast?.error({ message: config.pdf.strings.failed });
    } finally {
      button.disabled = false;
      button.removeAttribute("aria-busy");
      button.style.minWidth = "";
      button.innerHTML = label;
    }
  }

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
    // after the studio swaps its panes in: the new cards drawn, the new chart panels and Design panel set up, the rich
    // text editors marked, the text answered
    remount: (scope) => {
      mount(JSON.parse(document.getElementById("reportConfig").textContent).summaries);
      chartForms(config, scope);
      designPanel(scope, designOptions);
      richTextMounted(scope);
      if (config.dataUrl) evaluate();
    },
  });

  // the studio's Design panel (the PDF's accent and cover pattern) and its sections' rich text
  const designOptions = { title: config.pdf.title, failed: config.strings.notSaved };
  designPanel(document, designOptions);
  richText();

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

  contents();

  // drawn once the cards have their width; redrawn when it changes
  const start = () => mount(config.summaries);
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
  else start();
}

/**
 * The public link's contents ([data-report-contents]): marks the section being read (the last one whose top has
 * passed the top of the window; the last one at the bottom of the page) and, in the strip a narrow screen shows, keeps
 * its link in view.
 */
function contents() {
  const nav = document.querySelector("[data-report-contents]");
  if (!nav) return;

  const links = [...nav.querySelectorAll("[data-report-contents-link]")];
  const sections = links.map((link) => document.getElementById(link.dataset.reportContentsLink)).filter(Boolean);
  const list = nav.querySelector("ol");
  let current = null;
  let queued = false;

  const mark = () => {
    queued = false;
    const offset = nav.getBoundingClientRect().bottom > 0 && getComputedStyle(nav).top === "0px" ? nav.offsetHeight + 24 : 96;
    const atBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4;
    const reading = atBottom ? sections.at(-1) : sections.filter((section) => section.getBoundingClientRect().top <= offset).at(-1) ?? sections[0];
    if (!reading || reading === current) return;
    current = reading;
    links.forEach((link) => link.setAttribute("aria-current", String(link.dataset.reportContentsLink === reading.id)));
    // the strip scrolls sideways to the current link; the rail is a column and never needs to
    const link = links.find((each) => each.dataset.reportContentsLink === reading.id);
    if (link && list.scrollWidth > list.clientWidth) {
      list.scrollTo({ left: link.offsetLeft - list.offsetLeft - 16, behavior: "smooth" });
    }
  };
  const queue = () => {
    if (queued) return;
    queued = true;
    requestAnimationFrame(mark);
  };

  window.addEventListener("scroll", queue, { passive: true });
  window.addEventListener("resize", queue);
  mark();
}

report();
