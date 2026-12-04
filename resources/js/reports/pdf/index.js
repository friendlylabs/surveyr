/**
 * A report as a PDF of 16:9 pages, made in the reader's browser (jsPDF, svg2pdf.js for the charts) from the page
 * they're on: what they see, the visuals they switched to included. Loaded only when Download is clicked
 * (reports/index.js), so the libraries and the fonts (Nunito Sans, embedded so the file looks the same anywhere) stay
 * out of the page until then.
 */
import { jsPDF } from "jspdf";
import "svg2pdf.js";
import regularUrl from "../../../fonts/NunitoSans-Regular.ttf?url";
import semiboldUrl from "../../../fonts/NunitoSans-SemiBold.ttf?url";
import boldUrl from "../../../fonts/NunitoSans-Bold.ttf?url";
import italicUrl from "../../../fonts/NunitoSans-Italic.ttf?url";
import boldItalicUrl from "../../../fonts/NunitoSans-BoldItalic.ttf?url";
import { readSections } from "./model.js";
import { paginate } from "./pages.js";
import { render } from "./render.js";
import { accentRamp, applyAccent, FONT, FONT_SEMIBOLD, PAGE } from "./theme.js";

/** A font file as base64, as jsPDF's virtual file system takes it. */
async function base64(url) {
  const bytes = new Uint8Array(await fetch(url).then((response) => response.arrayBuffer()));
  let binary = "";
  for (let index = 0; index < bytes.length; index += 0x8000) binary += String.fromCharCode(...bytes.subarray(index, index + 0x8000));
  return btoa(binary);
}

/**
 * Embeds the fonts: the family in every weight the charts' SVG asks for (svg2pdf names a weight's style "600normal" and
 * the like, "normal" and "bold" for 400 and 700), its italics (the text's italic marks), and the semibold under its own
 * name for the text drawn here.
 */
async function addFonts(doc) {
  const [regular, semibold, bold, italic, boldItalic] = await Promise.all([regularUrl, semiboldUrl, boldUrl, italicUrl, boldItalicUrl].map(base64));
  doc.addFileToVFS("NunitoSans-Regular.ttf", regular);
  doc.addFileToVFS("NunitoSans-SemiBold.ttf", semibold);
  doc.addFileToVFS("NunitoSans-Bold.ttf", bold);
  doc.addFileToVFS("NunitoSans-Italic.ttf", italic);
  doc.addFileToVFS("NunitoSans-BoldItalic.ttf", boldItalic);
  const styles = {
    "NunitoSans-Regular.ttf": ["normal", "100normal", "200normal", "300normal", "500normal"],
    "NunitoSans-SemiBold.ttf": ["600normal"],
    "NunitoSans-Bold.ttf": ["bold", "800normal", "900normal"],
    "NunitoSans-Italic.ttf": ["italic"],
    "NunitoSans-BoldItalic.ttf": ["bolditalic"],
  };
  Object.entries(styles).forEach(([file, names]) => names.forEach((name) => doc.addFont(file, FONT, name)));
  doc.addFont("NunitoSans-SemiBold.ttf", FONT_SEMIBOLD, "normal");
}

/** A file name from the report's title. */
const fileName = (title) => `${title.replace(/[\\/:*?"<>|]+/g, " ").trim().slice(0, 80) || "report"}.pdf`;

/**
 * Builds the PDF of the report under `root` ([data-report]) and downloads it.
 *
 * @param {{analytics: object, root: Element, meta: {title: string, description: ?string, published: string, sources: ?string, look: object, strings: object}, onProgress?: Function}} options
 */
export async function exportPdf({ analytics, root, meta, onProgress }) {
  const doc = new jsPDF({ orientation: "landscape", unit: "pt", format: [PAGE.width, PAGE.height], compress: true });
  await addFonts(doc);
  doc.setProperties({ title: meta.title, subject: meta.description || "", creator: meta.creator || "" });
  applyAccent(accentRamp(meta.look));

  const pages = paginate(doc, readSections(root));
  await render(doc, pages, analytics, meta, onProgress);
  doc.save(fileName(meta.title));
}
