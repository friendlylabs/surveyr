/**
 * The sheet tabs along the bottom of a workbook, as a spreadsheet has them: "+" adds a sheet, a tab opens its sheet,
 * a double-click on the open tab's name renames it in place (Enter keeps it, Escape puts it back), and the open
 * tab's arrow opens its menu (Rename, Delete, which asks first). All of it goes through the workbook; nothing here
 * asks the server. The page's impact(action, sheet) says what a rename or delete would break (forms reading the sheet
 * by name), or null: a rename then asks first, and a delete's question says so.
 *
 *   createSheetTabs(element, book, { readOnly, strings, confirm, notify, impact });
 */

/** Texts, in English unless the page passes its own. */
export const TABS_STRINGS = {
  add: "Add sheet",
  sheets: "Sheets",
  options: "Options for :name",
  rename: "Rename",
  remove: "Delete",
  removeConfirm: "Delete :name?",
  removeText: "Its rows are deleted, and forms reading this sheet lose those choices. This can't be undone.",
  sheetName: "Sheet name",
  renameHint: "Double-click to rename",
  renameConfirm: "Rename :name?",
  renameButton: "Rename",
};

/** Replaces :name placeholders. */
function fill(text, values) {
  return Object.entries(values).reduce((out, [key, value]) => out.replaceAll(`:${key}`, value), text);
}

