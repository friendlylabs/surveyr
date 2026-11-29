/**
 * Keeps a zone saved as it's edited in the browser (app/zones/show; ZoneChangesController): the workbook's changes (sheet
 * ops and cell ops alike) queue up
 * and go to the server after a moment's quiet (SAVE_DELAY), at once on Ctrl+S, and as the page is hidden or left
 * (keepalive); one batch is in flight at a time and a failed one is tried again, waiting longer each time. Edits the
 * server refuses are put back: a cell someone else changed since it was seen takes their value (with a note), a value
 * its column won't take is undone and marked. Every few seconds while the page shows (POLL_EVERY), others' saved
 * batches since the page's version are fetched and applied, so editors see each other's work. The save state shows in
 * the bottom bar as a dot ([data-sheet-save]); leaving with edits unsaved asks first.
 */

/** Milliseconds of quiet before the queued edits are saved. */
const SAVE_DELAY = 700;

/** Milliseconds between looks for others' edits. */
const POLL_EVERY = 5000;

/** Longest wait between tries of a failed save. */
const RETRY_MAX = 30000;

/** Most ops in one request (the server's limit). */
const BATCH_MAX = 5000;

/** Most JSON in one request, in characters (well under PHP's default 8 MB post limit). */
const BATCH_BYTES = 2000000;

/**
 * Starts saving a zone's workbook.
 *
 * @param {{
 *   workbook: object, grid: () => object|null, url: string, version: number, status: HTMLElement|null,
 *   notify: (message: string) => void, strings: Record<string, string>
 * }} options
 */
