/**
 * The engine's tests, on Node's built-in runner (no dependencies): npm test in resources/js/libs/surveyr_analytics, or
 * node --test resources/js/libs/surveyr_analytics/tests/analytics.test.js from the app.
 */
import { test } from "node:test";
import assert from "node:assert/strict";
import { chartOptions, countScale, createAnalytics, PALETTE } from "../src/index.js";

/** A choice summary as App\Support\Analytics sends it. */
function choice(overrides = {}) {
  return {
    name: "source",
    title: "Water source",
    kind: "choice",
    visuals: ["bar", "donut", "table"],
    total: 10,
    answered: 8,
    heights: { bar: 142, donut: 260 },
    categories: [
      { value: "bh", label: "Borehole", count: 5, percent: 62.5, special: null },
      { value: "rv", label: "River", count: 2, percent: 25, special: null },
      { value: "other", label: "Other", count: 1, percent: 12.5, special: "other" },
    ],
    ...overrides,
  };
}

const rating = {
  name: "service",
  title: "Service",
  kind: "rating",
  visuals: ["line", "bar", "table"],
  total: 3,
  answered: 3,
  heights: { line: 260 },
  categories: [1, 2, 3].map((step) => ({ value: String(step), label: String(step), count: step, percent: 0, special: null })),
};

test("a question shows its default visual until another is picked", () => {
  const analytics = createAnalytics({ summaries: [choice()] });

  assert.equal(analytics.visual("source"), "bar");
  analytics.setVisual("source", "donut");
  assert.equal(analytics.visual("source"), "donut");
  analytics.setVisual("source", "bar");
  assert.equal(analytics.visual("source"), "bar");
});

test("a visual the chart can't take is refused", () => {
  const analytics = createAnalytics({ summaries: [choice()] });

  assert.throws(() => analytics.setVisual("source", "line"));
  assert.throws(() => analytics.visual("missing"));
});

test("listeners hear every change, and can stop listening", () => {
  const analytics = createAnalytics({ summaries: [choice()] });
  const heard = [];
  const stop = analytics.on("change", (change) => heard.push(change));

  analytics.setVisual("source", "donut");
  stop();
  analytics.setVisual("source", "bar");

  assert.deepEqual(heard, [{ name: "source", change: "visual" }]);
});

test("bars are drawn at the server's height, special rows muted, with count and share labels", () => {
  const options = createAnalytics({ summaries: [choice()] }).chart("source");

  assert.equal(options.chart.type, "bar");
  assert.equal(options.chart.height, 142);
  assert.equal(options.plotOptions.bar.horizontal, true);
  assert.deepEqual(options.series[0].data, [5, 2, 1]);
  assert.deepEqual(options.colors, [PALETTE[0], PALETTE[0], "--color-pc-muted-3"]);
  assert.equal(options.dataLabels.formatter(5, { dataPointIndex: 0 }), "5 · 62.5%");
  assert.equal(options.xaxis.max, 6);
});

test("a donut gives every slice its own palette colour, past eight folded into one", () => {
  const categories = Array.from({ length: 10 }, (_item, index) => ({ value: `c${index}`, label: `Choice ${index}`, count: 10 - index, percent: 10, special: null }));
  const options = chartOptions(choice({ categories }), "donut", { strings: { otherValues: "Other values", answered: "Answered" } });

  assert.equal(options.series.length, 8);
  assert.equal(options.labels.at(-1), "Other values");
  assert.deepEqual(options.colors.slice(0, 7), PALETTE.slice(0, 7));
  assert.equal(options.colors.at(-1), "--color-pc-muted-3");
});

test("ordered steps draw a line with no value labels", () => {
  const options = createAnalytics({ summaries: [rating] }).chart("service");

  assert.equal(options.chart.type, "line");
  assert.equal(options.dataLabels.enabled, false);
  assert.deepEqual(options.series[0].data, [1, 2, 3]);
});

test("a narrow chart leaves more room past the longest bar for its label", () => {
  const analytics = createAnalytics({ summaries: [choice({ categories: [{ value: "a", label: "A", count: 25, percent: 25, special: null }] })] });

  assert.equal(analytics.chart("source").xaxis.max, 30);
  assert.equal(analytics.chart("source", null, { width: 301 }).xaxis.max, 35);
  assert.equal(analytics.chart("source", null, { width: 1200 }).xaxis.max, 30);
});

test("HTML visuals have no chart options", () => {
  const analytics = createAnalytics({ summaries: [choice(), rating] });

  assert.equal(analytics.chart("source", "table"), null);
  assert.equal(analytics.chart("service", "table"), null);
});

test("right to left mirrors the bars: they grow leftward, labels on the right", () => {
  const options = createAnalytics({ summaries: [choice()], rtl: true }).chart("source");

  assert.equal(options.yaxis.reversed, true);
  assert.equal(options.yaxis.opposite, true);
  assert.equal(options.plotOptions.bar.dataLabels.position, "bottom");
  assert.equal(options.dataLabels.textAnchor, "end");
});

test("the count axis ends on the nearest round step past the largest count, with 3 to 7 ticks", () => {
  assert.deepEqual(countScale(0), { max: 2, ticks: 2 });
  assert.deepEqual(countScale(1), { max: 2, ticks: 2 });
  assert.deepEqual(countScale(4), { max: 5, ticks: 5 });
  assert.deepEqual(countScale(37), { max: 50, ticks: 5 });
  assert.deepEqual(countScale(44), { max: 60, ticks: 6 });
  assert.deepEqual(countScale(44, 1.48), { max: 70, ticks: 7 });
});

