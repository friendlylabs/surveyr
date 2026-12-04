/**
 * Draws the paginated report (pages.js) onto a jsPDF document, in the report's accent: the cover (white, its generative
 * pattern on the right, patterns.js), the contents on a deep panel of the accent (each entry a link to its section),
 * and each section's pages on the app's grey ground with the accent's strip across the top, the section's "01" number
 * and title, and the report's name and the page number in a pill along the foot; the other pages show a faint corner of
 * the pattern unless the report turns it off. A card is drawn white, as on screen: its title and how many answered,
 * its figures, its chart (ApexCharts, drawn off screen at the card's size in the light palette and copied in as vector
 * graphics by svg2pdf, with its legend drawn here, as ApexCharts draws legends in HTML), or its table, then its notes.
 */
import { BODY_TOP, BODY_WIDTH, COLOR, FONT, FOOTER_BASELINE, HEADER_BASELINE, MARGIN, PAGE, PALETTE, resolveTokens } from "./theme.js";
import { drawLine, fit, style, width, wrap } from "./text.js";
import { AREA, patternShapes } from "./patterns.js";

/** A card's padding, and the heights its parts take. */
const PAD = 20;

/** How far the pattern's faint corner reaches into the other pages. */
const CORNER = 300;

/** The accent's ramp as applyAccent set it: ink, mid, accent, light, tint. */
const ramp = () => [COLOR.deep, COLOR.brandInk, COLOR.brand, COLOR.brandMid, COLOR.brandSoft];
const TABLE_ROW = 26;
const LEGEND_ROW = 20;

/** Deep-merges plain objects; arrays and other values from `override` replace those in `base` (charts/index.js). */
function merge(base, override) {
  const out = { ...base };
  for (const [key, value] of Object.entries(override || {})) {
    const plain = value && typeof value === "object" && !Array.isArray(value);
    out[key] = plain && base[key] && typeof base[key] === "object" ? merge(base[key], value) : value;
  }
  return out;
}

/** "Page :page of :pages" and the like: `:name` placeholders filled in. */
const fill = (text, values) => text.replace(/:([a-z]+)/gi, (match, key) => (key in values ? String(values[key]) : match));

// --- page furniture ------------------------------------------------------------------------------------------------

/** A section's number as the PDF shows it: "01". */
const numbered = (number) => String(number).padStart(2, "0");

/** Fills the whole page with a colour. */
function paint(doc, colour) {
  doc.setFillColor(colour);
  doc.rect(0, 0, PAGE.width, PAGE.height, "F");
}

/**
 * The foot of a page: the report's name, and the page number in a pill (on the dark
 * contents page, in its own shades).
 */
function footer(doc, meta, page, pages, dark = false) {
  style(doc, 11, "normal", dark ? COLOR.muted2 : COLOR.muted);
  doc.text(fit(doc, meta.title, BODY_WIDTH - 180, 11), MARGIN, FOOTER_BASELINE);
  const label = fill(meta.strings.page, { page, pages });
  const pillWidth = width(doc, label, 11, "semibold") + 16;
  doc.setFillColor(dark ? COLOR.deepRule : COLOR.brandSoft);
  doc.roundedRect(PAGE.width - MARGIN - pillWidth, FOOTER_BASELINE - 13, pillWidth, 19, 4, 4, "F");
  style(doc, 11, "semibold", dark ? COLOR.white : COLOR.brandInk);
  doc.text(label, PAGE.width - MARGIN - pillWidth / 2, FOOTER_BASELINE, { align: "center" });
}

/** A section page's heading: its number in the brand colour, then its title. */
function heading(doc, title, number, continuedLabel) {
  style(doc, 30, "bold", COLOR.brand);
  const numberText = numbered(number);
  doc.text(numberText, MARGIN, HEADER_BASELINE);
  const x = MARGIN + width(doc, numberText, 30, "bold") + 14;
  const label = fit(doc, title, BODY_WIDTH - (x - MARGIN) - 200, 26, "bold");
  style(doc, 26, "bold", COLOR.ink);
  doc.text(label, x, HEADER_BASELINE);
  if (continuedLabel) {
    style(doc, 16, "normal", COLOR.muted);
    doc.text(continuedLabel, x + width(doc, label, 26, "bold") + 12, HEADER_BASELINE);
  }
}

