/**
 * Text on a PDF page: setting a style, wrapping runs into lines (a query's answer kept whole, drawn as the chip the
 * page shows it as), and drawing them. Lengths in points; `y` is always a baseline.
 */
import { COLOR, FONT, FONT_SEMIBOLD, TEXT } from "./theme.js";

/** The room a chip takes either side of its text. */
const CHIP_PAD = 5;

/** Sets the font and size; weight is "normal", "semibold" or "bold". */
function font(doc, size, weight) {
  if (weight === "semibold") doc.setFont(FONT_SEMIBOLD, "normal");
  else doc.setFont(FONT, weight === "bold" ? "bold" : "normal");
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
export function width(doc, text, size, weight = "normal") {
  font(doc, size, weight);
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

/**
 * Paragraphs of runs wrapped to the width: one entry per line, its segments placed from the line's start, and the gap
 * to leave before it (a paragraph's first line, after the first, starts a paragraph gap further down).
 *
 * @returns {Array<{segments: Array<{text: string, x: number, chip: boolean}>, gapBefore: number, paragraph: number}>}
 */
export function layoutParagraphs(doc, paragraphs, maxWidth) {
  const space = width(doc, " ", TEXT.size);
  const lines = [];

  paragraphs.forEach((runs, index) => {
    // words, each a plain word or a whole chip; a space before a word is kept as a flag
    const words = [];
    runs.forEach((run) => {
      if (run.chip) {
        words.push({ text: run.text, chip: true, spaced: words.length > 0 && words.at(-1).trailing });
        return;
      }
      run.text.split(/(\s+)/).forEach((part, partIndex, parts) => {
        if (part === "") return;
        if (/^\s+$/.test(part)) {
          if (words.length) words.at(-1).trailing = true;
          return;
        }
        const spaced = words.length > 0 && (words.at(-1).trailing || (partIndex > 0 && /^\s+$/.test(parts[partIndex - 1])));
        words.push({ text: part, chip: false, spaced });
      });
    });

    let line = { segments: [], gapBefore: index > 0 ? TEXT.paragraphGap : 0, paragraph: index };
    let x = 0;
    words.forEach((word) => {
      const wordWidth = word.chip ? width(doc, word.text, TEXT.size, "semibold") + 2 * CHIP_PAD : width(doc, word.text, TEXT.size);
      const before = line.segments.length && word.spaced ? space : 0;
      if (line.segments.length && x + before + wordWidth > maxWidth) {
        lines.push(line);
        line = { segments: [], gapBefore: 0, paragraph: index };
        x = 0;
      }
      const spaced = line.segments.length > 0 && word.spaced;
      const at = x + (spaced ? space : 0);
      // plain words that follow one another share a segment, so the PDF holds whole phrases
      const last = line.segments.at(-1);
      if (last && !last.chip && !word.chip) last.text += `${spaced ? " " : ""}${word.text}`;
      else line.segments.push({ text: word.text, x: at, chip: word.chip });
      x = at + wordWidth;
    });
    if (line.segments.length) lines.push(line);
  });

  return lines;
}

/**
 * Laid-out lines back into paragraphs of runs (the part of a paragraph a column couldn't hold, and those after it), to
 * be laid out again at another width.
 */
export function unwrap(lines) {
  const paragraphs = new Map();
  lines.forEach((line) => {
    const runs = paragraphs.get(line.paragraph) ?? [];
    line.segments.forEach((segment, index) => {
      if (runs.length && index === 0) runs.push({ text: " ", chip: false });
      runs.push({ text: segment.text, chip: segment.chip });
    });
    paragraphs.set(line.paragraph, runs);
  });
  return [...paragraphs.values()];
}

/** The height the lines take, gaps included. */
export function linesHeight(lines) {
  return lines.reduce((total, line) => total + line.gapBefore + TEXT.line, 0);
}

/** Draws one laid-out line with its baseline at y. */
export function drawLine(doc, line, x, y) {
  line.segments.forEach((segment) => {
    if (!segment.chip) {
      style(doc, TEXT.size, "normal", COLOR.text);
      doc.text(segment.text, x + segment.x, y);
      return;
    }
    const chipWidth = width(doc, segment.text, TEXT.size, "semibold") + 2 * CHIP_PAD;
    doc.setFillColor(COLOR.brandSoft);
    doc.roundedRect(x + segment.x, y - TEXT.size * 0.82, chipWidth, TEXT.size * 1.18, 3, 3, "F");
    style(doc, TEXT.size, "semibold", COLOR.brandInk);
    doc.text(segment.text, x + segment.x + CHIP_PAD, y);
  });
}
