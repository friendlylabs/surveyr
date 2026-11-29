/**
 * Visualize's map cards (app/responses/visualize/partials/location): each Geo Location chart's map, drawn once the
 * card is on the page by map-draw.js (Leaflet, loaded only when a tab has a map). It follows the engine's visual: map
 * (pins and shapes), density (a shaded grid) or table (the map pane hidden, the latest locations shown).
 *
 *   const maps = mapCards(analytics, board, config);
 *   maps.destroy(); // before the board is swapped for another tab's
 */

/** Sets the board's map cards up; returns what tears them down. */
export function mapCards(analytics, board, config) {
  const cards = [...(board?.querySelectorAll("[data-viz-card]") || [])].filter((card) => card.querySelector("[data-viz-map]"));
  const maps = new Map();
  let destroyed = false;
  if (!cards.length) return { destroy() {} };

  /** Shows the card's map or table pane for its visual, and sets the map's mode. */
  function sync(card) {
    const name = card.dataset.vizCard;
    const visual = analytics.visual(name);
    const mapPane = card.querySelector('[data-viz-pane="map"]');
    const tablePane = card.querySelector('[data-viz-pane="table"]');
    if (mapPane) mapPane.hidden = visual === "table";
    tablePane?.classList.toggle("sr-only", visual !== "table");
    const map = maps.get(name);
    map?.setMode(visual === "density" ? "density" : "map");
    // once laid out, a map shown again takes its new size (and fits, if it opened hidden)
    if (map && visual !== "table") requestAnimationFrame(() => map.shown());
  }

  cards.forEach(sync);
  const stop = analytics.on("change", ({ name }) => {
    const card = cards.find((item) => item.dataset.vizCard === name);
    if (card) sync(card);
  });

  import("./map-draw.js").then(({ drawMap }) => {
    if (destroyed) return;
    cards.forEach((card) => {
      const name = card.dataset.vizCard;
      const map = drawMap(card.querySelector("[data-viz-map]"), analytics.summary(name), {
        responseUrl: (hash) => {
          const url = new URL(config.responsesUrl, location.href);
          url.searchParams.set("response", hash);
          return url.toString();
        },
        strings: config.strings.map || {},
      });
      maps.set(name, map);
      sync(card);
    });
  });

  return {
    destroy() {
      destroyed = true;
      stop();
      maps.forEach((map) => map.destroy());
      maps.clear();
    },
  };
}
