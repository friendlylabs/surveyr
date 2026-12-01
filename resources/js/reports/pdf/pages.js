/**
 * The report cut into 16:9 pages: a cover, the contents (with two sections or more), then each section's pages. A
 * section with text and one chart sets them side by side, as the page does; otherwise its text runs first and its cards
 * follow two across (a lone last one the row's full width), a row taking what's left of the page when that's
 * enough, a fresh page when it isn't. What doesn't fit carries on to the section's "continued" pages; a card is never
 * cut.
 */
import { BODY_BOTTOM, BODY_HEIGHT, BODY_TOP, BODY_WIDTH, GAP, MARGIN, TEXT } from "./theme.js";
import { layoutParagraphs, unwrap } from "./text.js";

/** Contents rows a page holds. */
export const CONTENTS_ROWS = 8;

/** The least height a row of cards is given; with less left on the page, it starts the next one. */
const ROW_MIN = 300;

/** In a side-by-side section, the text's column and the gap to the chart. */
const SPLIT_TEXT = 460;
const SPLIT_GAP = 40;

/** Places text lines from y down, up to the bottom; returns what's left over. */
function placeLines(page, lines, x, y, maxWidth) {
  const placed = [];
  let at = y;
  let index = 0;
  for (; index < lines.length; index++) {
    const gap = placed.length ? lines[index].gapBefore : 0;
    if (at + gap + TEXT.line > BODY_BOTTOM + 4) break;
    at += gap + TEXT.line;
    placed.push({ line: lines[index], x, y: at - (TEXT.line - TEXT.size) / 2 - 2 });
  }
  if (placed.length) page.blocks.push({ kind: "text", lines: placed, width: maxWidth });
  return { rest: lines.slice(index), bottom: at };
}

/** One section's pages. */
function sectionPages(doc, section) {
  const pages = [];
  const newPage = () => {
    const page = { type: "section", section, continued: pages.length > 0, blocks: [] };
    pages.push(page);
    return page;
  };

  // text beside its one chart
  if (section.cards.length === 1 && section.paragraphs.length) {
    const page = newPage();
    const lines = layoutParagraphs(doc, section.paragraphs, SPLIT_TEXT);
    let { rest } = placeLines(page, lines, MARGIN, BODY_TOP, SPLIT_TEXT);
    page.blocks.push({ kind: "card", card: section.cards[0], x: MARGIN + SPLIT_TEXT + SPLIT_GAP, y: BODY_TOP, w: BODY_WIDTH - SPLIT_TEXT - SPLIT_GAP, h: BODY_HEIGHT });
    // what the column couldn't hold runs on across the next pages' full width
    rest = rest.length ? layoutParagraphs(doc, unwrap(rest), TEXT.maxWidth) : [];
    while (rest.length) ({ rest } = placeLines(newPage(), rest, MARGIN, BODY_TOP, TEXT.maxWidth));
    return pages;
  }

  let page = newPage();
  let y = BODY_TOP;
  let rest = layoutParagraphs(doc, section.paragraphs, Math.min(TEXT.maxWidth, BODY_WIDTH));
  let first = true;
  while (rest.length) {
    if (!first) {
      page = newPage();
      y = BODY_TOP;
    }
    const placed = placeLines(page, rest, MARGIN, y, TEXT.maxWidth);
    rest = placed.rest;
    y = placed.bottom + GAP;
    first = false;
  }

  // cards two across; a lone last one the full width
  for (let index = 0; index < section.cards.length; index += 2) {
    const row = section.cards.slice(index, index + 2);
    if (page.blocks.length && BODY_BOTTOM - y < ROW_MIN) {
      page = newPage();
      y = BODY_TOP;
    }
    const height = BODY_BOTTOM - y;
    const cardWidth = row.length === 2 ? (BODY_WIDTH - GAP) / 2 : BODY_WIDTH;
    row.forEach((card, place) => page.blocks.push({ kind: "card", card, x: MARGIN + place * (cardWidth + GAP), y, w: cardWidth, h: height }));
    y = BODY_BOTTOM;
  }

  return pages;
}

/**
 * Every page of the document, numbered from 1, with the contents' entries pointing at their sections' first pages.
 *
 * @returns {Array<object>}
 */
export function paginate(doc, sections) {
  const contentsCount = sections.length > 1 ? Math.ceil(sections.length / CONTENTS_ROWS) : 0;
  const bodies = sections.map((section) => sectionPages(doc, section));

  let next = 2 + contentsCount;
  const entries = sections.map((section, index) => {
    const entry = { number: section.number, title: section.title, page: next };
    next += bodies[index].length;
    return entry;
  });

  const contents = Array.from({ length: contentsCount }, (_, part) => ({
    type: "contents",
    continued: part > 0,
    entries: entries.slice(part * CONTENTS_ROWS, (part + 1) * CONTENTS_ROWS),
  }));

  return [{ type: "cover" }, ...contents, ...bodies.flat()];
}