// --- the cover and contents ------------------------------------------------------------------------------------------

/**
 * Copies pattern shapes (patterns.js, drawn in its AREA field) into the page through svg2pdf: placed at (x, y), scaled,
 * clipped to the box, or to a quarter circle hung from the box's top right corner, and see-through by `opacity`.
 */
async function drawPattern(doc, shapes, { x, y, width: boxWidth, height: boxHeight, scale = 1, opacity = 1, quarter = false }) {
  if (!shapes) return;
  const clip = quarter ? `<circle cx="${boxWidth}" cy="0" r="${Math.min(boxWidth, boxHeight)}"/>` : `<rect width="${boxWidth}" height="${boxHeight}"/>`;
  const markup = `<svg xmlns="http://www.w3.org/2000/svg" width="${boxWidth}" height="${boxHeight}" viewBox="0 0 ${boxWidth} ${boxHeight}">`
    + `<defs><clipPath id="patternClip">${clip}</clipPath></defs>`
    + `<g clip-path="url(#patternClip)"><g opacity="${opacity}" transform="scale(${scale})">${shapes}</g></g></svg>`;
  const svg = new DOMParser().parseFromString(markup, "image/svg+xml").documentElement;
  // svg2pdf measures what it draws, so the SVG is in the page (out of sight) while it does
  const host = document.createElement("div");
  host.style.cssText = "position:fixed;left:-20000px;top:0;";
  host.append(svg);
  document.body.append(host);
  try {
    await doc.svg(svg, { x, y, width: boxWidth, height: boxHeight });
  } finally {
    host.remove();
  }
}

/** The faint corner of the pattern on the other pages: its light shades on a light page, its mid ones on the dark contents. */
async function pageCorner(doc, look, dark) {
  if (!look.pages || look.pattern === "none") return;
  const quiet = dark ? [COLOR.brandInk, COLOR.brandInk, COLOR.brandInk, COLOR.brandInk, COLOR.deepRule] : [COLOR.brandMid, COLOR.brandMid, COLOR.brandMid, COLOR.brandSoft, COLOR.brandSoft];
  const shapes = patternShapes(look.pattern, look.seed, quiet, dark ? COLOR.deep : COLOR.surfaceAlt);
  await drawPattern(doc, shapes, { x: PAGE.width - CORNER, y: 0, width: CORNER, height: CORNER, scale: 0.62, opacity: dark ? 0.55 : 0.6, quarter: true });
}

async function cover(doc, meta) {
  const look = meta.look;
  await drawPattern(doc, patternShapes(look.pattern, look.seed, ramp(), "#ffffff"), { x: PAGE.width - AREA.width, y: 0, width: AREA.width, height: AREA.height });
  const top = 230;
  doc.setFillColor(COLOR.brand);
  doc.rect(MARGIN, top, 56, 6, "F");

  const titleLines = wrap(doc, meta.title, 640, 48, "bold").slice(0, 3);
  style(doc, 48, "bold", COLOR.ink);
  let y = top + 76;
  titleLines.forEach((line) => {
    doc.text(line, MARGIN, y);
    y += 58;
  });

  if (meta.description) {
    const lines = wrap(doc, meta.description, 620, 20).slice(0, 3);
    style(doc, 20, "normal", COLOR.text2);
    y += 4;
    lines.forEach((line) => {
      doc.text(line, MARGIN, y);
      y += 30;
    });
  }

  style(doc, 14, "normal", COLOR.muted);
  doc.text(meta.published, MARGIN, PAGE.height - 96);
  if (meta.sources) doc.text(fit(doc, meta.sources, 640, 14), MARGIN, PAGE.height - 72);
}

