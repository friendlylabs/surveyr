/**
 * Chart builders: a summary (App\Support\Analytics) and a visual in, ApexCharts options out. Pure data; colours are
 * named by CSS token ("--color-pc-chart-1"), which the renderer resolves when it draws, so a chart follows light /
 * dark mode and prints from the same options. Sizes are fixed: the height comes with the summary (set by the server),
 * the width is the card's, so nothing is resized at print time.
 */

/** Categorical series colours, by token. */
export const PALETTE = [1, 2, 3, 4, 5, 6, 7, 8].map((step) => `--color-pc-chart-${step}`);

/** The colour for lumped or special rows (Other values, Other, None). */
const MUTED = "--color-pc-muted-3";

/** Most groups whose names a line chart's axis shows; with more, the tooltip names the group hovered. */
const LABELLED_GROUPS = 10;

/** A number with grouping, in the page's language. */
export function formatNumber(value, locale) {
  return value === null || value === undefined ? "–" : Number(value).toLocaleString(locale || undefined);
}

/** "42 · 61%". */
function countAndShare(row, locale) {
  return `${formatNumber(row.count, locale)} · ${formatNumber(row.percent, locale)}%`;
}

/** Text made safe to write as HTML (ApexCharts writes what a legend formatter returns as HTML). */
function escapeHtml(text) {
  return String(text).replace(/[&<>"']/g, (char) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[char]);
}

/**
 * A donut's legend: beside it, taking 2/5 of the width (more when the donut is already as tall as it can be), so the donut
 * gets at least 3/5; below it when the card is too narrow for both. Each item is its label, cut short with an ellipsis
 * when long (app.css .pc-legend-label; the full label on hover), then its figures, always whole. Without the width,
 * beside it on wide screens.
 */
function donutLegend(width, height, figures) {
  const formatter = (label, { seriesIndex }) =>
    `<span class="pc-legend-label" title="${escapeHtml(label)}">${escapeHtml(label)}</span><span class="pc-legend-figures">&nbsp;— ${escapeHtml(figures(seriesIndex))}</span>`;
  const legend = { show: true, fontSize: "13px", formatter };
  if (!width) return { legend: { ...legend, position: "right" }, responsive: [{ breakpoint: 560, options: { legend: { position: "bottom" } } }] };
  if (width < 300) return { legend: { ...legend, position: "bottom" } };
  // the donut is drawn about 4/5 of the chart's height across (ApexCharts' padding), so past that the legend has the rest
  return { legend: { ...legend, position: "right", width: Math.round(Math.max(width * 0.4, width - height * 0.8)) } };
}

/** Bars and columns: one colour, the special rows muted. */
function rowColours(rows) {
  return rows.map((row) => (row.special ? MUTED : PALETTE[0]));
}

/** What every chart shares. */
function base(summary, visual, height) {
  return {
    chart: { type: "bar", height: summary.heights?.[visual] || height, animations: { enabled: false } },
    tooltip: { enabled: true },
  };
}

/** Most ticks a count axis carries. */
const MAX_TICKS = 7;

/**
 * A count axis: whole-number ticks on a round step (1, 2, 2.5 or 5 times a power of ten), its top the lowest such
 * value at least `headroom` past the largest count (15% by default), so the labels at the bars' ends have room
 * without the axis running far past them (a top count of 1 gets 0–2, 4 gets 0–5, 37 gets 0–45, 44 gets 0–60).
 */
export function countScale(top, headroom = 1.15) {
  const target = Math.max(1, top) * headroom;
  if (target <= MAX_TICKS) {
    const max = Math.max(2, Math.ceil(target));
    return { max, ticks: max };
  }
  const power = 10 ** Math.floor(Math.log10(target / MAX_TICKS));
  const steps = [1, 2, 2.5, 5, 10, 20, 25, 50].map((multiple) => multiple * power).filter((step) => Number.isInteger(step));
  // the step giving the lowest top with 3 to MAX_TICKS ticks (ties: nearest 5 ticks)
  return steps
    .map((step) => ({ max: Math.ceil(target / step) * step, ticks: Math.ceil(target / step) }))
    .filter((scale) => scale.ticks >= 3 && scale.ticks <= MAX_TICKS)
    .sort((a, b) => a.max - b.max || Math.abs(a.ticks - 5) - Math.abs(b.ticks - 5))[0];
}

/**
 * Room past the longest bar for its label, as a multiple of the largest count. With the chart's width known, the plot
 * is what's left beside the longest category label, and the room is what the longest "count · share" label needs of
 * it (text widths estimated from their length); else 15%.
 */
function barHeadroom(rows, width, locale) {
  if (!width || !rows.length) return 1.15;
  const categoryWidth = Math.min(220, Math.max(...rows.map((row) => row.label.length)) * 6.5) + 16;
  const labelWidth = Math.max(...rows.map((row) => countAndShare(row, locale).length)) * 7 + 12;
  const plot = width - categoryWidth - 10;
  return Math.max(1.15, 1 + labelWidth / Math.max(60, plot - labelWidth));
}

/** Horizontal bars on a count axis, count and share at the end of each. */
function bar(summary, { locale, rtl, strings, width }) {
  const rows = summary.categories || [];
  const scale = countScale(Math.max(0, ...rows.map((row) => row.count)), barHeadroom(rows, width, locale));
  return {
    ...base(summary, "bar", 30 * rows.length + 52),
    series: [{ name: strings.responses, data: rows.map((row) => row.count) }],
    colors: rowColours(rows),
    // right to left: a horizontal bar's value axis is ApexCharts' y axis, so reversing it makes bars grow leftward;
    // the label then sits at the "bottom" position, outside the bar's end
    plotOptions: { bar: { horizontal: true, distributed: true, barHeight: "68%", borderRadius: 2, borderRadiusApplication: "end", dataLabels: { position: rtl ? "bottom" : "top" } } },
    dataLabels: {
      enabled: true,
      offsetX: rtl ? -8 : 8,
      textAnchor: rtl ? "end" : "start",
      style: { fontSize: "12px", fontWeight: 600, colors: ["--color-pc-text-2"] },
      formatter: (_value, { dataPointIndex }) => countAndShare(rows[dataPointIndex], locale),
    },
    xaxis: {
      categories: rows.map((row) => row.label),
      min: 0,
      max: scale.max,
      tickAmount: scale.ticks,
      labels: { formatter: (value) => formatNumber(Math.round(value), locale) },
    },
    yaxis: { opposite: !!rtl, reversed: !!rtl, labels: { maxWidth: 220 } },
    grid: { xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } }, padding: { top: -14, bottom: -6 } },
  };
}

