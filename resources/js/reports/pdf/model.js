/**
 * The report as the PDF needs it, read from the page the reader is on (app/reports/partials/document and card): its
 * sections in order, each with its title, its text as paragraphs and list items of runs (marks, links and line breaks
 * kept, a `query:{…}` answer marked, so it's drawn as on screen),
 * and its cards: title, how many answered, the figures above the chart, the notes under it and the card's table (what a
 * table or heat table visual shows, and what a chart that can't be drawn falls back to).
 */

/** Text with its runs of white space folded to single spaces. */
const squash = (text) => (text || "").replace(/\s+/g, " ").trim();

/** The marks an element adds to the text inside it (App\Support\Reports\RichText's tags). */
const MARKS = { STRONG: { bold: true }, B: { bold: true }, EM: { italic: true }, I: { italic: true }, U: { underline: true }, S: { strike: true } };

/**
 * A block's runs: its text with the marks over it, its links' addresses, the answers of its queries (chip: true) and
 * its line breaks (newline: true).
 *
 * @returns {Array<{text: string, chip?: boolean, newline?: boolean, bold?: boolean, italic?: boolean, underline?: boolean, strike?: boolean, href?: string}>}
 */
function runs(block) {
  const out = [];
  const collect = (node, marks) => {
    if (node.nodeType === Node.TEXT_NODE) {
      const text = node.textContent.replace(/\s+/g, " ");
      if (text) out.push({ text, ...marks });
      return;
    }
    if (node.nodeType !== Node.ELEMENT_NODE) return;
    if (node.hasAttribute("data-report-query")) {
      out.push({ text: node.textContent.trim(), chip: true });
      return;
    }
    if (node.tagName === "BR") {
      out.push({ text: "", newline: true });
      return;
    }
    const added = node.tagName === "A" ? { href: node.getAttribute("href") } : MARKS[node.tagName] || {};
    node.childNodes.forEach((child) => collect(child, { ...marks, ...added }));
  };
  block.childNodes.forEach((node) => collect(node, {}));
  // no leading or trailing space on the block
  const first = out.find((run) => !run.newline);
  if (first && !first.chip) first.text = first.text.replace(/^ +/, "");
  const last = out.findLast((run) => !run.newline);
  if (last && !last.chip) last.text = last.text.replace(/ +$/, "");
  return out.filter((run) => run.text !== "" || run.newline);
}

/**
 * A section's text as paragraphs of runs: each <p> one, each list item one with its list (bulleted, or numbered with
 * its number).
 *
 * @returns {Array<{runs: Array<object>, list: ?{ordered: boolean, number: number, first: boolean}}>}
 */
function paragraphs(section) {
  const out = [];
  section.querySelectorAll(".pc-report-text").forEach((block) => {
    if (block.tagName === "UL" || block.tagName === "OL") {
      const start = Number(block.getAttribute("start")) || 1;
      [...block.children].forEach((item, index) => {
        const itemRuns = runs(item);
        if (itemRuns.length) out.push({ runs: itemRuns, list: { ordered: block.tagName === "OL", number: start + index, first: index === 0 } });
      });
      return;
    }
    const blockRuns = runs(block);
    if (blockRuns.length) out.push({ runs: blockRuns, list: null });
  });
  return out;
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
 * @returns {Array<{number: number, title: string, paragraphs: Array<object>, cards: Array<object>}>}
 */
export function readSections(root) {
  return [...root.querySelectorAll(".pc-report-section")].map((section, index) => ({
    number: index + 1,
    title: squash(section.querySelector(".pc-report-heading")?.textContent),
    paragraphs: paragraphs(section),
    cards: [...section.querySelectorAll("[data-viz-card]")].map(card),
  }));
}
