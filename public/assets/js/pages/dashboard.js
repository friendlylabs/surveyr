/**
 * The dashboard's responses chart (app/dashboard/partials/chart): its range switch (30 days, 90 days, 12 months)
 * redraws it from the year of daily counts in [data-dash-series], by day or, for 12 months, by month.
 */
(function () {
  /** The last `days` days, by day: [labels, counts]. */
  function daily(series, days) {
    const format = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { day: "numeric", month: "short" });
    const slice = series.slice(-days);

    return [slice.map((day) => format.format(new Date(day.date + "T00:00:00"))), slice.map((day) => day.count)];
  }

  /** The year by month, oldest first: [labels, counts]. */
  function monthly(series) {
    const format = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { month: "short", year: "2-digit" });
    const months = new Map();
    for (const day of series) {
      const key = day.date.slice(0, 7);
      months.set(key, (months.get(key) || 0) + day.count);
    }

    return [[...months.keys()].map((key) => format.format(new Date(key + "-01T00:00:00"))), [...months.values()]];
  }

  document.addEventListener("DOMContentLoaded", () => {
    const chart = document.querySelector("[data-dash-chart]");
    const range = document.querySelector("[data-dash-range]");
    const source = document.querySelector("[data-dash-series]");
    if (!chart || !range || !source || !window.pcCharts) return;

    const series = JSON.parse(source.textContent);
    const base = JSON.parse(chart.querySelector("script[type='application/json']").textContent);

    range.addEventListener("pc:tabchange", (event) => {
      const days = Number(event.detail.value);
      const [labels, counts] = days > 90 ? monthly(series) : daily(series, days);
      window.pcCharts.render(chart, {
        ...base,
        series: [{ ...base.series[0], data: counts }],
        xaxis: { ...base.xaxis, categories: labels, tickAmount: days > 90 ? undefined : 6 },
      });
    });
  });
})();