/**
 * A line through ordered steps (rating steps, number ranges) on a count axis: a 2px line and a marker on every step,
 * no value labels (the axis, the tooltip and the table give the counts). Only for kinds whose steps run in order;
 * unordered choices never get a line.
 */
function line(summary, { locale, strings }) {
  const rows = summary.categories || [];
  const scale = countScale(Math.max(0, ...rows.map((row) => row.count)));
  return {
    ...base(summary, "line", 260),
    chart: { type: "line", height: summary.heights?.line || 260, animations: { enabled: false } },
    series: [{ name: strings.responses, data: rows.map((row) => row.count) }],
    colors: [PALETTE[0]],
    stroke: { width: 2, curve: "straight" },
    markers: { size: 5, strokeWidth: 2, strokeColors: "--color-pc-surface", hover: { sizeOffset: 2 } },
    dataLabels: { enabled: false },
    tooltip: { enabled: true, y: { formatter: (value) => formatNumber(value, locale) } },
    xaxis: { categories: rows.map((row) => row.label), labels: { rotate: -35, hideOverlappingLabels: true, trim: true, maxHeight: 64 }, tooltip: { enabled: false } },
    yaxis: { min: 0, max: scale.max, tickAmount: scale.ticks, labels: { formatter: (value) => formatNumber(Math.round(value), locale) } },
  };
}

/** Rows past the palette's slots folded into one muted slice, so no colour repeats. */
function foldPastPalette(rows, label) {
  if (rows.length <= PALETTE.length) return rows;
  const kept = rows.slice(0, PALETTE.length - 1);
  const rest = rows.slice(PALETTE.length - 1);
  const count = rest.reduce((sum, row) => sum + row.count, 0);
  const percent = Math.round(rest.reduce((sum, row) => sum + row.percent, 0) * 10) / 10;
  return [...kept, { value: "", label, count, percent, special: "rest" }];
}

/** A donut, the legend naming every slice with its count and share. */
function donut(summary, { locale, strings, width }) {
  const rows = foldPastPalette((summary.categories || []).filter((row) => row.count > 0), strings.otherValues);
  const height = summary.heights?.donut || 260;
  return {
    ...base(summary, "donut", 260),
    chart: { type: "donut", height, animations: { enabled: false } },
    series: rows.map((row) => row.count),
    labels: rows.map((row) => row.label),
    colors: rows.map((row, index) => (row.special ? MUTED : PALETTE[index])),
    ...donutLegend(width, height, (index) => countAndShare(rows[index], locale)),
    dataLabels: { enabled: true, dropShadow: { enabled: false }, formatter: (value) => `${Math.round(value)}%` },
    stroke: { colors: ["--color-pc-surface"], width: 2 },
    plotOptions: { pie: { donut: { size: "62%", labels: { show: true, total: { show: true, label: strings.answered, formatter: () => formatNumber(summary.answered, locale) } } } } },
  };
}

