/**
 * Text on a PDF page: setting a style, wrapping a section's paragraphs and list items into lines (each word in its
 * own marks, a query's answer kept whole, drawn as the chip the page shows it as, a line break kept, a list item hung
 * behind its bullet or number), and drawing them: underlines, strikes and links (clickable, in the accent's ink) as
 * the page draws them. Lengths in points; `y` is always a baseline.
 */
import { COLOR, FONT, FONT_SEMIBOLD, TEXT } from "./theme.js";

/** The room a chip takes either side of its text. */
const CHIP_PAD = 5;

/** How far a list item's text sits in, its marker in the space before it, and the gap between items. */
const LIST_INDENT = 22;
const ITEM_GAP = 4;

/** Sets the font and size; weight is "normal", "semibold" or "bold", in italics when asked (semibold has none). */
function font(doc, size, weight, italic = false) {
  if (weight === "semibold") doc.setFont(FONT_SEMIBOLD, "normal");
  else doc.setFont(FONT, `${weight === "bold" ? "bold" : ""}${italic ? "italic" : ""}` || "normal");
  doc.setFontSize(size);
}

/** Sets the font, size and colour. */
export function style(doc, size, weight = "normal", color = COLOR.text) {
  font(doc, size, weight);
  doc.setTextColor(color);
}

/**
 * How wide the text is in the given style. It leaves that font set but not the colour, so measuring between style()
 * and text() keeps the colour style() set.
 */
export function width(doc, text, size, weight = "normal", italic = false) {
  font(doc, size, weight, italic);
  return doc.getTextWidth(text);
}

/** The text cut to fit the width, with an ellipsis when it had to be cut. */
export function fit(doc, text, maxWidth, size, weight = "normal") {
  if (width(doc, text, size, weight) <= maxWidth) return text;
  let cut = text;
  while (cut.length > 1 && width(doc, `${cut}…`, size, weight) > maxWidth) cut = cut.slice(0, -1);
  return `${cut.trimEnd()}…`;
}

/** Plain text wrapped to the width: its lines. */
export function wrap(doc, text, maxWidth, size, weight = "normal") {
  font(doc, size, weight);
  return doc.splitTextToSize(text, maxWidth);
}

/** A run's marks, as a key two pieces of text share when they can be drawn as one. */
const styleKey = (run) => [run.bold, run.italic, run.underline, run.strike, run.href].map((value) => value || "").join("|");

/** A piece of text's width in its marks (a chip's in the chip's own type, with its padding). */
function pieceWidth(doc, piece) {
  return piece.chip ? width(doc, piece.text, TEXT.size, "semibold") + 2 * CHIP_PAD : width(doc, piece.text, TEXT.size, piece.bold ? "bold" : "normal", piece.italic);
}

/**
 * Paragraphs and list items wrapped to the width: one entry per line, its segments placed from the line's start (past
 * the indent a list item hangs at), the gap to leave before it (a paragraph gap before a paragraph's first line, a
 * smaller one between a list's items), and on a list item's first line its marker.
 *
 * @param {Array<{runs: Array<object>, list: ?object}>} paragraphs
 * @returns {Array<{segments: Array<object>, gapBefore: number, paragraph: number, list: ?object, indent: number, marker: ?string}>}
 */
