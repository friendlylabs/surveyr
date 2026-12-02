/**
 * A visualizer card (app/responses/visualize/partials/card, app/reports/partials/card) kept in line with the analytics
 * engine: the visual it shows (the menu ticks it, its button wears its icon), its chart drawn when the visual is one,
 * its table otherwise; and its chart downloaded as a PNG. Shared by Visualize and the reports.
 */

/**
 * Brings the card in line with the engine: its visual, its chart drawn (at `width`, or its pane's own) when it has one.
 * On screen a chart is drawn taller by the card's data-viz-grow (px), set by a page that evens its columns.
 */
export function paintCard(analytics, card, width = null) {
  const name = card.dataset.vizCard;
  const visual = analytics.visual(name);
  card.querySelectorAll("[data-viz-visual]").forEach((item) => {
    const showing = item.dataset.vizVisual === visual;
    item.classList.toggle("pc-dropdown-item-active", showing);
    item.setAttribute("aria-checked", showing ? "true" : "false");
    const icon = card.querySelector("[data-viz-visual-icon]");
    if (showing && icon) icon.className = `fa-regular fa-${item.dataset.vizIcon} text-base`;
  });

  const chartPane = card.querySelector('[data-viz-pane="chart"]');
  if (!chartPane) return;
  const tablePane = card.querySelector('[data-viz-pane="table"]');
  const options = analytics.chart(name);
  chartPane.hidden = !options;
  tablePane?.classList.toggle("sr-only", !!options);
  // disabled rather than hidden, so the buttons beside it don't shift
  const png = card.querySelector("[data-viz-png]");
  if (png) png.disabled = !options;

  if (options) {
    const holder = chartPane.querySelector("[data-pc-chart]");
    holder.setAttribute("aria-label", analytics.describe(name));
    const chart = analytics.chart(name, null, { width: width ?? chartPane.clientWidth });
    const grow = width === null ? Number(card.dataset.vizGrow || 0) : 0;
    const drawn = grow ? { ...chart, chart: { ...chart.chart, height: chart.chart.height + grow } } : chart;
    const printed = width === null ? drawn : { ...drawn, chart: { ...drawn.chart, width } };
    // a legend beside the chart goes under it in a narrow (printed) column
    if (width !== null && drawn.legend?.position === "right") printed.legend = { ...drawn.legend, position: "bottom" };
    // the space held for the chart follows the visual's own height, not the one the card opened with
    const canvas = holder.querySelector("[data-pc-chart-canvas]");
    if (canvas) canvas.style.minHeight = `${drawn.chart.height}px`;
    window.pcCharts?.render(holder, printed);
  }
}

/** The card's chart as a PNG, named after its title. */
export function downloadCard(analytics, card) {
  const chart = window.pcCharts?.get(card.querySelector("[data-pc-chart]"));
  if (!chart) return;
  const title = analytics.summary(card.dataset.vizCard).title;
  chart.dataURI({ scale: 2 }).then(({ imgURI }) => {
    const link = document.createElement("a");
    link.href = imgURI;
    link.download = `${title.replace(/[\\/:*?"<>|]+/g, " ").trim().slice(0, 80) || "chart"}.png`;
    link.click();
  });
}
