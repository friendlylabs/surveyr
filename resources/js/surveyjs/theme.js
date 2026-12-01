/**
 * Form themes: turns the builder's theme choices (forms.theme) into a SurveyJS theme, so the builder, the preview and
 * the public form all draw a form the same way. Bundled into both the form and creator entries; page scripts read
 * window.surveyjs.buildTheme / themeOptions.
 *   survey.applyTheme(surveyjs.buildTheme({ style: "brutalist", layout: "panels", palette: "ocean", mode: "light" }));
 * Choices: style (classic | brutalist | soft | minimal | editorial), layout (panels | panelless), palette (a key of PALETTES, or
 * "custom" with color: "#rrggbb"), mode (light | dark), font (a key of FONTS), backgroundColor ("#rrggbb", the page;
 * else the palette's), backgroundImage (a URL) with backgroundOpacity (0–100, how much of it shows) and
 * backgroundPlacement (cover | left | right: behind the form, or filling that half beside the questions), and the header:
 * headerView (basic | advanced); with advanced, headerWidth (survey | container), headerHeight (px, 0 fits it),
 * headerLogoX / headerTitleX (left | center | right), headerLogoY / headerTitleY (top | middle | bottom; the description
 * follows the title), headerBackground (none | accent | custom, with headerColor: "#rrggbb") and headerImage (a URL) with
 * headerImageOpacity (0–100).
 */

import { DefaultLight, DefaultDark, DefaultLightPanelless, DefaultDarkPanelless } from "survey-core/themes";
import "./theme.css";

/** Five stops each, darkest to lightest: ink, mid, accent, light, tint. */
export const PALETTES = {
  surveyr: { label: "Surveyr", ramp: ["#0e3b32", "#13705d", "#19b394", "#7fd8c3", "#e6f7f3"] },
  crimson: { label: "Crimson", ramp: ["#5a1418", "#9b1c20", "#d4262c", "#f6888c", "#fdeeee"] },
  ember: { label: "Ember", ramp: ["#5c2c1d", "#a3532a", "#e6852f", "#fdc07f", "#fff2e6"] },
  saffron: { label: "Saffron", ramp: ["#463718", "#7a5d26", "#c99a17", "#f7e48a", "#fdf8e1"] },
  lagoon: { label: "Lagoon", ramp: ["#24464a", "#3d7e81", "#36a29c", "#a9dfe4", "#eef8fa"] },
  ocean: { label: "Ocean", ramp: ["#233a54", "#2f5f92", "#3d88c8", "#9ccaf0", "#e7f1fb"] },
  violet: { label: "Violet", ramp: ["#382160", "#5d3f9c", "#7f5fb4", "#c7aed6", "#f5e9f2"] },
  berry: { label: "Berry", ramp: ["#4a1028", "#99194c", "#d2335f", "#f6a6bf", "#fde9f1"] },
  slate: { label: "Slate", ramp: ["#1f2633", "#465264", "#5c6879", "#b9c0cc", "#f2f3f7"] },
};

/** The form's shape: corner radius, border weight, hard offset shadows, underline-only fields. */
export const STYLES = {
  classic: { label: "Classic", radius: 8, border: 1 },
  brutalist: { label: "Brutalist", radius: 0, border: 2, hard: true },
  soft: { label: "Soft", radius: 16, border: 0 },
  minimal: { label: "Minimal", radius: 0, border: 0, underline: true },
  // large serif questions, one to a screen in the survey's own settings, on clear fields with a solid 2px edge; its
  // typography, question count and Enter hint are drawn by theme.css on forms decorateSurvey marks
  editorial: { label: "Editorial", radius: 4, border: 2, solid: true, clear: true, flat: true },
};

