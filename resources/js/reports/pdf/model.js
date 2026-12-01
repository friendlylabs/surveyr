/**
 * The report as the PDF needs it, read from the page the reader is on (app/reports/partials/document and card): its
 * sections in order, each with its title, its text as runs (a `query:{…}` answer marked, so it's drawn as on screen),
 * and its cards: title, how many answered, the figures above the chart, the notes under it and the card's table (what a
 * table or heat table visual shows, and what a chart that can't be drawn falls back to).
 */

/** Text with its runs of white space folded to single spaces. */
const squash = (text) => (text || "").replace(/\s+/g, " ").trim();

/**
 * A paragraph's runs: plain text, and the answers of its queries (chip: true).
 *
 * @returns {Array<{text: string, chip: boolean}>}
 */
function runs(paragraph) {
  const out = [];
  paragraph.childNodes.forEach((node) => {
    const chip = node.nodeType === Node.ELEMENT_NODE && node.hasAttribute("data-report-query");
    const text = node.textContent.replace(/\s+/g, " ");
    if (text.trim() === "" && !text.includes(" ")) return;
    out.push({ text: chip ? text.trim() : text, chip });
  });
  // no leading or trailing space on the paragraph
  if (out.length && !out[0].chip) out[0].text = out[0].text.replace(/^ +/, "");
  if (out.length && !out.at(-1).chip) out.at(-1).text = out.at(-1).text.replace(/ +$/, "");
  return out.filter((run) => run.text !== "");
}

/** A card's table: its header cells and its rows' cells, as text; null when it has none. */
function table(card) {
  const element = card.querySelector('[data-viz-pane="table"] table');
  if (!element) return null;
  const cells = (row) => [...row.children].map((cell) => squash(cell.textContent));
  const head = element.querySelector("thead tr");
  return {
    head: head ? cells(head) : [],
    rows: [...element.querySelectorAll("tbody tr")].map(cells),
  };
}

/** One card: what it shows besides the chart itself, which the renderer draws from the analytics engine. */
function card(element) {
  return {
    name: element.dataset.vizCard,
    title: squash(element.querySelector(".pc-viz-title")?.textContent),
    meta: squash(element.querySelector(".pc-viz-meta")?.textContent),
    stats: [...element.querySelectorAll(".pc-viz-stat")].map((stat) => ({
      value: squash(stat.querySelector(".pc-viz-stat-value")?.textContent),
      label: squash(stat.querySelector(".pc-viz-stat-label")?.textContent),
    })),
    notes: [...element.querySelectorAll(".pc-viz-note, .pc-viz-none")].map((note) => squash(note.textContent)).filter(Boolean),
    table: table(element),
  };
}

/**
 * The document's sections, numbered as the page numbers them.
 *
 * @returns {Array<{number: number, title: string, paragraphs: Array<Array<{text: string, chip: boolean}>>, cards: Array<object>}>}
 */
export function readSections(root) {
  return [...root.querySelectorAll(".pc-report-section")].map((section, index) => {
    const paragraphs = [...section.querySelectorAll(".pc-report-text")].map(runs).filter((paragraph) => paragraph.length);
    return {
      number: index + 1,
      title: squash(section.querySelector(".pc-report-heading")?.textContent),
      paragraphs,
      cards: [...section.querySelectorAll("[data-viz-card]")].map(card),
    };
  });
}
