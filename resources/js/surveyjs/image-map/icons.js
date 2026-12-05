/**
 * The hotspot editor's own icons (editor.js): 20px line icons, a 1.5 stroke with rounded joins, drawn in currentColor so
 * they take their button's colour (muted, or the brand's when picked). The shape tools carry the handles a selected part
 * shows on the picture; the part actions show their axis or turn.
 */
const svg = (body) => `<svg viewBox="0 0 20 20" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true" focusable="false">${body}</svg>`;

/** A small filled handle, centred on (x, y). */
const handle = (x, y) => `<rect x="${x - 1.5}" y="${y - 1.5}" width="3" height="3" rx=".5" fill="currentColor" stroke="none"/>`;

export const ICONS = {
  select: svg('<path d="M5 3.5 15 9.6l-4.6 1.3 2.7 4.7-1.9 1.1-2.7-4.7L5 15Z"/>'),
  pan: svg('<path d="M10 2.75v14.5M2.75 10h14.5M7.75 5 10 2.75 12.25 5M7.75 15 10 17.25 12.25 15M5 7.75 2.75 10 5 12.25M15 7.75 17.25 10 15 12.25"/>'),
  rect: svg(`<rect x="4.5" y="5.5" width="11" height="9" rx=".5"/>${handle(4.5, 5.5)}${handle(15.5, 5.5)}${handle(4.5, 14.5)}${handle(15.5, 14.5)}`),
  circle: svg(`<circle cx="10" cy="10" r="6.25"/>${handle(10, 10)}${handle(16.25, 10)}`),
  polygon: svg(`<path d="M5 6.5 12.5 4 16 10.5 11.5 16 4 13Z"/>${handle(5, 6.5)}${handle(12.5, 4)}${handle(16, 10.5)}${handle(11.5, 16)}${handle(4, 13)}`),
  zoomIn: svg('<circle cx="8.75" cy="8.75" r="5.25"/><path d="m12.5 12.5 4.25 4.25M8.75 6.5v4.5M6.5 8.75H11"/>'),
  zoomOut: svg('<circle cx="8.75" cy="8.75" r="5.25"/><path d="m12.5 12.5 4.25 4.25M6.5 8.75H11"/>'),
  fit: svg('<path d="M3.5 7.5v-4h4M12.5 3.5h4v4M16.5 12.5v4h-4M7.5 16.5h-4v-4"/><rect x="7" y="7" width="6" height="6" rx="1"/>'),
  picture: svg('<rect x="3" y="4" width="14" height="12" rx="1.5"/><path d="m3.5 14 4-4.5 3 3 2-2 4 3.5"/><circle cx="13" cy="7.5" r="1.25"/>'),
  duplicate: svg('<path d="M3.5 12 6 4l6 2.5L9.5 13Z"/><path d="m8.5 16 2.5-8 6 2.5-2.5 6.5Z" stroke-dasharray="2.2 1.6"/>'),
  mirror: svg('<path d="M10 2.5v15" stroke-dasharray="1.6 1.9"/><path d="M7.5 5.5 3 9l2 6h2.5Z"/><path d="m12.5 5.5 4.5 3.5-2 6h-2.5Z" stroke-dasharray="2 1.6"/>'),
  flipHorizontal: svg('<path d="M10 2.5v15" stroke-dasharray="1.6 1.9"/><path d="M7.5 5 3 15h4.5Z"/><path d="m12.5 5 4.5 10h-4.5Z" fill="currentColor" fill-opacity=".25"/>'),
  flipVertical: svg('<path d="M2.5 10h15" stroke-dasharray="1.6 1.9"/><path d="M5 7.5 15 3v4.5Z"/><path d="m5 12.5 10 4.5v-4.5Z" fill="currentColor" fill-opacity=".25"/>'),
  rotateLeft: svg('<rect x="8.5" y="8.5" width="8" height="8" rx="1"/><path d="M4 11a7 7 0 0 1 7-7.25"/><path d="M2 8.75 4 11.25l2.25-2"/>'),
  rotateRight: svg('<rect x="3.5" y="8.5" width="8" height="8" rx="1"/><path d="M16 11a7 7 0 0 0-7-7.25"/><path d="M18 8.75 16 11.25l-2.25-2"/>'),
  remove: svg('<path d="M3.5 5.5h13M8 5.5V3.75h4V5.5M5 5.5l.75 10.75h8.5L15 5.5M8.5 8.5v5M11.5 8.5v5"/>'),
};