/** Font stacks; none loads anything from another site. */
export const FONTS = {
  default: { label: "Nunito Sans", stack: '"Nunito Sans", ui-sans-serif, system-ui, sans-serif' },
  system: { label: "System", stack: 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif' },
  serif: { label: "Serif", stack: 'Georgia, Cambria, "Times New Roman", serif' },
  mono: { label: "Mono", stack: 'ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace' },
};

export const DEFAULTS = { style: "classic", layout: "panels", palette: "surveyr", mode: "light", font: "default" };

/** The advanced header's choices, as SurveyJS lays it out by default (logo top left, title bottom left). */
export const HEADER_DEFAULTS = { headerWidth: "survey", headerHeight: 0, headerLogoX: "left", headerLogoY: "top", headerTitleX: "left", headerTitleY: "bottom", headerBackground: "none" };

const POSITIONS_X = ["left", "center", "right"];
const POSITIONS_Y = ["top", "middle", "bottom"];
const HEADER_MAX_HEIGHT = 1000;

/** Where a background image goes: behind the whole form, or filling the left or right half beside the questions. */
const PLACEMENTS = ["cover", "left", "right"];

/** How tall a side image is as a band above the questions, once the form is too narrow for two halves (theme.css). */
const IMAGE_BAND = "240px";

const HEX = /^#[0-9a-f]{6}$/i;

/** "#rrggbb" → [r, g, b]. */
function rgb(hex) {
  return [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
}

/** A colour with an alpha, as SurveyJS writes them. */
function rgba(hex, alpha) {
  const [r, g, b] = rgb(hex);
  return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

/** [h, s, l] (0–360, 0–1, 0–1) → "#rrggbb". */
function fromHsl(h, s, l) {
  const k = (n) => (n + h / 30) % 12;
  const a = s * Math.min(l, 1 - l);
  const f = (n) => l - a * Math.max(-1, Math.min(k(n) - 3, Math.min(9 - k(n), 1)));
  return "#" + [f(0), f(8), f(4)].map((x) => Math.round(x * 255).toString(16).padStart(2, "0")).join("");
}

/** "#rrggbb" → [h, s, l]. */
function toHsl(hex) {
  const [r, g, b] = rgb(hex).map((x) => x / 255);
  const max = Math.max(r, g, b);
  const min = Math.min(r, g, b);
  const l = (max + min) / 2;
  if (max === min) return [0, 0, l];
  const d = max - min;
  const s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
  const h = max === r ? (g - b) / d + (g < b ? 6 : 0) : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
  return [h * 60, s, l];
}

/** A five-stop ramp around one brand colour, which stays the accent. */
export function rampFrom(hex) {
  const [h, s] = toHsl(hex);
  return [fromHsl(h, s * 0.55, 0.16), fromHsl(h, s * 0.6, 0.32), hex.toLowerCase(), fromHsl(h, s * 0.75, 0.78), fromHsl(h, s * 0.6, 0.96)];
}

/** The choices, each one known (unknown or missing ones fall back to the defaults). */
export function normalise(choices = {}) {
  const pick = (key, table) => (Object.hasOwn(table, choices?.[key]) ? choices[key] : DEFAULTS[key]);
  const custom = choices?.palette === "custom" && HEX.test(choices?.color || "");
  const image = typeof choices?.backgroundImage === "string" && choices.backgroundImage ? choices.backgroundImage : null;
  return {
    style: pick("style", STYLES),
    layout: ["panels", "panelless"].includes(choices?.layout) ? choices.layout : DEFAULTS.layout,
    palette: custom ? "custom" : pick("palette", PALETTES),
    color: custom ? choices.color.toLowerCase() : null,
    mode: choices?.mode === "dark" ? "dark" : "light",
    font: pick("font", FONTS),
    backgroundImage: image,
    backgroundOpacity: image ? percent(choices?.backgroundOpacity, 100) : null,
    backgroundPlacement: image ? (PLACEMENTS.includes(choices?.backgroundPlacement) ? choices.backgroundPlacement : "cover") : null,
    backgroundColor: HEX.test(choices?.backgroundColor || "") ? choices.backgroundColor.toLowerCase() : null,
    ...normaliseHeader(choices),
  };
}

/** A whole percentage from 0 to 100, or `fallback` when it isn't a number. */
function percent(value, fallback) {
  const number = Math.round(Number(value));
  return value === null || value === "" || Number.isNaN(number) ? fallback : Math.min(100, Math.max(0, number));
}

/** The header choices, each one known; the arrangement keys only with the advanced header (else null). */
function normaliseHeader(choices = {}) {
  const advanced = choices?.headerView === "advanced";
  const one = (key, list) => (advanced ? (list.includes(choices?.[key]) ? choices[key] : HEADER_DEFAULTS[key]) : null);
  const height = Math.round(Number(choices?.headerHeight));
  const background = one("headerBackground", ["none", "accent", "custom"]);
  const custom = background === "custom" && HEX.test(choices?.headerColor || "");
  const headerImage = advanced && typeof choices?.headerImage === "string" && choices.headerImage ? choices.headerImage : null;
  return {
    headerView: advanced ? "advanced" : "basic",
    headerWidth: one("headerWidth", ["survey", "container"]),
    headerHeight: advanced ? (height > 0 ? Math.min(height, HEADER_MAX_HEIGHT) : 0) : null,
    headerLogoX: one("headerLogoX", POSITIONS_X),
    headerLogoY: one("headerLogoY", POSITIONS_Y),
    headerTitleX: one("headerTitleX", POSITIONS_X),
    headerTitleY: one("headerTitleY", POSITIONS_Y),
    // a custom background without a usable colour falls back to none
    headerBackground: background === "custom" && !custom ? "none" : background,
    headerColor: custom ? choices.headerColor.toLowerCase() : null,
    headerImage,
    headerImageOpacity: headerImage ? percent(choices?.headerImageOpacity, 100) : null,
  };
}

/**
 * The advanced header as SurveyJS takes it: the layout (ITheme.header) and its background colour (a CSS variable).
 * The description sits with the title. Null for the basic header.
 */
function headerTheme(c) {
  if (c.headerView !== "advanced") return null;
  const header = {
    inheritWidthFrom: c.headerWidth,
    height: c.headerHeight,
    logoPositionX: c.headerLogoX,
    logoPositionY: c.headerLogoY,
    titlePositionX: c.headerTitleX,
    titlePositionY: c.headerTitleY,
    descriptionPositionX: c.headerTitleX,
    descriptionPositionY: c.headerTitleY,
    textAreaWidth: 0,
    overlapEnabled: false,
  };
  if (c.headerImage) Object.assign(header, { backgroundImage: c.headerImage, backgroundImageFit: "cover", backgroundImageOpacity: c.headerImageOpacity / 100 });

  // SurveyJS reads "accent" from this exact value, and gives the header light text on it
  const backcolor = { none: "transparent", accent: "var(--sjs-primary-backcolor)", custom: c.headerColor }[c.headerBackground];
  return { header, backcolor };
}

/**
 * The colours every style takes from the palette and mode: the accent (buttons, selection, focus), the text, and the
 * page behind the question panels (clear in the panelless layout, so a host page shows through).
 */
function paletteVariables(c, ramp) {
  const [ink, mid, accent, light, tint] = ramp;
  const dark = c.mode === "dark";
  const primary = dark ? light : accent;
  const vars = {
    "--sjs-font-family": FONTS[c.font].stack,
    "--sjs-primary-backcolor": primary,
    "--sjs-primary-backcolor-light": rgba(primary, 0.1),
    "--sjs-primary-backcolor-dark": dark ? accent : mid,
    "--sjs-primary-forecolor": dark ? ink : "#ffffff",
    "--sjs-primary-forecolor-light": "rgba(255, 255, 255, 0.25)",
    "--sjs-special-green": primary,
    "--sjs-special-green-light": rgba(primary, 0.1),
  };
  // the page: the chosen colour (with either layout), else clear without panels, else the palette's tint
  if (c.backgroundColor) vars["--sjs-general-backcolor-dim"] = c.backgroundColor;
  else if (c.layout === "panelless") vars["--sjs-general-backcolor-dim"] = "transparent";
  else if (!dark) vars["--sjs-general-backcolor-dim"] = tint;
  return vars;
}

/** The SurveyJS theme (ITheme) for the choices. */
export function buildTheme(choices = {}) {
  const c = normalise(choices);
  const ramp = c.palette === "custom" ? rampFrom(c.color) : PALETTES[c.palette].ramp;
  const panelless = c.layout === "panelless";
  const cssVariables = c.style === "classic" ? classicVariables(c, ramp) : styledVariables(c, ramp);

  const theme = { themeName: `surveyr-${c.style}`, colorPalette: c.mode, isPanelless: panelless, cssVariables };

  // the basic header is SurveyJS's title band; the advanced one places the logo, title and description in a grid
  const advanced = headerTheme(c);
  theme.headerView = advanced ? "advanced" : "basic";
  if (advanced) {
    theme.header = advanced.header;
    cssVariables["--sjs-header-backcolor"] = advanced.backcolor;
  }

  if (c.backgroundImage) {
    Object.assign(theme, { backgroundImage: c.backgroundImage, backgroundImageFit: "cover", backgroundImageAttachment: "scroll", backgroundOpacity: c.backgroundOpacity / 100 });
    // a faded image fades into the theme's own page colour (light in light mode, dark in dark mode), never into
    // whatever is behind a panelless form
    if (panelless) cssVariables["--sjs-general-backcolor-dim"] = pageColour(c);
    // a side image fills one half and the questions sit in the other; when narrow it's a band across the top that
    // scrolls away, the questions under it (theme.css)
    if (c.backgroundPlacement !== "cover") {
      const left = c.backgroundPlacement === "left";
      Object.assign(cssVariables, {
        "--surveyr-image-width": "50%",
        "--surveyr-image-left": left ? "0%" : "50%",
        "--surveyr-content-left": left ? "50%" : "0px",
        "--surveyr-content-right": left ? "0px" : "50%",
        "--surveyr-image-band": IMAGE_BAND,
        "--surveyr-band-position": "relative",
        "--surveyr-band-pull": "0px",
        "--surveyr-band-min-height": "0px",
      });
    }
  }

  return theme;
}

/** Classic is SurveyJS's own Default theme (with or without panels, light or dark) in the palette's colours. */
function classicVariables(c, ramp) {
  const base = c.mode === "dark"
    ? (c.layout === "panelless" ? DefaultDarkPanelless : DefaultDark)
    : (c.layout === "panelless" ? DefaultLightPanelless : DefaultLight);

  // the Creator's preview look: rounder question panels and fields than the stock 4px
  return {
    ...base.cssVariables,
    "--sjs-corner-radius": "6px",
    "--sjs-questionpanel-cornerRadius": "12px",
    "--sjs-editorpanel-cornerRadius": "6px",
    ...paletteVariables(c, ramp),
  };
}

/**
 * Brutalist, Soft and Minimal: each question on its own panel (or, panelless, straight on the page) with the style's
 * corners, edges and shadows. Borders are drawn as inset shadows in SurveyJS.
 */
function styledVariables(c, ramp) {
  const style = STYLES[c.style];
  const [ink, mid, , , tint] = ramp;
  const dark = c.mode === "dark";
  const panelless = c.layout === "panelless";

  const fore = dark ? "#f2f3f5" : ink;
  const panel = dark ? "#20232a" : "#ffffff";
  // edges are a wash of the text colour, so they show on white, tinted and host-page backgrounds alike
  const edge = style.hard || style.solid ? fore : dark ? "rgba(255, 255, 255, 0.24)" : rgba(ink, 0.28);
  // a field needs a fill to be seen on a clear (panelless) form, whatever page it sits on, unless its edge is solid
  const fieldFill = style.underline || style.clear
    ? "transparent"
    : panelless ? (dark ? "rgba(255, 255, 255, 0.07)" : rgba(ink, 0.05))
      : dark ? "#2a2e37" : c.style === "soft" ? tint : "#ffffff";

  const fieldBorder = style.underline
    ? `inset 0px -2px 0px 0px ${edge}`
    : style.border ? `inset 0px 0px 0px ${style.border}px ${edge}` : `inset 0px 0px 0px 1px ${dark ? "rgba(255, 255, 255, 0.12)" : rgba(ink, 0.1)}`;
  const panelShadow = style.hard
    ? `0px 0px 0px 2px ${fore}, 4px 4px 0px 0px ${fore}`
    : c.style === "soft" ? `0px 8px 24px -10px ${dark ? "rgba(0, 0, 0, 0.6)" : "rgba(0, 0, 0, 0.2)"}` : "0px 0px 0px 0px transparent";

  return {
    "--sjs-corner-radius": `${style.radius}px`,
    "--sjs-base-unit": "8px",
    // stays solid: dropdown lists, pop-ups and menus are drawn on it
    "--sjs-general-backcolor": panel,
    "--sjs-general-backcolor-dark": dark ? "#2f343e" : rgba(ink, 0.05),
    "--sjs-general-backcolor-dim": dark ? "#16181d" : tint,
    "--sjs-general-backcolor-dim-light": fieldFill,
    "--sjs-general-backcolor-dim-dark": dark ? "#2f343e" : rgba(ink, 0.06),
    "--sjs-general-forecolor": fore,
    "--sjs-general-forecolor-light": dark ? "rgba(242, 243, 245, 0.6)" : rgba(mid, 0.85),
    "--sjs-general-dim-forecolor": fore,
    "--sjs-general-dim-forecolor-light": dark ? "rgba(242, 243, 245, 0.6)" : rgba(mid, 0.85),
    "--sjs-questionpanel-backcolor": panelless || style.flat ? "transparent" : panel,
    "--sjs-editorpanel-backcolor": fieldFill,
    "--sjs-editor-background": fieldFill,
    "--sjs-border-light": dark ? "rgba(255, 255, 255, 0.08)" : rgba(ink, 0.1),
    "--sjs-border-default": edge,
    "--sjs-border-inside": dark ? "rgba(255, 255, 255, 0.16)" : rgba(ink, 0.16),
    "--sjs-shadow-small": (panelless && !style.hard) || style.flat ? "0px 0px 0px 0px transparent" : panelShadow,
    "--sjs-shadow-small-reset": "0px 0px 0px 0px transparent",
    "--sjs-shadow-medium": style.hard ? `4px 4px 0px 0px ${fore}` : "0px 2px 6px 0px rgba(0, 0, 0, 0.1)",
    "--sjs-shadow-large": style.hard ? `6px 6px 0px 0px ${fore}` : "0px 8px 16px 0px rgba(0, 0, 0, 0.1)",
    "--sjs-shadow-inner": fieldBorder,
    "--sjs-shadow-inner-reset": "inset 0px 0px 0px 0px transparent",
    // radios, checkboxes and the yes / no switch keep a whole ring when the fields are only underlined (theme.css)
    ...(style.underline ? { "--surveyr-decorator-shadow": `inset 0px 0px 0px 1px ${edge}` } : {}),
    // square styles square the pill-shaped controls too: the yes / no switch, rating buttons, ranking items
    ...(style.radius === 0 ? { "--surveyr-control-radius": "0px" } : {}),
    // the editorial style's question titles (theme.css): a serif, whatever the body font
    ...(style.flat ? { "--surveyr-display-font": FONTS.serif.stack } : {}),
    ...paletteVariables(c, ramp),
  };
}

/**
 * The colour behind the form for the choices: the page colour of the same theme with panels. A panelless form shown on
 * a page of its own (not embedded) paints the page with it, so it never sits on a colour the theme didn't choose.
 */
export function pageColour(choices = {}) {
  return buildTheme({ ...normalise(choices), layout: "panels", backgroundImage: null, headerView: "basic" }).cssVariables["--sjs-general-backcolor-dim"];
}

/** Single-line answers in which Enter moves on (the editorial style); other fields keep Enter for themselves. */
const ENTER_FIELDS = 'input:not([type="checkbox"], [type="radio"], [type="file"], [type="button"], [type="submit"])';

/**
 * What a theme needs from a running survey beyond its variables; the runners (public form, preview page, the builder's
 * Preview tab) call it once. The root is marked with the style (surveyr-style-{style}: theme.css's editorial rules key
 * on it), each question carries its place among the visible ones (data-surveyr-count, "Question 2 / 4"), and in the
 * editorial style Enter in a single-line answer goes on (next page, or complete on the last), with a hint by the
 * button. `labels` holds the page's translated { question: "Question", enter: "or press Enter ↵" }.
 *   surveyjs.decorateSurvey(survey, config.theme, { question: pc.t("Question"), enter: pc.t("or press Enter ↵") });
 */
/**
 * Keeps --surveyr-viewport on the root at the height of what scrolls it (theme.css pins the background image that tall):
 * the nearest ancestor that is a scroll container (the Creator's preview, the preview page's own scroller), else the
 * window (the public form). Measured again as either resizes.
 */
function measureViewport(root) {
  if (root.dataset.surveyrViewport !== undefined) return;
  root.dataset.surveyrViewport = "";
  const wrapper = root.querySelector(".sd-root-modern__wrapper") || root;
  let scroller = wrapper.parentElement;
  while (scroller && scroller !== document.body && !/(auto|scroll|hidden)/.test(getComputedStyle(scroller).overflowY)) {
    scroller = scroller.parentElement;
  }
  const isWindow = !scroller || scroller === document.body;
  const update = () => root.style.setProperty("--surveyr-viewport", `${isWindow ? window.innerHeight : scroller.clientHeight}px`);
  update();
  if (isWindow) {
    window.addEventListener("resize", update);
  } else {
    new ResizeObserver(update).observe(scroller);
  }
}

export function decorateSurvey(survey, choices = {}, labels = {}) {
  const { style } = normalise(choices);
  const editorial = STYLES[style].flat === true;
  let root = null;

  survey.onAfterRenderSurvey.add((_, options) => {
    const el = options.htmlElement;
    root = el?.classList?.contains("sd-root-modern") ? el : el?.querySelector?.(".sd-root-modern") || el;
    if (!root?.classList) return;
    root.classList.forEach((name) => name.startsWith("surveyr-style-") && root.classList.remove(name));
    root.classList.add(`surveyr-style-${style}`);
    root.style.setProperty("--surveyr-enter-hint", JSON.stringify(labels.enter ?? "or press Enter ↵"));
    measureViewport(root);
    if (editorial && !root.dataset.surveyrEnter) {
      root.dataset.surveyrEnter = "";
      root.addEventListener("keydown", (event) => {
        if (event.key !== "Enter" || event.shiftKey || event.isComposing || !event.target.matches?.(ENTER_FIELDS)) return;
        // a dropdown's search box keeps Enter (it picks the highlighted choice)
        if (event.target.closest(".sd-dropdown, .sv-popup")) return;
        event.preventDefault();
        // SurveyJS takes a typed answer when its field loses focus, so it's committed before moving on
        event.target.blur();
        survey.performNext();
      });
    }
  });

  survey.onAfterRenderQuestion.add((_, { question, htmlElement }) => {
    const visible = survey.getAllQuestions(true).filter((q) => q.isVisible);
    const index = visible.indexOf(question);
    if (index >= 0) htmlElement.dataset.surveyrCount = `${labels.question ?? "Question"} ${index + 1} / ${visible.length}`;
  });
}

/** What the picker lists. */
export const themeOptions = { palettes: PALETTES, styles: STYLES, fonts: FONTS, defaults: DEFAULTS, headerDefaults: HEADER_DEFAULTS };