/** The contents on the deep green panel: each section's number large in the brand colour, its title, its page. */
async function contents(doc, page, meta) {
  paint(doc, COLOR.deep);
  await pageCorner(doc, meta.look, true);
  style(doc, 26, "bold", COLOR.white);
  doc.text(meta.strings.contents, MARGIN, HEADER_BASELINE);
  if (page.continued) {
    style(doc, 16, "normal", COLOR.muted2);
    doc.text(meta.strings.continued, MARGIN + width(doc, meta.strings.contents, 26, "bold") + 12, HEADER_BASELINE);
  }
  const rowHeight = 62;
  page.entries.forEach((entry, index) => {
    const top = BODY_TOP + index * rowHeight;
    style(doc, 32, "bold", COLOR.brand);
    doc.text(numbered(entry.number), MARGIN, top + 42);
    const title = entry.title || fill(meta.strings.section, { number: entry.number });
    style(doc, 20, "semibold", entry.title ? COLOR.white : COLOR.muted2);
    doc.text(fit(doc, title, BODY_WIDTH - 160, 20, "semibold"), MARGIN + 72, top + 40);
    style(doc, 16, "normal", COLOR.muted2);
    doc.text(String(entry.page), PAGE.width - MARGIN, top + 40, { align: "right" });
    if (index < page.entries.length - 1) {
      doc.setDrawColor(COLOR.deepRule);
      doc.setLineWidth(1);
      doc.line(MARGIN, top + rowHeight, PAGE.width - MARGIN, top + rowHeight);
    }
    doc.link(MARGIN, top, BODY_WIDTH, rowHeight, { pageNumber: entry.page });
  });
}

// --- cards ---------------------------------------------------------------------------------------------------------

/** The text of a legend formatter's result, which is HTML (ApexCharts writes it as such). */
function plainText(html) {
  return new DOMParser().parseFromString(String(html), "text/html").body.textContent.replace(/\s+/g, " ").trim();
}

/** The legend a chart would draw: each series' (or slice's) colour and label. */
function legendItems(options) {
  const colours = (options.colors || PALETTE).map((colour) => resolveTokens(colour));
  const type = options.chart?.type;
  if (type === "donut" || type === "pie") {
    const format = options.legend?.formatter;
    return (options.labels || []).map((label, seriesIndex) => ({
      label: format ? plainText(format(label, { seriesIndex, w: { globals: {} } })) : label,
      colour: colours[seriesIndex % colours.length],
    }));
  }
  if (!options.legend?.show || !Array.isArray(options.series) || options.series.length < 2) return [];
  return options.series.map((series, index) => ({ label: series.name, colour: resolveTokens(series.color) || colours[index % colours.length] }));
}

/** Legend items wrapped into rows across the width. */
function legendRows(doc, items, maxWidth) {
  const rows = [];
  let row = [];
  let x = 0;
  items.forEach((item) => {
    const itemWidth = 16 + width(doc, item.label, 12) + 18;
    if (row.length && x + itemWidth > maxWidth) {
      rows.push(row);
      row = [];
      x = 0;
    }
    row.push({ ...item, x });
    x += itemWidth;
  });
  if (row.length) rows.push(row);
  return rows;
}

function drawLegend(doc, rows, x, y) {
  rows.forEach((row, index) => {
    const baseline = y + index * LEGEND_ROW + 12;
    row.forEach((item) => {
      doc.setFillColor(item.colour);
      doc.roundedRect(x + item.x, baseline - 9, 10, 10, 2, 2, "F");
      style(doc, 12, "normal", COLOR.text2);
      doc.text(item.label, x + item.x + 16, baseline);
    });
  });
}