export function keepSaved({ workbook, grid, url, version, status, notify, strings }) {
  const token = document.querySelector('meta[name="csrf-token"]')?.content;
  // versions this page saved: skipped when they come back among the batches since
  const saved = new Set();
  let known = version;
  let queue = [];
  let inFlight = null;
  let timer = null;
  let retryDelay = 0;
  let state = "saved";
  let holds = 0;

  /** Shows the save state in the page head. */
  function show(next) {
    state = next;
    if (!status) return;
    // a dot (yellow while waiting or saving, red when it gave up), hidden once saved; its words for hover and readers
    status.dataset.state = next;
    status.title = next === "saved" ? "" : strings[next];
    status.innerHTML = `<span class="pc-spreadsheet-save-dot" aria-hidden="true"></span><span class="sr-only">${strings[next]}</span>`;
  }

  /** Saves the queued edits after the quiet delay (or the given one). */
  function schedule(delay = SAVE_DELAY) {
    clearTimeout(timer);
    timer = setTimeout(flush, delay);
  }

  /** Sends the next batch of queued edits. */
  async function flush({ keepalive = false } = {}) {
    clearTimeout(timer);
    // held while the page asks about a change (it may be undone); a page being left still sends what it has
    if (inFlight || !queue.length || (holds && !keepalive)) return;
    // a batch keeps under BATCH_MAX ops and BATCH_BYTES of JSON (an import's rows come as many chunks)
    let size = 0;
    let take = 0;
    while (take < queue.length && take < BATCH_MAX) {
      size += JSON.stringify(queue[take]).length;
      if (take && size > BATCH_BYTES) break;
      take += 1;
    }
    const ops = queue.slice(0, take);
    queue = queue.slice(take);
    inFlight = ops;
    show("saving");
    try {
      const response = await fetch(url, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": token },
        body: JSON.stringify({ ops }),
        keepalive,
      });
      // refused (the sheet is no longer theirs to edit, or the batch didn't read): not tried again
      if (response.status === 403 || response.status === 422) {
        const body = await response.json().catch(() => ({}));
        inFlight = null;
        notify(body.message || strings.refused);
        show("failed");
        return;
      }
      if (!response.ok) throw new Error(String(response.status));
      const body = await response.json();
      inFlight = null;
      retryDelay = 0;
      if (body.applied) saved.add(body.version);
      putBack(ops, body.rejected || []);
      // others saved in between: fetch their batches; otherwise this one was the next version
      if (body.version > known + (body.applied ? 1 : 0)) await poll();
      else known = body.version;
      show(queue.length ? "unsaved" : "saved");
      if (queue.length) schedule(0);
    } catch {
      queue = [...ops, ...queue];
      inFlight = null;
      retryDelay = Math.min(retryDelay ? retryDelay * 2 : 2000, RETRY_MAX);
      show("retrying");
      schedule(retryDelay);
    }
  }

  /** Puts back the edits the server refused. */
  function putBack(ops, rejected) {
    let conflicts = 0;
    let others = 0;
    rejected.forEach(({ index, reason, current }) => {
      const op = ops[index];
      if (op?.op !== "set") {
        others += 1;
        return;
      }
      if (reason === "conflict") {
        conflicts += 1;
        workbook.applyRemote([{ op: "set", sheet: op.sheet, row: op.row, col: op.col, value: current ?? null, previous: op.value }]);
      } else if (reason === "invalid") {
        workbook.applyRemote([{ op: "set", sheet: op.sheet, row: op.row, col: op.col, value: op.previous ?? null, previous: op.value }]);
        if (workbook.active()?.hash === op.sheet) grid()?.markInvalid(op.row, op.col, strings.invalid);
      }
    });
    if (conflicts) notify(strings.conflict);
    if (others) notify(strings.partly);
  }

  /** Fetches and applies others' batches saved since the page's version. */
  async function poll() {
    if (inFlight || document.hidden) return;
    try {
      const response = await fetch(`${url}?since=${known}`, { headers: { Accept: "application/json" } });
      if (!response.ok) return;
      const body = await response.json();
      if (body.reload) {
        // too far behind to catch up batch by batch: load the sheet again, once nothing's waiting to save
        if (!queue.length && !inFlight) {
          notify(strings.reload);
          setTimeout(() => location.reload(), 1200);
        }
        return;
      }
      (body.changes || []).forEach((change) => {
        if (!saved.has(change.version)) workbook.applyRemote(change.ops);
      });
      known = body.version;
    } catch {
      // offline: looked for again on the next round
    }
  }

  workbook.on("change", ({ ops, source }) => {
    if (source === "remote") return;
    queue.push(...ops);
    show("unsaved");
    schedule();
  });

  // Ctrl+S saves now
  document.addEventListener("keydown", (event) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "s") {
      event.preventDefault();
      flush();
    }
  });

  // a hidden tab saves what's waiting, in case it's closed next, but not a change the page is still asking about; only
  // leaving the page (pagehide) sends that too
  document.addEventListener("visibilitychange", () => {
    if (document.hidden && !holds) flush({ keepalive: true });
    else if (!document.hidden) poll();
  });
  window.addEventListener("pagehide", () => flush({ keepalive: true }));
  window.addEventListener("beforeunload", (event) => {
    if (queue.length || inFlight) event.preventDefault();
  });

  setInterval(poll, POLL_EVERY);
  show("saved");

  return {
    /** Saves now. */
    flush,

    /**
     * Holds saving (while the page asks whether to keep a change); returns the function that lets it go on, saving
     * what waited.
     */
    hold() {
      holds += 1;
      clearTimeout(timer);
      let released = false;
      return () => {
        if (released) return;
        released = true;
        holds -= 1;
        if (!holds && queue.length) schedule();
      };
    },

    /**
     * Drops these ops from the queue before they're sent (the same objects the workbook's change handed out): an edit
     * undone while saving was held, with its undo, so the server never hears of either.
     */
    discard(ops) {
      const dropped = new Set(ops);
      queue = queue.filter((op) => !dropped.has(op));
      if (!queue.length && !inFlight) show("saved");
    },

    /** The save state: saved, saving, unsaved, retrying or failed. */
    state: () => state,
  };
}
