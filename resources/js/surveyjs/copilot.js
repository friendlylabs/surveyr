/**
 * Copilot's place in the Creator, as legacy had it: a page of the Creator's side panel (beside the property grid), opened
 * by a button in the bottom group of the panel's tab strip. The page shows an element the page script owns (the chat,
 * pages/assistant.js), moved in while the page is open and parked while it isn't, so the conversation survives
 * switching pages. Call it before the Creator is rendered.
 *   const page = surveyjs.addCopilotPage(creator, { element, park, title: "Copilot", subtitle: "AI assistant", onOpen });
 *   page.open(); page.close(); page.isOpen();
 */
import { addIconsToThemeSet, SvgRegistry } from "survey-core";
import { MenuButton } from "survey-creator-core";
import * as UI from "survey-js-ui";

const PAGE_ID = "surveyr-copilot";

/** A sparkle, filled with no colour of its own like the Creator's icons, so it takes the strip's. */
const ICON = '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">'
  + '<path fill-rule="evenodd" d="M10 2.75a.75.75 0 0 1 .72.54l1.14 3.96a5.25 5.25 0 0 0 3.6 3.6l3.95 1.13a.75.75 0 0 1 0 1.44l-3.96 1.14a5.25 5.25 0 0 0-3.6 3.6l-1.13 3.95a.75.75 0 0 1-1.44 0l-1.14-3.96a5.25 5.25 0 0 0-3.6-3.6l-3.95-1.13a.75.75 0 0 1 0-1.44l3.96-1.14a5.25 5.25 0 0 0 3.6-3.6l1.13-3.95A.75.75 0 0 1 10 2.75Zm0 3.47-.42 1.45a6.75 6.75 0 0 1-4.63 4.63L3.5 12.72l1.45.42a6.75 6.75 0 0 1 4.63 4.63l.42 1.45.42-1.45a6.75 6.75 0 0 1 4.63-4.63l1.45-.42-1.45-.42a6.75 6.75 0 0 1-4.63-4.63L10 6.22Z"/>'
  + '<path d="M18.5 1.75a.5.5 0 0 1 .48.36l.37 1.3a1.75 1.75 0 0 0 1.2 1.2l1.3.37a.5.5 0 0 1 0 .96l-1.3.37a1.75 1.75 0 0 0-1.2 1.2l-.37 1.3a.5.5 0 0 1-.96 0l-.37-1.3a1.75 1.75 0 0 0-1.2-1.2l-1.3-.37a.5.5 0 0 1 0-.96l1.3-.37a1.75 1.75 0 0 0 1.2-1.2l.37-1.3a.5.5 0 0 1 .48-.36Z"/>'
  + "</svg>";

addIconsToThemeSet("v1", { "icon-surveyr-copilot": ICON });
addIconsToThemeSet("v2", { "icon-surveyr-copilot": ICON });
SvgRegistry.registerIcon?.("icon-surveyr-copilot", ICON);

/** The page's content: a host the page script's element is moved into while the page is open; never re-rendered. */
class CopilotPage extends UI.Component {
  shouldComponentUpdate() {
    return false;
  }
  componentDidMount() {
    this.host.appendChild(this.props.model.element);
    this.props.model.onOpen?.();
  }
  componentWillUnmount() {
    this.props.model.park.appendChild(this.props.model.element);
  }
  render() {
    return UI.createElement("div", { className: "surveyr-copilot-page", ref: (el) => (this.host = el) });
  }
}

UI.ReactElementFactory.Instance.registerElement("surveyr-copilot-page", (props) => UI.createElement(CopilotPage, props));

/** Adds the page and its button; returns its controls. */
export function addCopilotPage(creator, { element, park, title, subtitle, onOpen }) {
  const sidebar = creator.sidebar;
  const designer = creator.getPlugin("designer");
  let previous = null;

  const isOpen = () => sidebar.activePage === PAGE_ID;

  const setHeader = () => {
    sidebar.header.componentName = "svc-side-bar-header";
    sidebar.header.componentData = sidebar.header;
    sidebar.header.title = title;
    sidebar.header.subTitle = subtitle;
  };

  const open = () => {
    // opened by the user: where the panel floats over a narrow builder, the Creator folds it after each change unless
    // it was expanded by hand
    sidebar.expandedManually = true;
    sidebar.collapsedManually = false;
    sidebar.expandSidebar();
    if (!isOpen()) previous = sidebar.activePage;
    sidebar.activePage = PAGE_ID;
  };

  // back to the page it was opened from (the property grid, usually); `leaving` lets this one switch through
  let leaving = false;
  const close = (pageId) => {
    const target = pageId || previous;
    leaving = true;
    try {
      if (target && target !== PAGE_ID) designer.setActivePage(target);
      else designer.updateActivePage();
    } finally {
      leaving = false;
    }
  };

  const page = sidebar.addPage(PAGE_ID, "surveyr-copilot-page", { element, park, onOpen });
  page.caption = title;
  page.activateCallback = () => {
    setHeader();
    quietCategories();
    button.active = true;
  };
  page.deactivateCallback = () => {
    button.active = false;
  };

  const button = new MenuButton({
    id: "surveyr-copilot",
    tooltip: title,
    iconName: "icon-surveyr-copilot",
    iconSize: "auto",
    pressed: false,
    action: () => (button.active ? close() : open()),
  });

  // in the bottom group of the tab strip, first
  const bottom = designer.tabControlModel.bottomToolbar;
  bottom.setItems([button, ...bottom.actions]);

  // Copilot stays open until the user leaves it: the Creator moves the side panel back to the property grid on its own
  // (a selection, an edit Copilot applies, a theme change, the designer redrawn), and every one of those ends in
  // setActivePage, so only a page the user picked (close, through the strip's buttons) gets through while it's open
  const setActivePage = designer.setActivePage.bind(designer);
  designer.setActivePage = function (id) {
    if (isOpen() && id !== PAGE_ID && !leaving) return;
    setActivePage(id);
  };

  // switching the Creator's tab (Designer, Preview) resets the panel's header: Copilot, still open, keeps its own
  creator.onActiveTabChanged.add(() => {
    if (isOpen()) setHeader();
  });

  // the category buttons are rebuilt (and the header retitled) on each selection: Copilot keeps its header, and none of
  // them shows as the open one while Copilot is
  const quietCategories = () => designer.tabControlModel.topToolbar.actions.forEach((item) => (item.active = false));
  const updateActions = designer.updateTabControlActions.bind(designer);
  designer.updateTabControlActions = function () {
    updateActions();
    if (isOpen()) {
      setHeader();
      quietCategories();
    }
  };

  // a settings category picked in the strip is the user leaving Copilot: the Creator draws those buttons itself (after
  // this runs), so their click is caught on the strip and lets the switch through while it runs
  document.addEventListener("click", (e) => {
    if (!isOpen() || !e.target.closest?.(".svc-sidebar-tabs__top-container .svc-menu-action")) return;
    leaving = true;
    setTimeout(() => (leaving = false));
  }, true);

  return { open, close, isOpen };
}