/** Draws the chart off screen at the size given and copies its SVG into the page. */
async function drawChart(doc, options, x, y, chartWidth, chartHeight) {
  const host = document.createElement("div");
  host.style.cssText = `position:fixed;left:-20000px;top:0;width:${chartWidth}px;height:${chartHeight}px;`;
  document.body.append(host);
  const drawn = merge(
    {
      chart: { fontFamily: FONT, foreColor: COLOR.muted, background: "transparent", toolbar: { show: false }, zoom: { enabled: false } },
      colors: [COLOR.brand],
      theme: { mode: "light" },
      grid: { borderColor: COLOR.border, strokeDashArray: 3, padding: { left: 4, right: 8 } },
      xaxis: { axisBorder: { color: COLOR.border }, axisTicks: { color: COLOR.border } },
      dataLabels: { enabled: false },
      states: { active: { filter: { type: "none" } } },
    },
    resolveTokens(options),
  );
  drawn.chart = { ...drawn.chart, width: chartWidth, height: chartHeight, animations: { enabled: false }, redrawOnParentResize: false };
  drawn.legend = { ...(drawn.legend || {}), show: false };
  drawn.tooltip = { enabled: false };
  drawn.responsive = [];

  const chart = new window.ApexCharts(host, drawn);
  try {
    await chart.render();
    const svg = host.querySelector("svg");
    if (!svg) return;
    // ApexCharts keeps its HTML legend in a foreignObject, which svg2pdf can't draw, and its hover crosshairs hidden by
    // CSS, which svg2pdf doesn't read
    svg.querySelectorAll('foreignObject, [class*="crosshairs"]').forEach((node) => node.remove());
    await doc.svg(svg, { x, y, width: chartWidth, height: chartHeight });
  } finally {
    chart.destroy();
    host.remove();
  }
}

/** Draws the card's table in the space given; rows that don't fit are counted under it. */
function drawTable(doc, data, x, y, tableWidth, height, strings) {
  const columns = Math.max(data.head.length, ...data.rows.map((row) => row.length));
  if (!columns) return;
  // the first column takes what the others leave; the others hold numbers, right-aligned
  const otherWidth = columns > 1 ? Math.min(120, (tableWidth * 0.45) / (columns - 1)) : 0;
  const firstWidth = tableWidth - otherWidth * (columns - 1);
  const cellX = (index) => (index === 0 ? x : x + firstWidth + otherWidth * index);
  const drawRow = (cells, top, size, weight, colour) => {
    cells.forEach((cell, index) => {
      style(doc, size, weight, colour);
      const room = (index === 0 ? firstWidth : otherWidth) - 12;
      if (index === 0) doc.text(fit(doc, cell, room, size, weight), cellX(0), top + 17);
      else doc.text(fit(doc, cell, room, size, weight), cellX(index) + otherWidth - 2, top + 17, { align: "right" });
    });
  };

  let top = y;
  if (data.head.length) {
    drawRow(data.head, top, 12, "semibold", COLOR.muted);
    top += TABLE_ROW;
  }
  const fits = Math.max(0, Math.floor((y + height - top) / TABLE_ROW));
  const shown = data.rows.length > fits ? data.rows.slice(0, Math.max(0, fits - 1)) : data.rows;
  shown.forEach((row) => {
    doc.setDrawColor(COLOR.faint);
    doc.setLineWidth(1);
    doc.line(x, top, x + tableWidth, top);
    drawRow(row, top, 13, "normal", COLOR.text);
    top += TABLE_ROW;
  });
  if (shown.length < data.rows.length) {
    style(doc, 12, "normal", COLOR.muted);
    doc.text(fill(strings.moreRows, { count: data.rows.length - shown.length }), x, top + 17);
  }
}

