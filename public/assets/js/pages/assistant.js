/**
 * The Creator assistant (Copilot), a page of the Creator's side panel as in legacy (app/forms/partials/assistant,
 * surveyjs.addCopilotPage): builder.js calls window.pcAssistant(creator, { url, getTheme, useTheme, upload }) once the
 * Creator exists, before it's rendered.
 *   - Each instruction posts the form as the Creator has it, its theme, the element types (surveyjs.buildCatalogue) and
 *     the earlier turns to FormAssistantController; the answer is a sentence plus checked edits, or one question.
 *   - Edits apply through the Creator as one undo step (its autosave then saves them, like any change); a theme change
 *     goes through the builder's own theme save. With "Review changes" ticked, each proposal waits for Apply or Discard.
 *   - A question shows its answers as buttons (several may be ticked when it allows); typing a reply answers it too.
 *   - An attached image is uploaded to the form first, so the assistant can use it by name.
 * The conversation lives in this tab only; a new conversation starts from nothing.
 */
(function () {
  /** Whether "Review changes" is on, remembered in this browser. */
  const REVIEW_KEY = "pc.copilot.review";

  window.pcAssistant = function (creator, options) {
    const panel = document.getElementById("formAssistant");
    const park = document.querySelector("[data-assistant-park]");
    if (!panel || !park || !options?.url || !window.surveyjs?.buildCatalogue) return;

    const { Serializer, JsonObject } = window.surveyjs;
    const threadEl = panel.querySelector("[data-assistant-thread]");
    const emptyEl = panel.querySelector("[data-assistant-empty]");
    const form = panel.querySelector("[data-assistant-form]");
    const input = panel.querySelector("[data-assistant-input]");
    const send = panel.querySelector("[data-assistant-send]");
    const review = panel.querySelector("[data-assistant-review]");
    const fileInput = panel.querySelector("[data-assistant-file]");
    const attachmentsEl = panel.querySelector("[data-assistant-attachments]");

    /** Every turn: { role: user | assistant | error, text, operations?, theme?, question?, options?, multiple?, state? }. */
    let thread = [];
    let busy = false;
    let attachments = [];

    try {
      review.checked = localStorage.getItem(REVIEW_KEY) === "1";
    } catch {}
    review.addEventListener("change", () => {
      try {
        localStorage.setItem(REVIEW_KEY, review.checked ? "1" : "0");
      } catch {}
    });

    // a page of the Creator's side panel, opened by the sparkle in its tab strip; the chat is moved in while it's open
    surveyjs.addCopilotPage(creator, {
      element: panel,
      park,
      title: pc.t("Copilot"),
      subtitle: pc.t("AI assistant"),
      onOpen: () => {
        fit();
        threadEl.scrollTop = threadEl.scrollHeight;
        input.focus();
      },
    });

    panel.querySelector("[data-assistant-clear]").addEventListener("click", () => {
      if (busy) return;
      thread = [];
      render();
      input.focus();
    });

    /* ---------------------------------------------------------------- sending */

    form.addEventListener("submit", (e) => {
      e.preventDefault();
      submit();
    });
    /** The box grows with what's typed (CSS caps it), and send lights up once there's something to send. */
    function fit() {
      // empty, it's one line (measured, a wrapped placeholder or a panel mid-redraw would make it tall)
      input.style.height = "";
      if (input.value !== "" && input.offsetWidth > 0) input.style.height = `${input.scrollHeight}px`;
      send.toggleAttribute("data-ready", input.value.trim() !== "");
    }
    input.addEventListener("input", fit);

    input.addEventListener("keydown", (e) => {
      if (e.key === "Enter" && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        submit();
      }
    });

    /** Sends what's typed (with any attached images named), answering the open question if there is one. */
    function submit() {
      const text = input.value.trim();
      if (!text || busy) return;
      const open = openQuestion();
      const named = attachments.length ? `${text}\n${attachments.map((name) => `Attached: ${name}`).join("\n")}` : text;
      input.value = "";
      fit();
      attachments = [];
      renderAttachments();
      ask(open ? `ANSWER to "${open.question}": ${named}` : named, text);
    }

    /** The latest turn's question, while it hasn't been answered. */
    function openQuestion() {
      const last = thread[thread.length - 1];
      return last?.question && !last.answered ? last : null;
    }

    /** The earlier turns as the server reads them: what was said, and what became of each proposal. */
    function history() {
      return thread
        .filter((turn) => turn.role !== "error")
        .map((turn) => {
          if (turn.role === "user") return { role: "user", text: turn.instruction };
          let text = turn.text || "";
          if (turn.question) text += `${text ? " " : ""}Asked: "${turn.question}" (${turn.options.map((o) => o.label).join(" / ")})`;
          if (turn.state === "applied") text += " (the user applied this change)";
          if (turn.state === "discarded") text += " (the user discarded this proposal: it was not what they wanted)";
          if (turn.state === "undone") text += " (the user undid this change)";
          return { role: "assistant", text: text || "Done." };
        })
        .filter((turn) => turn.text);
    }

    /** Sends one instruction; `shown` is the text the thread shows for it. */
    async function ask(instruction, shown) {
      const earlier = history();
      const open = openQuestion();
      if (open) open.answered = true;
      thread.push({ role: "user", text: shown, instruction });
      busy = true;
      render();

      try {
        const response = await fetch(options.url, {
          method: "POST",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
            "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content || "",
          },
          body: JSON.stringify({ instruction, history: earlier, content: creator.JSON, theme: options.getTheme(), catalogue: surveyjs.buildCatalogue() }),
        });
        const data = await response.json().catch(() => ({}));
        if (response.status === 419) throw new Error(pc.t("Your session expired. Reload the page and try again."));
        if (response.status === 429) throw new Error(pc.t("Too many requests. Wait a minute and try again."));
        if (!response.ok || !data.success) throw new Error(Object.values(data.errors || {})[0]?.[0] || data.message || pc.t("Copilot couldn't answer. Try again."));

        const turn = {
          role: "assistant",
          text: data.message || "",
          operations: data.operations || [],
          theme: data.theme || null,
          question: data.question || null,
          options: data.options || [],
          multiple: !!data.multiple,
        };
        turn.themeBefore = { ...options.getTheme() };
        const changes = turn.operations.length > 0 || !!turn.theme;
        turn.state = changes ? "proposed" : null;
        thread.push(turn);
        if (changes && !review.checked) apply(turn);
      } catch (err) {
        thread.push({ role: "error", text: err.message, retry: { instruction, shown } });
      } finally {
        busy = false;
        render();
        // the box is ready for the next instruction (unless the user has moved on to something else)
        if (panel.isConnected && panel.closest(".surveyr-copilot-page") && !document.activeElement?.closest("input, textarea, select, [contenteditable]")) input.focus();
      }
    }

    /* ---------------------------------------------------------------- applying */

    /** Applies a proposal: the edits as one undo step, then the theme. */
    function apply(turn) {
      try {
        applyOperations(turn.operations);
        if (turn.theme) options.useTheme(turn.theme);
        turn.state = "applied";
        turn.undoable = turn.operations.length > 0;
        select(turn.operations);
      } catch (err) {
        turn.state = "failed";
        turn.failure = err.message;
      }
      render();
    }

    /** The edits in order, as one transaction; if one fails, those already made are undone. */
    function applyOperations(operations) {
      if (!operations.length) return;
      const controller = creator.undoRedoController;
      let applied = 0;
      controller.startTransaction("copilot");
      try {
        operations.forEach((op) => {
          applyOperation(op);
          applied++;
        });
        controller.stopTransaction();
      } catch (err) {
        controller.stopTransaction();
        if (applied > 0) creator.undo();
        throw err;
      }
    }

    /** One edit, through the Creator's model (so its undo and autosave see it). */
    function applyOperation(op) {
      const survey = creator.survey;
      const fail = (text) => {
        throw new Error(text);
      };
      const element = (name) => survey.getQuestionByName(name) || survey.getPanelByName(name) || fail(pc.t("No question \":name\".", { name }));
      const page = (name) => survey.getPageByName(name) || fail(pc.t("No page \":name\".", { name }));
      const container = () => (op.panel_name ? survey.getPanelByName(op.panel_name) : survey.getPageByName(op.page_name)) || fail(pc.t("No page \":name\".", { name: op.panel_name || op.page_name }));
      const at = (items, kind) => {
        const names = items.map((item) => item.name);
        const before = op[`before_${kind}_name`];
        const after = op[`after_${kind}_name`];
        if (before !== undefined && names.includes(before)) return names.indexOf(before);
        if (after !== undefined && names.includes(after)) return names.indexOf(after) + 1;
        return -1;
      };

      switch (op.op) {
        case "add_question": {
          const target = container();
          const created = Serializer.createClass(op.spec.type);
          if (!created) fail(pc.t("\":type\" isn't a question type.", { type: op.spec.type }));
          created.fromJSON(op.spec);
          target.addElement(created, at(target.elements, "question"));
          return;
        }
        case "update_question":
          return patch(element(op.name), op.patch);
        case "remove_question":
          return creator.deleteElement(element(op.name));
        case "move_question": {
          const moved = element(op.name);
          const target = container();
          moved.parent.removeElement(moved);
          target.addElement(moved, at(target.elements, "question"));
          return;
        }
        case "add_page": {
          const created = Serializer.createClass("page");
          created.fromJSON(op.spec);
          const index = at(survey.pages, "page");
          survey.addPage(created, index < 0 ? survey.pages.length : index);
          return;
        }
        case "update_page":
          return patch(page(op.name), op.patch);
        case "remove_page":
          return creator.deleteElement(page(op.name));
        case "move_page": {
          const moved = page(op.name);
          survey.pages.splice(survey.pages.indexOf(moved), 1);
          const index = at(survey.pages, "page");
          survey.pages.splice(index < 0 ? survey.pages.length : index, 0, moved);
          return;
        }
        case "update_document":
          return patch(survey, op.patch);
        default:
          fail(pc.t("Unknown change \":op\".", { op: op.op }));
      }
    }

    /**
     * A shallow merge through the property setters (not fromJSON, which skips the Creator's undo): each key replaces
     * that property; null resets it. Typed values (choices, validators, columns, mask settings) are built from JSON.
     */
    function patch(target, changes) {
      Object.entries(changes).forEach(([key, value]) => {
        if (key === "choicesByUrl") {
          // a zone link, or none: the same four fields pages/zone-choices.js sets
          ["url", "path", "valueName", "titleName"].forEach((field) => {
            target.choicesByUrl[field] = value?.[field] || "";
          });
          return;
        }
        const prop = Serializer.findProperty(target.getType(), key);
        if (!prop) throw new Error(pc.t("\":key\" isn't a setting of :type.", { key, type: target.getType() }));
        if (value === null || value === undefined) target.resetPropertyValue(prop.name);
        else if (prop.className || Array.isArray(value) || (typeof value === "object" && value !== null)) new JsonObject().valueToObj(value, target, prop);
        else target[prop.name] = value;
      });
    }

    /** Selects what the last edit touched, so the change is in view. */
    function select(operations) {
      for (let i = operations.length - 1; i >= 0; i--) {
        const op = operations[i];
        const name = op.op === "add_question" || op.op === "add_page" ? op.spec?.name : op.name;
        if (!name || op.op.startsWith("remove")) continue;
        const target = creator.survey.getQuestionByName(name) || creator.survey.getPanelByName(name) || creator.survey.getPageByName(name);
        if (target) {
          // where the side panel floats over a narrow builder, selecting folds it away (and the canvas is behind it
          // anyway): Copilot stays in view, so nothing is selected there
          if (!creator.sidebar?.flyoutPanelMode && !creator.sidebar?.flyoutMode) creator.selectElement(target);
          return;
        }
      }
    }

    /* ---------------------------------------------------------------- images */

    // + opens a menu of what can be added (an image, so far); a click elsewhere or Escape closes it
    const addButton = panel.querySelector("[data-assistant-add]");
    const menu = panel.querySelector("[data-assistant-menu]");
    const showMenu = (open) => {
      menu.hidden = !open;
      addButton.setAttribute("aria-expanded", open ? "true" : "false");
      if (open) menu.querySelector("[role=menuitem]")?.focus();
    };
    addButton.addEventListener("click", () => showMenu(menu.hidden));
    document.addEventListener("click", (e) => {
      if (!menu.hidden && !e.target.closest(".pc-assistant-add")) showMenu(false);
    });
    menu.addEventListener("keydown", (e) => {
      if (e.key === "Escape") {
        showMenu(false);
        addButton.focus();
      }
    });

    panel.querySelector("[data-assistant-attach]").addEventListener("click", () => {
      showMenu(false);
      fileInput.click();
    });
    fileInput.addEventListener("change", async () => {
      const file = fileInput.files[0];
      fileInput.value = "";
      if (!file) return;
      try {
        await options.upload(file);
        attachments.push(file.name);
        renderAttachments();
      } catch (err) {
        toast.error({ message: err.message });
      }
    });

    function renderAttachments() {
      attachmentsEl.replaceChildren(
        ...attachments.map((name, index) => {
          const chip = el("span", "pc-assistant-chip");
          chip.append(icon("fa-image"), el("span", "", name));
          const remove = el("button", "pc-assistant-icon");
          remove.type = "button";
          remove.setAttribute("aria-label", pc.t("Remove"));
          remove.append(icon("fa-xmark"));
          remove.addEventListener("click", () => {
            attachments.splice(index, 1);
            renderAttachments();
          });
          chip.append(remove);
          return chip;
        }),
      );
      attachmentsEl.hidden = !attachments.length;
    }

    /* ---------------------------------------------------------------- drawing */

    function el(tag, className, text) {
      const node = document.createElement(tag);
      if (className) node.className = className;
      if (text !== undefined) node.textContent = text;
      return node;
    }

    function icon(name) {
      const node = el("i", `fa-regular ${name}`);
      node.setAttribute("aria-hidden", "true");
      return node;
    }

    /** A button in the Creator's look: its svc-btn, or a quiet text link for secondary actions. */
    function button(label, kind, onClick, iconName) {
      const node = el("button", kind === "link" ? "pc-assistant-link" : "svc-btn");
      node.type = "button";
      if (iconName && kind !== "link") node.append(icon(iconName));
      node.append(kind === "link" ? document.createTextNode(label) : el("span", "svc-btn__text", label));
      node.addEventListener("click", onClick);
      return node;
    }

    /** A question or page's name as the user knows it: its title, else its name. */
    function label(name) {
      const found = creator.survey.getQuestionByName(name) || creator.survey.getPanelByName(name) || creator.survey.getPageByName(name);
      const title = found?.title && found.title !== name ? found.title : null;
      return `“${title || name}”`;
    }

    /** Property names, shortened to the first few. */
    function keys(patch) {
      const names = Object.keys(patch || {});
      return names.slice(0, 3).join(", ") + (names.length > 3 ? ` +${names.length - 3}` : "");
    }

    /** What a proposal changes, one row each: { icon, text }. */
    function summary(turn) {
      const rows = turn.operations.map((op) => {
        const spec = op.spec || {};
        switch (op.op) {
          case "add_question":
            return { icon: "fa-plus", text: pc.t("Add :name (:type)", { name: `“${spec.title || spec.name}”`, type: spec.type }) };
          case "update_question":
            return op.patch && "choicesByUrl" in op.patch
              ? { icon: "fa-table", text: op.patch.choicesByUrl ? pc.t(":name takes its choices from a zone", { name: label(op.name) }) : pc.t(":name stops using its zone", { name: label(op.name) }) }
              : { icon: "fa-pen", text: pc.t("Change :name: :keys", { name: label(op.name), keys: keys(op.patch) }) };
          case "remove_question":
            return { icon: "fa-trash", text: pc.t("Remove :name", { name: label(op.name) }) };
          case "move_question":
            return { icon: "fa-arrows-up-down", text: pc.t("Move :name", { name: label(op.name) }) };
          case "add_page":
            return { icon: "fa-file-circle-plus", text: pc.t("Add page :name", { name: `“${spec.title || spec.name}”` }) + ((spec.elements || []).length ? ` · ${pc.t(":count questions", { count: spec.elements.length })}` : "") };
          case "update_page":
            return { icon: "fa-pen", text: pc.t("Change page :name: :keys", { name: label(op.name), keys: keys(op.patch) }) };
          case "remove_page":
            return { icon: "fa-trash", text: pc.t("Remove page :name", { name: label(op.name) }) };
          case "move_page":
            return { icon: "fa-arrows-up-down", text: pc.t("Move page :name", { name: label(op.name) }) };
          case "update_document":
            return { icon: "fa-sliders", text: pc.t("Form settings: :keys", { keys: keys(op.patch) }) };
          default:
            return { icon: "fa-pen", text: op.op };
        }
      });
      if (turn.theme) {
        // only the choices that change, with their new values
        const before = turn.themeBefore || {};
        const changed = Object.keys(turn.theme).filter((key) => turn.theme[key] !== null && turn.theme[key] !== before[key] && !/Image$/.test(key));
        const images = ["backgroundImage", "headerImage"].filter((key) => turn.theme[key] && turn.theme[key] !== before[key]);
        const parts = [...changed.slice(0, 4).map((key) => `${key} ${turn.theme[key]}`), ...images.map((key) => pc.t(":key set", { key }))];
        rows.push({ icon: "fa-palette", text: parts.length ? pc.t("Theme: :changes", { changes: parts.join(", ") }) : pc.t("Theme") });
      }
      return rows;
    }

    function render() {
      threadEl.replaceChildren(emptyEl);
      emptyEl.hidden = thread.length > 0;
      thread.forEach((turn, index) => threadEl.append(draw(turn, index === thread.length - 1)));
      if (busy) {
        const thinking = el("div", "pc-assistant-msg pc-assistant-thinking");
        thinking.append(icon("fa-spinner-third fa-spin"), el("span", "", pc.t("Working on it…")));
        threadEl.append(thinking);
      }
      send.disabled = busy;
      input.placeholder = openQuestion() ? pc.t("Or type your own answer") : input.dataset.placeholder || input.placeholder;
      threadEl.scrollTop = threadEl.scrollHeight;
    }
    input.dataset.placeholder = input.placeholder;

    function draw(turn, last) {
      if (turn.role === "user") return el("div", "pc-assistant-msg pc-assistant-msg-user", turn.text);

      if (turn.role === "error") {
        const box = el("div", "pc-assistant-msg pc-assistant-msg-error");
        box.append(icon("fa-circle-exclamation"), el("span", "", turn.text));
        if (last && turn.retry) {
          box.append(button(pc.t("Try again"), "button", () => {
            thread.splice(thread.indexOf(turn) - 1, 2);
            ask(turn.retry.instruction, turn.retry.shown);
          }, "fa-rotate-right"));
        }
        return box;
      }

      const box = el("div", "pc-assistant-msg pc-assistant-msg-ai");
      if (turn.text) box.append(el("p", "", turn.text));

      const changes = summary(turn);
      if (changes.length) {
        const card = el("div", "pc-assistant-card");
        const list = el("ul", "pc-assistant-changes");
        changes.forEach((row) => {
          const item = el("li", "");
          item.append(icon(row.icon), el("span", "", row.text));
          list.append(item);
        });
        card.append(list);

        // the foot: what became of it, and what can still be done
        const foot = el("div", "pc-assistant-card-foot");
        const status = (iconName, text, className = "") => {
          const node = el("span", `pc-assistant-state ${className}`);
          node.append(icon(iconName), el("span", "", text));
          return node;
        };
        if (turn.state === "proposed") {
          foot.append(
            button(pc.t("Apply"), "button", () => apply(turn), "fa-check"),
            button(pc.t("Discard"), "link", () => {
              turn.state = "discarded";
              render();
            }),
          );
        } else if (turn.state === "applied") {
          foot.append(status("fa-circle-check", pc.t("Applied"), "pc-assistant-state-done"));
          if (turn.undoable && last) {
            foot.append(button(pc.t("Undo"), "link", () => {
              creator.undo();
              turn.state = "undone";
              render();
            }));
          }
        } else if (turn.state === "discarded") {
          foot.append(status("fa-circle-xmark", pc.t("Discarded")));
        } else if (turn.state === "undone") {
          foot.append(status("fa-arrow-rotate-left", pc.t("Undone")));
        } else if (turn.state === "failed") {
          foot.append(status("fa-circle-exclamation", pc.t("Couldn't apply: :error", { error: turn.failure }), "pc-assistant-state-error"));
        }
        card.append(foot);
        box.append(card);
      }

      if (turn.question) box.append(drawQuestion(turn, last));
      return box;
    }

    /**
     * A question with its answers as buttons. With several to tick (the questions a form should have, say), each is a
     * checkbox, the recommended ones ticked to begin with, and Send answers with the ticked ones; the ticks live on the
     * turn, so a redraw keeps them.
     */
    function drawQuestion(turn, last) {
      const card = el("div", "pc-assistant-question");
      card.append(el("p", "", turn.question));
      const open = last && !turn.answered && !busy;
      turn.picked ??= new Set(turn.multiple ? turn.options.filter((option) => option.recommended).map((option) => option.label) : []);
      const answer = (labels) => ask(`ANSWER to "${turn.question}": ${labels.join(", ")}`, labels.join(", "));

      const go = button(turn.multiple ? pc.t("Use these") : pc.t("Send"), "button", () => answer(turn.options.map((o) => o.label).filter((label) => turn.picked.has(label))), "fa-check");
      const sync = () => (go.disabled = turn.picked.size === 0 || !open);

      turn.options.forEach((option, index) => {
        const choice = el("button", turn.multiple ? "pc-assistant-option pc-assistant-option-check" : "pc-assistant-option");
        choice.type = "button";
        choice.disabled = !open;
        const text = el("span", "pc-assistant-option-text");
        text.append(el("span", "", option.label));
        if (option.description) text.append(el("span", "pc-assistant-muted", option.description));

        if (!turn.multiple) {
          if (index === 0) choice.classList.add("pc-assistant-option-first");
          choice.append(text);
          choice.addEventListener("click", () => answer([option.label]));
        } else {
          const box = icon(turn.picked.has(option.label) ? "fa-square-check" : "fa-square");
          const show = () => {
            const on = turn.picked.has(option.label);
            choice.setAttribute("aria-pressed", on ? "true" : "false");
            box.className = `fa-regular ${on ? "fa-square-check" : "fa-square"}`;
          };
          choice.append(box, text);
          show();
          choice.addEventListener("click", () => {
            turn.picked.has(option.label) ? turn.picked.delete(option.label) : turn.picked.add(option.label);
            show();
            sync();
          });
        }
        card.append(choice);
      });

      if (turn.multiple && open) {
        sync();
        const foot = el("div", "pc-assistant-question-foot");
        foot.append(el("span", "pc-assistant-muted", pc.t("Tick what the form should have, or type your own list.")), go);
        card.append(foot);
      }
      return card;
    }

    render();
  };
})();