/** NPS: one 100% bar split into detractors, passives and promoters, each labelled with its share. */
function nps(summary, { locale, strings }) {
  const parts = ["detractors", "passives", "promoters"];
  return {
    ...base(summary, "nps", 132),
    chart: { type: "bar", stacked: true, stackType: "100%", height: summary.heights?.nps || 132, animations: { enabled: false } },
    series: parts.map((part) => ({ name: strings[part], data: [summary.nps?.[part]?.count || 0] })),
    colors: ["--color-pc-danger", "--color-pc-warning", "--color-pc-success"],
    plotOptions: { bar: { horizontal: true, barHeight: "56%" } },
    dataLabels: {
      enabled: true,
      style: { fontSize: "12px", fontWeight: 700, colors: ["--color-pc-on-brand"] },
      formatter: (_value, { seriesIndex }) => `${formatNumber(summary.nps?.[parts[seriesIndex]]?.percent, locale)}%`,
    },
    legend: { show: true, position: "bottom", fontSize: "13px" },
    xaxis: { categories: [""], labels: { show: false }, axisTicks: { show: false }, axisBorder: { show: false } },
    yaxis: { labels: { show: false } },
    grid: { show: false, padding: { top: -16, bottom: -8 } },
  };
}

/** Ranking: each choice's average position as a bar, best (lowest) first. */
function ranking(summary, { locale, rtl, strings }) {
  const rows = (summary.ranking || []).filter((row) => row.average !== null);
  return {
    ...base(summary, "bar", 30 * rows.length + 52),
    series: [{ name: strings.averagePosition, data: rows.map((row) => row.average) }],
    colors: [PALETTE[0]],
    plotOptions: { bar: { horizontal: true, barHeight: "68%", borderRadius: 2, borderRadiusApplication: "end", dataLabels: { position: rtl ? "bottom" : "top" } } },
    dataLabels: {
      enabled: true,
      offsetX: rtl ? -8 : 8,
      textAnchor: rtl ? "end" : "start",
      style: { fontSize: "12px", fontWeight: 600, colors: ["--color-pc-text-2"] },
      formatter: (value) => formatNumber(value, locale),
    },
    // one tick per position, and one past the last for the labels
    xaxis: {
      categories: rows.map((row) => row.label),
      min: 0,
      max: Math.max(1, summary.positions || 1) + 1,
      tickAmount: Math.max(1, summary.positions || 1) + 1,
      labels: { formatter: (value) => formatNumber(Math.round(value), locale) },
    },
    yaxis: { opposite: !!rtl, reversed: !!rtl, labels: { maxWidth: 220 } },
    grid: { xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } }, padding: { top: -14, bottom: -6 } },
  };
}

/** A matrix as 100% stacked bars, one per row, a colour per column. */
function stacked(summary, { rtl }) {
  const columns = summary.columns || [];
  const rows = summary.rows || [];
  return {
    ...base(summary, "stacked", 40 * rows.length + 90),
    chart: { type: "bar", stacked: true, stackType: "100%", height: summary.heights?.stacked || 40 * rows.length + 90, animations: { enabled: false } },
    series: columns.map((column, index) => ({ name: column.label, data: rows.map((row) => row.cells[index].count) })),
    // past the palette, columns share the muted colour rather than repeat one
    colors: columns.map((_column, index) => PALETTE[index] || MUTED),
    plotOptions: { bar: { horizontal: true, barHeight: "62%" } },
    dataLabels: { enabled: true, style: { fontSize: "11px", fontWeight: 700, colors: ["--color-pc-on-brand"] }, formatter: (value) => (value >= 8 ? `${Math.round(value)}%` : "") },
    legend: { show: true, position: "top", horizontalAlign: rtl ? "right" : "left", fontSize: "13px" },
    xaxis: { categories: rows.map((row) => row.label), labels: { formatter: (value) => `${value}%` } },
    yaxis: { opposite: !!rtl, reversed: !!rtl, labels: { maxWidth: 200 } },
  };
}

/**
 * A grouped chart (one bar or point per group, one series per number question or split answer): horizontal bars side
 * by side, stacked, or stacked to 100%; lines across the groups; or, with one series, a donut. Series take the palette
 * in order (past 8, the muted colour); one series takes the first colour, and a donut folds groups past the palette
 * into one muted slice.
 */