export function layoutParagraphs(doc, paragraphs, maxWidth) {
  const space = width(doc, " ", TEXT.size);
  const lines = [];

  paragraphs.forEach(({ runs, list }, index) => {
    const indent = list ? LIST_INDENT : 0;
    const room = maxWidth - indent;
    // words, each in its run's marks, or a whole chip, or a line break; a space before a word is kept as a flag
    const words = [];
    let pendingSpace = false;
    runs.forEach((run) => {
      if (run.newline) {
        words.push({ newline: true });
        pendingSpace = false;
        return;
      }
      if (run.chip) {
        words.push({ ...run, spaced: pendingSpace && words.length > 0 });
        pendingSpace = false;
        return;
      }
      run.text.split(/(\s+)/).forEach((part) => {
        if (part === "") return;
        if (/^\s+$/.test(part)) {
          pendingSpace = true;
          return;
        }
        words.push({ ...run, text: part, spaced: pendingSpace && words.length > 0 });
        pendingSpace = false;
      });
    });

    const gapBefore = index === 0 ? 0 : list && !list.first ? ITEM_GAP : TEXT.paragraphGap;
    const marker = list ? (list.ordered ? `${list.number}.` : "•") : null;
    let line = { segments: [], gapBefore, paragraph: index, list, indent, marker };
    let x = 0;
    const next = () => {
      lines.push(line);
      line = { segments: [], gapBefore: 0, paragraph: index, list, indent, marker: null };
      x = 0;
    };
    words.forEach((word) => {
      if (word.newline) {
        next();
        return;
      }
      const wordWidth = pieceWidth(doc, word);
      const spaced = line.segments.length > 0 && word.spaced;
      if (line.segments.length && x + (spaced ? space : 0) + wordWidth > room) next();
      const gap = line.segments.length > 0 && word.spaced ? space : 0;
      const at = x + gap;
      // words in the same marks share a segment, so the PDF holds whole phrases (a space kept inside it)
      const last = line.segments.at(-1);
      if (last && !last.chip && !word.chip && styleKey(last) === styleKey(word)) last.text += `${gap ? " " : ""}${word.text}`;
      else line.segments.push({ ...word, x: at, spaced: undefined });
      x = at + wordWidth;
    });
    if (line.segments.length) lines.push(line);
  });

  return lines;
}

/**
 * Laid-out lines back into paragraphs of runs (the part of a paragraph or item a column couldn't hold, and those
 * after it), to be laid out again at another width; a line carried on starts its paragraph again, so it isn't given a
 * second marker.
 */
export function unwrap(lines) {
  const paragraphs = new Map();
  lines.forEach((line) => {
    const paragraph = paragraphs.get(line.paragraph) ?? { runs: [], list: line.list && line.marker ? line.list : line.list ? { ...line.list, continued: true } : null };
    line.segments.forEach((segment, index) => {
      if (paragraph.runs.length && index === 0) paragraph.runs.push({ text: " " });
      const { x, ...run } = segment;
      paragraph.runs.push(run);
    });
    paragraphs.set(line.paragraph, paragraph);
  });
  return [...paragraphs.values()];
}

/** The height the lines take, gaps included. */
export function linesHeight(lines) {
  return lines.reduce((total, line) => total + line.gapBefore + TEXT.line, 0);
}

/** Draws one laid-out line with its baseline at y: its marker, then each segment in its marks. */
export function drawLine(doc, line, x, y) {
  const left = x + (line.indent || 0);
  if (line.marker && !line.list?.continued) {
    style(doc, TEXT.size, line.list?.ordered ? "normal" : "bold", COLOR.muted);
    doc.text(line.marker, left - 8, y, { align: "right" });
  }
  line.segments.forEach((segment) => {
    const at = left + segment.x;
    if (segment.chip) {
      const chipWidth = width(doc, segment.text, TEXT.size, "semibold") + 2 * CHIP_PAD;
      doc.setFillColor(COLOR.brandSoft);
      doc.roundedRect(at, y - TEXT.size * 0.82, chipWidth, TEXT.size * 1.18, 3, 3, "F");
      style(doc, TEXT.size, "semibold", COLOR.brandInk);
      doc.text(segment.text, at + CHIP_PAD, y);
      return;
    }
    const colour = segment.href ? COLOR.brandInk : segment.bold ? COLOR.ink : COLOR.text;
    font(doc, TEXT.size, segment.bold ? "bold" : "normal", segment.italic);
    doc.setTextColor(colour);
    doc.text(segment.text, at, y);
    const segmentWidth = doc.getTextWidth(segment.text);
    doc.setDrawColor(colour);
    doc.setLineWidth(0.9);
    if (segment.underline || segment.href) doc.line(at, y + 2.2, at + segmentWidth, y + 2.2);
    if (segment.strike) doc.line(at, y - TEXT.size * 0.3, at + segmentWidth, y - TEXT.size * 0.3);
    if (segment.href) doc.link(at, y - TEXT.size, segmentWidth, TEXT.size * 1.3, { url: segment.href });
  });
}