/** Text made safe for HTML. */
function escape(value) {
  return String(value ?? "").replace(/[&<>"']/g, (char) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[char]);
}

/**
 * Sheet tabs for a workbook, drawn into an element.
 *
 * @param {HTMLElement} element
 * @param {ReturnType<import("./workbook.js").createWorkbook>} book
 * @param {{
 *   readOnly?: boolean, strings?: object, notify?: (message: string) => void,
 *   confirm?: (title: string, text: string, button?: string) => Promise<boolean>,
 *   impact?: (action: "rename"|"delete", sheet: object) => string|null
 * }} options
 */
export function createSheetTabs(element, book, options = {}) {
  const text = { ...TABS_STRINGS, ...(options.strings || {}) };
  const readOnly = Boolean(options.readOnly);
  const notify = options.notify ?? (() => {});
  const confirmAsk = options.confirm ?? ((title) => Promise.resolve(window.confirm(title)));
  const impact = options.impact ?? (() => null);
  const menu = document.createElement("div");
  menu.className = "pc-spreadsheet-menu pc-spreadsheet-tabs-menu";
  menu.setAttribute("role", "menu");
  menu.hidden = true;
  document.body.append(menu);

  /** Draws the add button and the tabs. */
  function draw() {
    const open = book.active();
    element.innerHTML = `${readOnly
      ? '<span class="pc-spreadsheet-add" aria-hidden="true"></span>'
      : `<button type="button" class="pc-spreadsheet-add" data-tabs-add aria-label="${escape(text.add)}" title="${escape(text.add)}"><i class="fa-regular fa-plus" aria-hidden="true"></i></button>`}
      <div class="pc-spreadsheet-tabs" role="tablist" aria-label="${escape(text.sheets)}">${book.sheets().map((sheet) => sheet === open
        ? `<div class="pc-spreadsheet-tab" role="tab" aria-selected="true" aria-current="page" data-tab="${sheet.hash}">
            <span class="pc-spreadsheet-tab-name" data-tab-name${readOnly ? "" : ` title="${escape(text.renameHint)}"`}>${escape(sheet.name)}</span>
            ${readOnly ? "" : `<button type="button" class="pc-spreadsheet-tab-menu" data-tab-menu aria-haspopup="menu" aria-label="${escape(fill(text.options, { name: sheet.name }))}"><i class="fa-regular fa-chevron-up" aria-hidden="true"></i></button>`}
          </div>`
        : `<button type="button" class="pc-spreadsheet-tab" role="tab" aria-selected="false" data-tab="${sheet.hash}">${escape(sheet.name)}</button>`).join("")}</div>`;
    element.querySelector('[aria-current="page"]')?.scrollIntoView({ block: "nearest", inline: "nearest" });
  }

  /** Turns the open tab's name into a field. */
  function rename() {
    const name = element.querySelector("[data-tab-name]");
    const sheet = book.active();
    if (!name || !sheet || readOnly || name.querySelector("input")) return;
    const input = document.createElement("input");
    input.className = "pc-spreadsheet-tab-input";
    input.value = sheet.name;
    input.maxLength = 100;
    input.setAttribute("aria-label", text.sheetName);
    const size = () => {
      input.style.width = `${Math.max(input.value.length, 4) + 2}ch`;
    };
    size();
    name.textContent = "";
    name.append(input);
    input.focus();
    input.select();
    let done = false;
    const finish = () => {
      done = true;
      draw();
    };
    const save = async () => {
      const value = input.value;
      const breaks = value.trim() !== sheet.name ? impact("rename", sheet) : null;
      if (breaks) {
        // the question takes the focus, so the field goes; a refused rename leaves the name as it was
        done = true;
        draw();
        if (!(await confirmAsk(fill(text.renameConfirm, { name: sheet.name }), breaks, text.renameButton))) return;
        const result = book.renameSheet(sheet.hash, value);
        if (!result.ok && result.error) notify(result.error);
        return;
      }
      const result = book.renameSheet(sheet.hash, value);
      if (!result.ok) {
        input.setAttribute("aria-invalid", "true");
        if (result.error) notify(result.error);
        input.focus();
        return;
      }
      finish();
    };
    input.addEventListener("input", () => {
      size();
      input.removeAttribute("aria-invalid");
    });
    input.addEventListener("keydown", (event) => {
      if (event.key === "Enter") {
        event.preventDefault();
        save();
      } else if (event.key === "Escape") {
        event.preventDefault();
        finish();
      }
    });
    input.addEventListener("blur", () => {
      if (!done && input.isConnected) save();
      // a name refused on leaving the field is put back
      if (!done) finish();
    });
  }

  /** Deletes the open sheet, once confirmed. */
  async function remove() {
    const sheet = book.active();
    if (!sheet) return;
    if (!(await confirmAsk(fill(text.removeConfirm, { name: sheet.name }), impact("delete", sheet) ?? text.removeText))) return;
    const result = book.deleteSheet(sheet.hash);
    if (!result.ok && result.error) notify(result.error);
  }

  /** Opens the open tab's menu above its arrow. */
  function openMenu(anchor) {
    const many = book.sheets().length > 1;
    menu.innerHTML = `<button type="button" class="pc-spreadsheet-menu-item" role="menuitem" data-tabs-rename><i class="fa-regular fa-pen" aria-hidden="true"></i>${escape(text.rename)}</button>${many ? `<div class="pc-spreadsheet-menu-line" role="separator"></div><button type="button" class="pc-spreadsheet-menu-item is-danger" role="menuitem" data-tabs-remove><i class="fa-regular fa-trash-can" aria-hidden="true"></i>${escape(text.remove)}</button>` : ""}`;
    menu.hidden = false;
    const box = anchor.getBoundingClientRect();
    const rtl = getComputedStyle(element).direction === "rtl";
    menu.style.position = "fixed";
    menu.style.left = `${Math.max(8, rtl ? box.right - menu.offsetWidth : box.left)}px`;
    menu.style.top = `${Math.max(8, box.top - menu.offsetHeight - 8)}px`;
    menu.querySelector("button")?.focus();
  }

  function closeMenu() {
    menu.hidden = true;
  }

  element.addEventListener("click", (event) => {
    if (event.target.closest("[data-tabs-add]")) {
      const result = book.addSheet();
      if (!result.ok && result.error) notify(result.error);
      return;
    }
    const menuButton = event.target.closest("[data-tab-menu]");
    if (menuButton) {
      if (menu.hidden) openMenu(menuButton);
      else closeMenu();
      return;
    }
    const tab = event.target.closest("[data-tab]");
    if (tab && tab.getAttribute("aria-current") !== "page") book.activate(tab.dataset.tab);
  });
  element.addEventListener("dblclick", (event) => {
    if (event.target.closest("[data-tab-name]")) rename();
  });
  menu.addEventListener("click", (event) => {
    if (event.target.closest("[data-tabs-rename]")) {
      closeMenu();
      rename();
    } else if (event.target.closest("[data-tabs-remove]")) {
      closeMenu();
      remove();
    }
  });
  menu.addEventListener("keydown", (event) => {
    if (event.key === "Escape") closeMenu();
  });
  document.addEventListener("pointerdown", (event) => {
    if (!menu.hidden && !menu.contains(event.target) && !event.target.closest("[data-tab-menu]")) closeMenu();
  });

  const offs = [book.on("sheets", draw), book.on("active", draw)];
  draw();

  return {
    /** Draws the tabs again. */
    draw,

    /** Renames the open sheet in place. */
    rename,

    /** Removes the tabs and their listeners. */
    destroy() {
      offs.forEach((off) => off());
      menu.remove();
      element.innerHTML = "";
    },
  };
}