async function drawCard(doc, block, analytics, strings) {
  const { card, x, y, w, h } = block;
  doc.setFillColor(COLOR.white);
  doc.roundedRect(x, y, w, h, 4, 4, "F");

  const innerX = x + PAD;
  const innerWidth = w - 2 * PAD;
  let top = y + PAD;

  style(doc, 16, "semibold", COLOR.ink);
  doc.text(fit(doc, card.title, innerWidth, 16, "semibold"), innerX, top + 14);
  top += 22;
  if (card.meta) {
    style(doc, 12, "normal", COLOR.muted);
    doc.text(fit(doc, card.meta, innerWidth, 12), innerX, top + 12);
    top += 18;
  }
  top += 14;

  if (card.stats.length) {
    const statWidth = Math.min(180, innerWidth / card.stats.length);
    card.stats.forEach((stat, index) => {
      style(doc, 22, "bold", COLOR.ink);
      doc.text(fit(doc, stat.value, statWidth - 12, 22, "bold"), innerX + index * statWidth, top + 20);
      style(doc, 12, "normal", COLOR.muted);
      doc.text(fit(doc, stat.label, statWidth - 12, 12), innerX + index * statWidth, top + 38);
    });
    top += 58;
  }

  // notes sit at the foot of the card
  const noteLines = card.notes.flatMap((note) => wrap(doc, note, innerWidth, 12));
  const bottom = y + h - PAD - noteLines.length * 17;
  noteLines.forEach((line, index) => {
    style(doc, 12, "normal", COLOR.muted);
    doc.text(line, innerX, bottom + 13 + index * 17);
  });

  const options = analytics.chart(card.name, null, { width: innerWidth });
  const room = bottom - top - (noteLines.length ? 8 : 0);
  if (!options) {
    if (card.table) drawTable(doc, card.table, innerX, top, innerWidth, room, strings);
    return;
  }
  const rows = legendRows(doc, legendItems(options), innerWidth);
  // a donut names its slices beside it when there's room, as on screen
  const beside = rows.length && (options.chart?.type === "donut" || options.chart?.type === "pie") && innerWidth > 420;
  if (beside) {
    const legendWidth = Math.min(260, innerWidth * 0.42);
    const sideRows = legendRows(doc, legendItems(options), 1).map((row) => row.map((item) => ({ ...item, label: fit(doc, item.label, legendWidth - 16, 12) })));
    const chartWidth = innerWidth - legendWidth - 16;
    await drawChart(doc, options, innerX, top, chartWidth, room);
    drawLegend(doc, sideRows, innerX + chartWidth + 16, top + Math.max(0, (room - sideRows.length * LEGEND_ROW) / 2));
    return;
  }
  if (rows.length) {
    drawLegend(doc, rows, innerX, top);
    top += rows.length * LEGEND_ROW + 6;
  }
  await drawChart(doc, options, innerX, top, innerWidth, bottom - top - (noteLines.length ? 8 : 0));
}

// --- the document --------------------------------------------------------------------------------------------------

/**
 * Draws every page; `onProgress(done, total)` after each.
 *
 * @param {object} meta {title, description, published, sources, look, strings}: look as App\Support\Reports\Look::of()
 *   gives it, the accent already applied (applyAccent)
 */
export async function render(doc, pages, analytics, meta, onProgress = () => {}) {
  for (let index = 0; index < pages.length; index++) {
    if (index > 0) doc.addPage();
    const page = pages[index];
    if (page.type === "cover") await cover(doc, meta);
    if (page.type === "contents") await contents(doc, page, meta);
    if (page.type === "section") {
      // the app's grey ground with the pattern's faint corner and the accent's strip across the top; the cards sit on
      // it in white
      paint(doc, COLOR.surfaceAlt);
      await pageCorner(doc, meta.look, false);
      doc.setFillColor(COLOR.brand);
      doc.rect(0, 0, PAGE.width, 6, "F");
      const title = page.section.title || fill(meta.strings.section, { number: page.section.number });
      heading(doc, title, page.section.number, page.continued ? meta.strings.continued : null);
      for (const block of page.blocks) {
        if (block.kind === "text") block.lines.forEach(({ line, x, y }) => drawLine(doc, line, x, y));
        if (block.kind === "card") await drawCard(doc, block, analytics, meta.strings);
      }
    }
    if (page.type !== "cover") footer(doc, meta, index + 1, pages.length, page.type === "contents");
    onProgress(index + 1, pages.length);
  }
}