function grouped(summary, visual, { locale, rtl, strings, width }) {
  const groups = summary.groups || [];
  const heads = summary.series || [];
  if (!groups.length || !heads.length) return null;

  const single = heads.length === 1;
  const categories = groups.map((group) => group.label);
  const series = heads.map((head, index) => ({ name: head.label, data: groups.map((group) => group.values[index] ?? 0) }));
  const colours = heads.map((_head, index) => PALETTE[index] || MUTED);
  const height = summary.heights?.[visual] || 260;
  const legend = { show: !single, position: "top", horizontalAlign: rtl ? "right" : "left", fontSize: "13px" };
  const number = (value) => formatNumber(value, locale);

  if (visual === "donut") {
    // a slice per group in palette order; past the palette, the smallest groups share one muted slice, so no colour repeats
    const slices = foldPastPalette(
      groups.map((group) => ({ label: group.label, count: group.values[0] ?? 0, percent: 0, special: group.special })),
      strings.otherValues,
    );
    const values = slices.map((slice) => slice.count);
    return {
      chart: { type: "donut", height, animations: { enabled: false } },
      series: values,
      labels: slices.map((slice) => slice.label),
      colors: slices.map((slice, index) => (slice.special ? MUTED : PALETTE[index])),
      ...donutLegend(width, height, (index) => number(values[index])),
      dataLabels: { enabled: true, dropShadow: { enabled: false }, formatter: (value) => `${Math.round(value)}%` },
      stroke: { colors: ["--color-pc-surface"], width: 2 },
      plotOptions: { pie: { donut: { size: "62%" } } },
      tooltip: { enabled: true, y: { formatter: number } },
    };
  }

  if (visual === "line") {
    const scale = countScale(Math.max(0, ...series.flatMap((one) => one.data)));
    // past LABELLED_GROUPS the groups' names would crowd the axis: they're left to the tooltip
    const labelled = categories.length <= LABELLED_GROUPS;
    return {
      chart: { type: "line", height, animations: { enabled: false } },
      series,
      colors: colours,
      stroke: { width: 2, curve: "straight" },
      markers: { size: 4, strokeWidth: 2, strokeColors: "--color-pc-surface" },
      dataLabels: { enabled: false },
      legend,
      xaxis: {
        categories,
        labels: { show: labelled, rotate: -35, hideOverlappingLabels: true, trim: true, maxHeight: 64 },
        axisTicks: { show: labelled },
        tooltip: { enabled: false },
      },
      yaxis: { min: 0, max: scale.max, tickAmount: scale.ticks, labels: { formatter: (value) => number(Math.round(value)) } },
      tooltip: { enabled: true, shared: true, x: { show: true }, y: { formatter: number } },
    };
  }

  const stacked = visual === "stacked" || visual === "stacked100";
  const full = visual === "stacked100";
  const top = stacked ? Math.max(0, ...groups.map((_group, at) => series.reduce((sum, one) => sum + (one.data[at] || 0), 0))) : Math.max(0, ...series.flatMap((one) => one.data));
  const scale = countScale(top);
  return {
    chart: { type: "bar", stacked, stackType: full ? "100%" : undefined, height, animations: { enabled: false } },
    series,
    // one number per group: every bar the series' colour (the axis names the groups); several: a colour per series
    colors: colours,
    plotOptions: { bar: { horizontal: true, barHeight: single ? "68%" : "78%", borderRadius: 2, borderRadiusApplication: "end", dataLabels: { position: rtl ? "bottom" : "top" } } },
    dataLabels: single
      ? { enabled: true, offsetX: rtl ? -8 : 8, textAnchor: rtl ? "end" : "start", style: { fontSize: "12px", fontWeight: 600, colors: ["--color-pc-text-2"] }, formatter: number }
      : full
        ? { enabled: true, style: { fontSize: "11px", fontWeight: 700, colors: ["--color-pc-on-brand"] }, formatter: (value) => (value >= 8 ? `${Math.round(value)}%` : "") }
        : { enabled: false },
    legend,
    xaxis: full
      ? { categories, labels: { formatter: (value) => `${value}%` } }
      : { categories, min: 0, max: scale.max, tickAmount: scale.ticks, labels: { formatter: (value) => number(Math.round(value)) } },
    yaxis: { opposite: !!rtl, reversed: !!rtl, labels: { maxWidth: 200 } },
    grid: { xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } }, padding: { top: -8, bottom: -6 } },
    tooltip: { enabled: true, shared: !single, intersect: single, y: { formatter: number } },
  };
}

/** The options for a summary's visual, or null when the visual is HTML (table, heat, list, files, stats). */
export function chartOptions(summary, visual, context) {
  if (summary.kind === "grouped") return visual === "table" ? null : grouped(summary, visual, context);
  if (summary.kind === "ranking" && visual === "bar") return ranking(summary, context);
  if (summary.kind === "nps" && visual === "nps") return nps(summary, context);
  if (summary.kind === "matrix" && visual === "stacked") return stacked(summary, context);
  if (!summary.categories?.length) return null;

  switch (visual) {
    case "bar":
      return bar(summary, context);
    case "line":
      return line(summary, context);
    case "donut":
      return donut(summary, context);
    default:
      return null;
  }
}
