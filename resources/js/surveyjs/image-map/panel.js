/**
 * The Image map's place in the Creator: a category of the question's settings in the side panel, as the survey's Theme
 * is (theme-category.js), with its own icon in the panel's tab strip. The category holds one property drawn by the
 * hotspot editor (editor.js) instead of a field, so selecting an Image map shows its picture, tools and parts beside the
 * other settings. Every change lands in the question as it's made, so there's nothing to apply: the builder's undo takes
 * it back. On a small screen it only shows the parts.
 *   const imageMap = surveyjs.addImageMapCategory({ upload: async (file) => url });
 *   imageMap.open(creator, question);   // selects the question with the category showing
 */
import { Serializer, SvgRegistry, addIconsToThemeSet } from "survey-core";
import { PropertyGridEditorCollection, defaultPropertyGridDefinition, editorLocalization } from "survey-creator-core";
import { mountImageMapEditor } from "./editor.js";
import { imageMapIcon } from "./index.js";
import { t } from "../translate.js";

const CATEGORY = "imagemap";
const PROPERTY = "imageMapEditor";
const EDITOR = "surveyrimagemap";

/** A screen too small to draw on: the editor only shows the parts there (the stylesheet's breakpoint). */
const SMALL_SCREEN = "(max-width: 760px)";

/**
 * addImageMapCategory
 *
 * Adds the category and its editor; call it before the Creator is created. It registers the strip's icon (the Creator
 * looks up "pg-<category>-24x24") and the tab's name. The Creator only knows its own categories' icons, so the
 * category names its icon (and its place, after General) in the property grid's definition; the property is listed
 * there too, as one the definition doesn't name makes its tab first, without the icon. The property is never written
 * into the form: it only gives the editor its place in the settings. There's an editor per box the property grid
 * draws; a box it leaves (another question, another tab) has its editor torn down.
 */
export function addImageMapCategory({ upload }) {
  const icons = { [`pg-${CATEGORY}-24x24`]: imageMapIcon };
  addIconsToThemeSet("v1", icons);
  addIconsToThemeSet("v2", icons);
  SvgRegistry.registerIcons(icons);
  editorLocalization.getLocale("").pe.tabs[CATEGORY] = t("Image map");

  const classes = defaultPropertyGridDefinition.classes;
  classes.hotspot = {
    ...(classes.hotspot || {}),
    properties: [{ name: PROPERTY, tab: CATEGORY }],
    tabs: [{ name: CATEGORY, index: 1, iconName: `icon-pg-${CATEGORY}-24x24` }],
  };

  if (!Serializer.findProperty("hotspot", PROPERTY)) {
    Serializer.addProperty("hotspot", {
      name: PROPERTY,
      type: EDITOR,
      category: CATEGORY,
      categoryIndex: 0,
      visibleIndex: 0,
      isSerializable: false,
      displayName: t("Image map"),
    });
  }

  const editors = new Map();
  const watched = new WeakSet();
  const viewOnly = () => window.matchMedia(SMALL_SCREEN).matches;

  /**
   * Mounts the editor in each of the container's boxes that has none yet, without the html question's own styles
   * (.sd-html button, span, div), which would dress the editor's buttons and text.
   */
  const mountIn = (container, question) => {
    editors.forEach((editor, box) => {
      if (!box.isConnected) {
        editor.destroy();
        editors.delete(box);
      }
    });
    container.querySelectorAll(".surveyr-imagemap-host").forEach((box) => {
      if (editors.has(box)) return;
      box.closest(".sd-html")?.classList.remove("sd-html");
      editors.set(box, mountImageMapEditor(box, question, { upload, viewOnly: viewOnly() }));
    });
  };

  /**
   * The property drawn as an html box holding the editor. The grid can draw the html again without telling (an empty
   * box in place of the editor), so it's mounted again.
   */
  PropertyGridEditorCollection.register({
    fit: (prop) => prop.type === EDITOR,
    getJSON: () => ({ type: "html", html: '<div class="surveyr-imagemap-host"></div>', titleLocation: "hidden" }),
    onAfterRenderQuestion: (question, prop, options) => {
      const container = options.htmlElement;
      if (!container) return;
      mountIn(container, question);
      if (!watched.has(container)) {
        watched.add(container);
        const isBox = (node) => node.nodeType === 1 && (node.matches(".surveyr-imagemap-host") || node.querySelector(".surveyr-imagemap-host"));
        new MutationObserver((records) => {
          if (records.some((record) => [...record.addedNodes].some(isBox))) mountIn(container, question);
        }).observe(container, { childList: true, subtree: true });
      }
    },
  });

  return {
    /**
     * Selects a question with its Image map category showing in the side panel: the strip's button for the category
     * is pressed, as if it were clicked, once the panel has been rebuilt for the question.
     */
    open(creator, question) {
      creator.selectElement(question, PROPERTY, false);
      const designer = creator.getPlugin("designer");
      const sidebar = creator.sidebar;
      sidebar.expandedManually = true;
      sidebar.collapsedManually = false;
      sidebar.expandSidebar();
      setTimeout(() => designer?.tabControlModel?.topToolbar?.actions?.find((item) => item.id === CATEGORY)?.action?.());
    },
  };
}