test("the description names the chart, the most picked answer and how many answered", () => {
  const analytics = createAnalytics({ summaries: [choice()], locale: "en" });

  assert.equal(analytics.describe("source"), "Water source. Bar chart. highest: Borehole, 62.5%. 8 of 10 answered");
});

/** A grouped summary as App\Support\Analytics\Summaries\GroupedSummary sends it. */
function groupedSummary(overrides = {}) {
  return {
    name: "devices",
    title: "Computers, Printers by School",
    kind: "grouped",
    visuals: ["bar", "stacked", "stacked100", "line", "table"],
    total: 3,
    answered: 3,
    heights: { bar: 200, stacked: 180, stacked100: 180, line: 280, donut: 260 },
    series: [{ key: "computers:sum", label: "Computers (total)" }, { key: "printers:sum", label: "Printers (total)" }],
    groups: [
      { value: "a", label: "Azimio", responses: 2, special: null, values: [30, 4] },
      { value: "b", label: "Bahi", responses: 1, special: null, values: [12, 2] },
      { value: "", label: "Other values", responses: 3, special: "rest", values: [9, 1] },
    ],
    ...overrides,
  };
}

test("grouped bars draw a series per number, side by side, in palette order", () => {
  const options = createAnalytics({ summaries: [groupedSummary()] }).chart("devices");

  assert.equal(options.chart.type, "bar");
  assert.equal(options.chart.stacked, false);
  assert.equal(options.chart.height, 200);
  assert.deepEqual(options.series.map((one) => one.data), [[30, 12, 9], [4, 2, 1]]);
  assert.deepEqual(options.colors, PALETTE.slice(0, 2));
  assert.equal(options.legend.show, true);
  assert.deepEqual(options.xaxis.categories, ["Azimio", "Bahi", "Other values"]);
  // the axis covers the largest value
  assert.equal(options.xaxis.max, 35);
});

test("stacked bars add the series up; 100% stacked shows each group's mix", () => {
  const analytics = createAnalytics({ summaries: [groupedSummary()] });

  const stacked = analytics.chart("devices", "stacked");
  assert.equal(stacked.chart.stacked, true);
  assert.equal(stacked.chart.stackType, undefined);
  // the largest total is 34 (30 + 4)
  assert.equal(stacked.xaxis.max, 40);

  const full = analytics.chart("devices", "stacked100");
  assert.equal(full.chart.stackType, "100%");
  assert.equal(full.dataLabels.formatter(40), "40%");
  assert.equal(full.dataLabels.formatter(5), "");
});

test("grouped lines run a series per number across the groups", () => {
  const options = createAnalytics({ summaries: [groupedSummary()] }).chart("devices", "line");

  assert.equal(options.chart.type, "line");
  assert.equal(options.series.length, 2);
  assert.equal(options.tooltip.shared, true);
});

test("one number per group draws every bar in one colour, and can be a donut", () => {
  const single = groupedSummary({ visuals: ["bar", "line", "donut", "table"], series: [{ key: "computers:sum", label: "Computers (total)" }], groups: groupedSummary().groups.map((group) => ({ ...group, values: [group.values[0]] })) });
  const analytics = createAnalytics({ summaries: [single] });

  const bars = analytics.chart("devices");
  assert.equal(bars.legend.show, false);
  assert.deepEqual(bars.colors, [PALETTE[0]]);
  assert.equal(bars.dataLabels.formatter(30), "30");

  const donut = analytics.chart("devices", "donut");
  assert.deepEqual(donut.series, [30, 12, 9]);
  assert.deepEqual(donut.labels, ["Azimio", "Bahi", "Other values"]);
  assert.equal(analytics.chart("devices", "table"), null);
});

test("a grouped chart with no groups draws nothing", () => {
  assert.equal(createAnalytics({ summaries: [groupedSummary({ groups: [] })] }).chart("devices"), null);
});

test("a line across many groups leaves their names to the tooltip", () => {
  const many = Array.from({ length: 11 }, (_item, index) => ({ value: `s${index}`, label: `School ${index}`, responses: 1, special: null, values: [index, 1] }));
  const analytics = createAnalytics({ summaries: [groupedSummary({ groups: many })] });

  assert.equal(analytics.chart("devices", "line").xaxis.labels.show, false);
  assert.equal(analytics.chart("devices", "line").tooltip.x.show, true);
  assert.equal(createAnalytics({ summaries: [groupedSummary()] }).chart("devices", "line").xaxis.labels.show, true);
});

test("a donut of many groups folds those past the palette into one muted slice, so no colour repeats", () => {
  const many = Array.from({ length: 12 }, (_item, index) => ({ value: `r${index}`, label: `Region ${index}`, responses: 1, special: null, values: [12 - index] }));
  const donut = createAnalytics({ summaries: [groupedSummary({ visuals: ["bar", "line", "donut", "table"], series: [{ key: "computers:sum", label: "Computers (total)" }], groups: many })], strings: { otherValues: "Other values" } }).chart("devices", "donut");

  assert.equal(donut.series.length, 8);
  assert.equal(donut.labels.at(-1), "Other values");
  // the 5 smallest regions: 5 + 4 + 3 + 2 + 1
  assert.equal(donut.series.at(-1), 15);
  assert.deepEqual(donut.colors.slice(0, 7), PALETTE.slice(0, 7));
  assert.equal(donut.colors.at(-1), "--color-pc-muted-3");
});
