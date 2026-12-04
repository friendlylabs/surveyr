/**
 * The report studio (app/reports/edit): selecting a section, chart or form (on the canvas, in the rail or the
 * inspector) shows its settings in the inspector and is remembered across the page's reloads (#section-… / #chart-…
 * after a change, else the last one picked); titles and text save as they're typed (inline posts, the save state in
 * the header), the text's live numbers listed under it as it changes; sections reorder by dragging them in the outline
 * or by their handle on the canvas; Attach chart opens the picker (a question adds its chart at once, More options the
 * form's full panel); the rail folds away (remembered), the inspector shows only while something is selected (a click
 * anywhere else lets the selection go); a visual switched on a chart's card is kept.
 */

/** Seconds' worth of quiet typing before a title or text is saved. */
const SAVE_DELAY = 700;

/**
 * Sets the studio up; does nothing outside it.
 *
 * @param {{ config: object, evaluate: () => void, remount: (scope: Element) => void, answers: () => object }} options
 * @returns {{ visualChanged: (name: string, visual: string) => void } | null}
 */
export function studio({ config, evaluate, remount, answers }) {
  const root = document.querySelector("[data-studio]");
  if (!root) return null;

  const token = document.querySelector('meta[name="csrf-token"]')?.content;
  const storeKey = `pc-report-studio:${location.pathname}`;

  /** Posts JSON; resolves to the response's body, throws on failure. */
  async function post(url, body, options = {}) {
    const response = await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json", "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": token },
      body: JSON.stringify(body),
      ...options,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.success === false) throw Object.assign(new Error(data.message || response.statusText), { data });
    return data;
  }

  /**
   * Brings the studio up to date after a change, without leaving the page: the editor is fetched again and its panes
   * (rail, canvas, inspector), its config and the header's counts and state swapped in, the canvas kept where it was
   * scrolled and the change's section or chart (#section-… / #chart-… on the redirect) selected. A change to the
   * report's forms touches the panels outside the panes too, so it loads the page again instead.
   */
  async function follow(data, { full = false } = {}) {
    const target = new URL(data.redirect || location.href, location.href);
    if (full || target.pathname !== location.pathname) {
      window.pcPageLoader?.show();
      location.href = target.href;
      if (target.pathname === location.pathname) location.reload();
      return;
    }
    try {
      const html = await fetch(target.pathname, { headers: { Accept: "text/html" } }).then((response) => {
        if (!response.ok) throw new Error(response.statusText);
        return response.text();
      });
      const page = new DOMParser().parseFromString(html, "text/html");
      const fresh = page.querySelector("[data-studio]");
      if (!fresh) throw new Error("no studio");
      const canvasTop = root.querySelector("[data-studio-canvas]")?.scrollTop ?? 0;
      root.replaceChildren(...fresh.children);
      root.querySelector("[data-studio-canvas]").scrollTop = canvasTop;
      document.getElementById("reportConfig").textContent = page.getElementById("reportConfig").textContent;
      const subtitle = page.querySelector(".pc-page-subtitle");
      if (subtitle) document.querySelector(".pc-page-subtitle")?.replaceWith(subtitle);
      const freshPublish = page.querySelector("[data-studio-publish]");
      if (freshPublish) setChanged(!freshPublish.disabled);
      const freshStatus = page.querySelector("[data-studio-status]");
      if (status && freshStatus) {
        status.dataset.idle = freshStatus.dataset.idle;
        statusText.textContent = freshStatus.dataset.idle;
      }
      history.replaceState(history.state, "", target.pathname);
      setUpFields();
      remount(root);
      const [key] = initialSelection(target.hash.slice(1));
      select(key, { scroll: !!target.hash });
      // a new, untitled section is ready to be named
      const title = root.querySelector(`[data-studio-item="${CSS.escape(key)}"] [data-studio-section-title]`);
      if (title && !title.value) title.focus({ preventScroll: true });
    } catch {
      // whatever went wrong, the page loaded again shows the change
      window.pcPageLoader?.show();
      location.href = target.href;
      location.reload();
    }
  }

  // Publish publishes in place: the editor stays, its header comes to rest
  document.getElementById("publishReport")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    event.stopImmediatePropagation();
    if (!publishButton || publishButton.disabled) return;
    // a section with no title, text or charts isn't published: the editor fills it in or removes it first
    const blank = [...root.querySelectorAll(".pc-studio-canvas [data-studio-item^='section:']")].findIndex((section) =>
      !section.querySelector("[data-studio-section-title]")?.value.trim()
      && !section.querySelector("textarea[name='body']")?.value.trim()
      && !section.querySelector("[data-viz-card]"));
    if (blank !== -1) {
      const section = root.querySelectorAll(".pc-studio-canvas [data-studio-item^='section:']")[blank];
      select(section.dataset.studioItem, { scroll: true });
      await window.pcDialog?.alert({
        title: config.strings.blankTitle,
        text: pc.t(config.strings.blankText, { number: blank + 1 }),
        icon: "warning",
        confirmButtonText: config.strings.blankOk,
      });
      section.querySelector("[data-studio-section-title]")?.focus({ preventScroll: true });
      return;
    }
    publishButton.disabled = true;
    try {
      await Promise.allSettled([...creating.values()]);
      await flush();
      const data = await post(event.target.action, { answers: JSON.stringify(answers()), inline: 1 });
      root.dataset.published = "1";
      setChanged(false);
      if (data.message) window.toast?.success({ message: data.message });
    } catch (error) {
      publishButton.disabled = false;
      window.toast?.error({ message: error.message });
    }
  });

  // the studio's own forms (sections, charts) change it in place; those about the report's forms load the page again
  document.addEventListener("submit", (event) => {
    const form = event.target;
    const inStudio = root.contains(form) || form.closest("[data-studio-panel]");
    if (!inStudio || !form.matches('[onsubmit*="submitForm"]')) return;
    event.stopPropagation();
    if (form.matches("[data-studio-add-section]")) {
      event.preventDefault();
      addSection(form);
      return;
    }
    const full = /\/forms(\/|$)/.test(new URL(form.action, location.href).pathname);
    flush();
    window.submitForm(event, (data) => {
      if (!data.success) {
        window.toast?.error({ message: data.message || pc.t("An unknown error occurred.") });
        return;
      }
      if (data.message) window.toast?.success({ message: data.message });
      follow(data, { full });
    });
  }, true);

  // --- selection ---------------------------------------------------------------------------------------------------

  /** The inspector (swapped in with the panes, so looked up each time). */
  const inspectorEl = () => root.querySelector(".pc-studio-inspector");

  /** Selects "section:id", "chart:id" or "form:hash": marked wherever it shows, its settings in the inspector. */
  function select(key, { scroll = false } = {}) {
    const inspector = inspectorEl();
    const block = inspector?.querySelector(`[data-studio-inspect="${CSS.escape(key)}"]`);
    if (!block) return;
    // nothing selected: the inspector folds away
    root.classList.toggle("pc-studio-idle", key === "none");
    inspector.querySelectorAll("[data-studio-inspect]").forEach((other) => (other.hidden = other !== block));
    root.querySelectorAll(".is-selected").forEach((item) => item.classList.remove("is-selected"));
    root.querySelectorAll("[aria-current]").forEach((row) => row.removeAttribute("aria-current"));
    root.querySelectorAll(`[data-studio-item="${CSS.escape(key)}"]`).forEach((item) => item.classList.add("is-selected"));
    root.querySelectorAll(`[data-studio-select="${CSS.escape(key)}"]`).forEach((row) => row.setAttribute("aria-current", "true"));
    // a chart's section stays marked in the outline
    if (key.startsWith("chart:")) {
      const section = root.querySelector(`[data-studio-item="${CSS.escape(key)}"]`)?.closest("[data-studio-item^='section:']");
      if (section) root.querySelectorAll(`.pc-studio-rail [data-studio-select="${CSS.escape(section.dataset.studioItem)}"]`).forEach((row) => row.setAttribute("aria-current", "true"));
    }
    if (scroll) {
      // the canvas alone scrolls (scrollIntoView would move the page around it too)
      const item = root.querySelector(`[data-studio-item="${CSS.escape(key)}"]`);
      const canvas = root.querySelector("[data-studio-canvas]");
      if (item && canvas) canvas.scrollTo({ top: canvas.scrollTop + item.getBoundingClientRect().top - canvas.getBoundingClientRect().top - 16, behavior: "smooth" });
    }
    try { sessionStorage.setItem(storeKey, key); } catch {}
  }

  // a click anywhere outside what's selected (and outside the panels and menus it opens) lets it go
  document.addEventListener("click", (event) => {
    if (!event.target.isConnected) return;
    const keep = "[data-studio-item], [data-studio-select], .pc-studio-inspector, .pc-offcanvas, .pc-modal, .pc-dropdown, .pc-dialog, .pc-toast-viewport, [data-studio-toggle], [data-studio-attach]";
    if (!event.target.closest(keep)) select("none");
  });

  root.addEventListener("click", (event) => {
    const picker = event.target.closest("[data-studio-select]");
    if (picker) {
      select(picker.dataset.studioSelect, { scroll: !!picker.closest(".pc-studio-rail, .pc-studio-inspector") });
      return;
    }
    // a click on the canvas selects the chart or section it's in
    const item = event.target.closest("[data-studio-item]");
    if (item && !event.target.closest(".pc-dropdown-menu")) select(item.dataset.studioItem);
  });
  // typing in a section selects it too
  root.addEventListener("focusin", (event) => {
    const section = event.target.closest(".pc-studio-canvas [data-studio-item^='section:']");
    if (section && !event.target.closest("[data-viz-card]")) select(section.dataset.studioItem);
  });

  /** What to select on arrival: the change just made (#section-… / #chart-…), else the last one picked, else nothing. */
  function initialSelection(hash = location.hash.slice(1)) {
    if (hash.startsWith("section-")) return [`section:${hash.slice(8)}`, true];
    if (hash.startsWith("chart-")) return [`chart:${hash.slice(6)}`, true];
    let stored = null;
    try { stored = sessionStorage.getItem(storeKey); } catch {}
    if (stored && inspectorEl()?.querySelector(`[data-studio-inspect="${CSS.escape(stored)}"]`)) return [stored, false];
    return ["none", false];
  }

  // --- saving as it's typed ------------------------------------------------------------------------------------------

  const status = document.querySelector("[data-studio-status]");
  const statusText = status?.querySelector("[data-studio-status-text]");
  const publishButton = document.querySelector("[data-studio-publish]");
  const timers = new Map();
  let saving = 0;

  const discardForm = document.querySelector("[data-studio-discard]");
  const previewLink = document.querySelector("[data-studio-preview]");

  /**
   * The header follows the draft: with changes readers don't see, Publish lights up (primary), Discard shows (once the
   * report has been published) and the play button previews the draft; with none, Publish rests (disabled), Discard
   * goes and the play button opens the report itself in a new tab.
   */
  function setChanged(changed) {
    if (publishButton) {
      publishButton.disabled = !changed;
      publishButton.classList.toggle("pc-btn-primary", changed);
      publishButton.classList.toggle("pc-btn-secondary", !changed);
    }
    if (discardForm) discardForm.hidden = !(changed && root.dataset.published === "1");
    if (previewLink) {
      previewLink.href = changed ? previewLink.dataset.previewUrl : previewLink.dataset.reportUrl;
      const label = changed ? previewLink.dataset.previewLabel : previewLink.dataset.reportLabel;
      previewLink.setAttribute("aria-label", label);
      previewLink.dataset.pcTooltip = label;
      if (changed) {
        previewLink.removeAttribute("target");
        previewLink.removeAttribute("rel");
      } else {
        previewLink.target = "_blank";
        previewLink.rel = "noopener";
      }
    }
  }

  /** The draft now differs from what's published. */
  const markUnpublished = () => setChanged(true);

  let failing = false;

  /** A save's state: there's no indicator (Publish shows whether there are changes); a failure is toasted, once. */
  function showStatus(state) {
    if (state === "failed" && !failing) window.toast?.error({ message: config.strings.notSaved });
    failing = state === "failed";
    if (!status) return;
    statusText.textContent = status.dataset[state];
    status.classList.toggle("text-pc-danger", state === "failed");
    status.querySelector("i").className = `fa-regular fa-${state === "saving" ? "arrows-rotate fa-spin" : state === "failed" ? "cloud-exclamation" : "cloud-check"}`;
  }

  /** Saves one field now. */
  async function save(field) {
    clearTimeout(timers.get(field));
    timers.delete(field);
    // a section taken out again (its save failed) has nothing left to save
    if (!field.isConnected) return;
    saving++;
    showStatus("saving");
    try {
      // a section drawn a moment ago is saved first
      await creating.get(field.closest("[data-studio-item]")?.dataset.studioItem);
      await post(field.dataset.studioAutosave, { [field.name]: field.value, inline: 1 }, { keepalive: true });
      field.dataset.saved = field.value;
      markUnpublished();
      if (!--saving) showStatus("saved");
    } catch {
      saving--;
      showStatus("failed");
      // tried again shortly
      timers.set(field, setTimeout(() => save(field), SAVE_DELAY * 4));
    }
  }

  /** Saves every field still waiting (before publishing or leaving). */
  const flush = () => Promise.allSettled([...timers.keys()].map((field) => save(field)));

  /** Marks the fields' saved values and sizes the text boxes (on arrival, and after the panes are swapped in). */
  function setUpFields() {
    root.querySelectorAll("[data-studio-autosave]").forEach((field) => (field.dataset.saved = field.value));
    }

  root.addEventListener("input", (event) => {
    const field = event.target.closest("[data-studio-autosave]");
    if (!field) return;
    if (field.hasAttribute("data-studio-grow")) grow(field);
    if (field.matches("[data-studio-section-title]")) renameInOutline(field);
    if (field.name === "body") listAsked(field);
    clearTimeout(timers.get(field));
    timers.set(field, setTimeout(() => save(field), SAVE_DELAY));
  });
  root.addEventListener("focusout", (event) => {
    const field = event.target.closest("[data-studio-autosave]");
    if (field && field.value !== field.dataset.saved) save(field);
  });
  // a title's Enter goes to its text
  root.addEventListener("keydown", (event) => {
    if (event.key !== "Enter" || !event.target.matches("[data-studio-section-title]")) return;
    event.preventDefault();
    event.target.closest("[data-studio-item]")?.querySelector("[data-rich-editor]")?.focus();
  });
  window.addEventListener("pagehide", flush);
  // Preview shows the draft: what's still being typed is saved first
  previewLink?.addEventListener("click", async (event) => {
    if (previewLink.target === "_blank" || (!timers.size && !creating.size)) return;
    event.preventDefault();
    const href = event.currentTarget.href;
    await Promise.allSettled([...creating.values()]);
    await flush();
    location.href = href;
  });

  /** Grows a text box to its text. */
  function grow(field) {
    field.style.height = "auto";
    field.style.height = `${field.scrollHeight + 2}px`;
  }
  root.querySelectorAll("[data-studio-grow]").forEach(grow);

  /** The outline's line for a section follows its title as it's typed. */
  function renameInOutline(field) {
    const line = root.querySelector(`[data-studio-outline-title="${CSS.escape(field.dataset.studioSectionTitle)}"]`);
    if (!line) return;
    const title = field.value.trim();
    line.textContent = title || field.placeholder;
    line.classList.toggle("italic", !title);
    line.classList.toggle("text-pc-muted", !title);
    const heading = root.querySelector(`[data-studio-inspect-title="${CSS.escape(field.dataset.studioSectionTitle)}"]`);
    if (heading) heading.textContent = title || field.placeholder;
  }

  /** The live numbers a text asks for, listed under it as it changes, then answered. */
  let rerun;
  function listAsked(field) {
    const box = field.parentElement.querySelector("[data-studio-asked]");
    if (!box) return;
    const asked = [...new Set(scan(field.value))];
    box.replaceChildren(...asked.map((query) => {
      const chip = document.createElement("span");
      chip.className = "pc-studio-chip";
      const code = document.createElement("code");
      code.className = "pc-mono";
      code.textContent = query;
      const value = document.createElement("span");
      value.className = "pc-report-query";
      value.dataset.reportQuery = query;
      value.textContent = "…";
      chip.append(code, value);
      return chip;
    }));
    box.hidden = !asked.length;
    clearTimeout(rerun);
    rerun = setTimeout(evaluate, 900);
  }

  // --- adding a section, at once ---------------------------------------------------------------------------------

  /** Sections drawn but not saved yet: their key and the save under way. */
  const creating = new Map();

  /** A new section id: 8 hex characters not used on the page. */
  function newId() {
    let id;
    do {
      id = [...crypto.getRandomValues(new Uint8Array(4))].map((byte) => byte.toString(16).padStart(2, "0")).join("");
    } while (root.querySelector(`[data-studio-item$=":${id}"]`));
    return id;
  }

  /** Numbers the sections in their order, on the canvas, in the outline and the inspector. */
  function renumber() {
    root.querySelectorAll(".pc-studio-canvas [data-studio-item^='section:']").forEach((section, index) => {
      const id = section.dataset.studioItem.slice(8);
      const places = [section, root.querySelector(`[data-studio-outline] [data-studio-sortable="${CSS.escape(id)}"]`), root.querySelector(`[data-studio-inspect="section:${CSS.escape(id)}"]`)];
      places.forEach((place) => place?.querySelectorAll("[data-studio-number]").forEach((number) => (number.textContent = index + 1)));
    });
  }

  /**
   * Draws a new, untitled section under the others at once (its card, outline line and inspector block, from the
   * page's template), selects it with its title ready for typing, and saves it behind; if that fails it's taken out
   * again and the reason toasted.
   */
  function addSection(form) {
    const template = document.querySelector("[data-studio-new-section]");
    if (!template) return;
    const id = newId();
    const parts = document.createElement("template");
    parts.innerHTML = template.innerHTML.replaceAll("__id__", id);
    const card = parts.content.querySelector(".pc-studio-section");
    const line = parts.content.querySelector("[data-studio-sortable]:not(.pc-studio-section)");
    const block = parts.content.querySelector("[data-studio-inspect]");
    form.before(card);
    root.querySelector("[data-studio-outline]")?.append(line);
    root.querySelector(".pc-studio-inspector .pc-studio-pane")?.append(block);
    root.querySelector("[data-studio-outline-empty]")?.setAttribute("hidden", "");
    renumber();
    setUpFields();
    select(`section:${id}`, { scroll: true });
    card.querySelector("[data-studio-section-title]")?.focus({ preventScroll: true });
    markUnpublished();

    saving++;
    showStatus("saving");
    const saved = post(form.action, { id, inline: 1 })
      .then(() => {
        if (!--saving) showStatus("saved");
      })
      .catch((error) => {
        saving--;
        showStatus("failed");
        [card, line, block].forEach((node) => node.remove());
        renumber();
        select("none");
        window.toast?.error({ message: error.message });
        throw error;
      })
      .finally(() => creating.delete(`section:${id}`));
    creating.set(`section:${id}`, saved);
  }

  // --- reordering ----------------------------------------------------------------------------------------------------

  /*
   * A section is dragged by its handle on the canvas or by its line in the outline. Nothing moves while it's dragged
   * (moving it would shift what's under the pointer): a line shows where it will go, worked out from the other
   * sections' middles; on the drop it moves there, in both lists, is numbered again and the order saved behind.
   */
  let dragged = null;
  let dropBefore = undefined;

  /** The sections of a list (the canvas, or the outline), in order. */
  const itemsOf = (list) => [...list.querySelectorAll(":scope > [data-studio-sortable]")];

  /** Clears the drop line. */
  const clearDrop = () => root.querySelectorAll(".is-drop-before, .is-drop-after").forEach((item) => item.classList.remove("is-drop-before", "is-drop-after"));

  root.addEventListener("dragstart", (event) => {
    const handle = event.target.closest("[data-studio-handle], [data-studio-outline] [data-studio-sortable]");
    if (!handle) return;
    dragged = handle.closest("[data-studio-sortable]");
    dropBefore = undefined;
    event.dataTransfer.effectAllowed = "move";
    event.dataTransfer.setData("text/plain", dragged.dataset.studioSortable);
    // the whole section shows as it's dragged by its handle
    if (handle.matches("[data-studio-handle]")) event.dataTransfer.setDragImage(dragged, 24, 24);
    requestAnimationFrame(() => dragged?.classList.add("is-dragging"));
  });

  root.addEventListener("dragover", (event) => {
    if (!dragged) return;
    const list = dragged.parentElement;
    const box = list.getBoundingClientRect();
    if (event.clientX < box.left || event.clientX > box.right) return;
    event.preventDefault();
    event.dataTransfer.dropEffect = "move";
    // the first other section whose middle is below the pointer goes after it; none, and it goes last
    const others = itemsOf(list).filter((item) => item !== dragged);
    const next = others.find((item) => {
      const rect = item.getBoundingClientRect();
      return event.clientY < rect.top + rect.height / 2;
    }) ?? null;
    if (next === dropBefore) return;
    dropBefore = next;
    clearDrop();
    if (next) next.classList.add("is-drop-before");
    else others.at(-1)?.classList.add("is-drop-after");
  });

  root.addEventListener("drop", (event) => {
    if (dragged) event.preventDefault();
  });

  root.addEventListener("dragend", () => {
    if (!dragged) return;
    const moved = dragged;
    const before = dropBefore;
    dragged = null;
    moved.classList.remove("is-dragging");
    clearDrop();
    if (before === undefined) return;

    const id = moved.dataset.studioSortable;
    const target = before?.dataset.studioSortable ?? null;
    const startOrder = itemsOf(moved.parentElement).map((item) => item.dataset.studioSortable).join();
    // the same move in both lists: the canvas and the outline
    [root.querySelector("[data-studio-canvas] [data-report]"), root.querySelector("[data-studio-outline]")].forEach((list) => {
      if (!list) return;
      const items = itemsOf(list);
      const item = items.find((other) => other.dataset.studioSortable === id);
      const anchor = target ? items.find((other) => other.dataset.studioSortable === target) : null;
      if (!item) return;
      if (anchor) list.insertBefore(item, anchor);
      else items.at(-1).after(item);
    });
    const order = itemsOf(moved.parentElement).map((item) => item.dataset.studioSortable);
    if (order.join() === startOrder) return;
    renumber();
    select(`section:${id}`);
    markUnpublished();
    saving++;
    showStatus("saving");
    post(root.dataset.orderUrl, { sections: order, selected: id, inline: 1 })
      .then(() => {
        if (!--saving) showStatus("saved");
      })
      .catch((error) => {
        saving--;
        window.toast?.error({ message: error.message });
        // the page as saved
        follow({ redirect: location.pathname });
      });
  });

  // --- attaching charts ----------------------------------------------------------------------------------------------

  const picker = document.getElementById("attachPicker");
  let attachTo = null;

  document.addEventListener("click", async (event) => {
    const attach = event.target.closest("[data-studio-attach]");
    if (attach) {
      attachTo = attach.dataset.studioAttach;
      const search = picker?.querySelector("[data-studio-pick-search]");
      if (search) {
        search.value = "";
        filterPicks("");
      }
      window.pcOffcanvas?.open("attachPicker");
      setTimeout(() => search?.focus(), 200);
      return;
    }
    const more = event.target.closest("[data-studio-pick-more]");
    if (more && attachTo) {
      const panel = document.getElementById(more.dataset.studioPickMore);
      panel.querySelector("form").action = attachTo;
      window.pcOffcanvas?.close?.("attachPicker");
      window.pcOffcanvas?.open(panel.id);
      return;
    }
    const pick = event.target.closest("[data-studio-pick]");
    if (pick && attachTo) {
      pick.disabled = true;
      flush();
      try {
        follow(await post(attachTo, { form: pick.dataset.form, kind: "question", question: pick.dataset.question }));
      } catch (error) {
        pick.disabled = false;
        window.toast?.error({ message: error.message });
      }
    }
  });

  /** Shows the picker's questions matching the search (every word, in its title or name). */
  function filterPicks(text) {
    const words = text.toLowerCase().split(/\s+/).filter(Boolean);
    let shown = 0;
    picker?.querySelectorAll("[data-studio-pick-group]").forEach((group) => {
      let inGroup = 0;
      group.querySelectorAll("[data-studio-pick-item]").forEach((item) => {
        const match = words.every((word) => item.dataset.studioPickItem.includes(word));
        item.hidden = !match;
        inGroup += match ? 1 : 0;
      });
      group.hidden = !inGroup && words.length > 0;
      shown += inGroup;
    });
    const none = picker?.querySelector("[data-studio-pick-none]");
    if (none) none.hidden = shown > 0 || !words.length;
  }
  picker?.querySelector("[data-studio-pick-search]")?.addEventListener("input", (event) => filterPicks(event.target.value));

  // --- the visual switched on a card is kept ----------------------------------------------------------------------

  /** Saves the visual a card was switched to (reports/index.js calls it). */
  function visualChanged(name, visual) {
    const card = root.querySelector(`[data-viz-card="${CSS.escape(name)}"][data-visual-url]`);
    if (!card) return;
    post(card.dataset.visualUrl, { visual })
      .then(() => {
        markUnpublished();
        showStatus("saved");
      })
      .catch(() => {});
  }

  // --- panes -----------------------------------------------------------------------------------------------------

  const paneKey = "pc-report-studio-panes";
  function setPane(pane, on) {
    root.classList.toggle(`pc-studio-no-${pane}`, !on);
    document.querySelectorAll(`[data-studio-toggle="${pane}"]`).forEach((button) => button.setAttribute("aria-pressed", on ? "true" : "false"));
  }
  let panes = {};
  try { panes = JSON.parse(localStorage.getItem(paneKey) || "{}"); } catch {}
  // only the rail folds by hand; the inspector opens and closes with the selection
  delete panes.inspector;
  Object.entries(panes).forEach(([pane, on]) => setPane(pane, on));
  document.addEventListener("click", (event) => {
    const toggle = event.target.closest("[data-studio-toggle]");
    if (!toggle) return;
    const pane = toggle.dataset.studioToggle;
    const on = toggle.getAttribute("aria-pressed") !== "true";
    setPane(pane, on);
    panes[pane] = on;
    try { localStorage.setItem(paneKey, JSON.stringify(panes)); } catch {}
  });

  setUpFields();
  const [key, scroll] = initialSelection();
  select(key, { scroll });

  return { visualChanged };
}

/**
 * The queries a text asks for (`query:{…}` tokens; braces nest, quoted strings skipped), as
 * App\Support\Reports\Queries::pieces reads them.
 */
export function scan(text) {
  const queries = [];
  const prefix = "query:{";
  let offset = 0;
  for (;;) {
    const start = text.indexOf(prefix, offset);
    if (start === -1) break;
    let depth = 0;
    let quote = null;
    let end = text.length;
    let closed = false;
    for (let i = start + prefix.length - 1; i < text.length; i++) {
      const char = text[i];
      if (quote) {
        if (char === "\\") i++;
        else if (char === quote) quote = null;
      } else if (char === '"' || char === "'") {
        quote = char;
      } else if (char === "{") {
        depth++;
      } else if (char === "}" && --depth === 0) {
        end = i + 1;
        closed = true;
        break;
      }
    }
    const query = text.slice(start + prefix.length, closed ? end - 1 : end).trim();
    if (query) queries.push(query);
    offset = end;
  }
  return queries;
}
