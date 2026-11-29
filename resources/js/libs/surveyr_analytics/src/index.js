/**
 * Surveyr Analytics
 *
 * A headless engine for a page of charts. The server counts the answers (App\Support\Analytics) and hands over one
 * summary per chart, its rules already applied (the chart's visual first among those it can switch to); the engine
 * keeps which visual each chart is showing (a viewer's switch, not saved), turns a summary into chart options for that
 * visual (charts.js) and into a one-line description for screen readers, and tells listeners when a visual changes. It
 * draws nothing and knows no DOM: the page renders the cards and charts.
 *
 *   const analytics = createAnalytics({ summaries, strings, locale, rtl });
 *   analytics.setVisual(chart, "donut");
 *   analytics.chart(chart); // ApexCharts options, or null for an HTML visual
 *   analytics.on("change", ({ name, change }) => ...);
 */
import { chartOptions, countScale, formatNumber, PALETTE } from "./charts.js";

export { chartOptions, countScale, formatNumber, PALETTE };

/** Strings the engine uses, in English unless the page passes its own. */
const STRINGS = {
  responses: "Responses",
  answered: "Answered",
  averagePosition: "Average position",
  detractors: "Detractors",
  passives: "Passives",
  promoters: "Promoters",
  otherValues: "Other values",
  chart: { bar: "Bar chart", line: "Line chart", donut: "Donut chart", nps: "Net Promoter Score", stacked: "Stacked bar chart", stacked100: "100% stacked bar chart" },
  highest: "highest: :label, :percent%",
  answeredOf: ":answered of :total answered",
};

/** Replaces :name placeholders. */
function fill(text, values) {
  return Object.entries(values).reduce((out, [key, value]) => out.replaceAll(`:${key}`, value), text);
}

/**
 * The engine for a page's summaries, one per chart (`name` is the chart's).
 *
 * @param {{summaries: Array<object>, strings?: object, locale?: string, rtl?: boolean}} options
 */
export function createAnalytics({ summaries = [], strings = {}, locale, rtl = false } = {}) {
  const byName = new Map(summaries.map((summary) => [summary.name, summary]));
  const visuals = new Map();
  const text = { ...STRINGS, ...strings, chart: { ...STRINGS.chart, ...(strings.chart || {}) } };
  const context = { strings: text, locale, rtl };
  const listeners = new Set();

  /** The summary, or an error for a name the page doesn't have. */
  function summary(name) {
    const found = byName.get(name);
    if (!found) throw new Error(`No summary for "${name}"`);
    return found;
  }

  function emit(name, change) {
    listeners.forEach((listener) => listener({ name, change }));
  }

  return {
    /** Every summary, in the charts' order. */
    summaries: () => summaries,

    summary,

    /** The visual a chart shows: the one switched to, else its own. */
    visual: (name) => visuals.get(name) || summary(name).visuals[0],

    /** Shows a chart as another of its visuals, for this viewer only. */
    setVisual(name, visual) {
      if (!summary(name).visuals.includes(visual)) throw new Error(`"${name}" can't be shown as "${visual}"`);
      if (visual === summary(name).visuals[0]) visuals.delete(name);
      else visuals.set(name, visual);
      emit(name, "visual");
    },

    /**
     * ApexCharts options for the chart's current (or given) visual; null for an HTML visual. With { width }, the
     * chart's width in pixels, bars leave just enough room past the longest for its label.
     */
    chart: (name, visual, { width } = {}) =>
      chartOptions(summary(name), visual || visuals.get(name) || summary(name).visuals[0], { ...context, width }),

    /** One line on what the chart shows, for screen readers. */
    describe(name, visual) {
      const found = summary(name);
      const shown = visual || visuals.get(name) || found.visuals[0];
      const parts = [found.title, text.chart[shown]].filter(Boolean);
      const top = [...(found.categories || [])].sort((a, b) => b.count - a.count)[0];
      if (top && top.count > 0) parts.push(fill(text.highest, { label: top.label, percent: formatNumber(top.percent, locale) }));
      parts.push(fill(text.answeredOf, { answered: formatNumber(found.answered, locale), total: formatNumber(found.total, locale) }));
      return parts.join(". ");
    },

    /** Listens for changes ("change"); returns a function that stops listening. */
    on(event, listener) {
      if (event !== "change") return () => {};
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
  };
}
