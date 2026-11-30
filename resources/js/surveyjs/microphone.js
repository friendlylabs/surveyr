/**
 * The Microphone question: a spoken answer recorded in the browser with MediaRecorder (no library). Imported by the
 * form and creator entries, so the builder's toolbox, the public form and a response shown read-only all draw it.
 *   { "type": "microphone", "name": "story", "maxDuration": 120 }
 * One button records and stops (with a timer and a level meter); a take plays back in a small player with Re-record and
 * Remove, each asking first. Errors show under it, never in an alert. It's drawn with the form theme's own variables.
 * The answer has a file question's shape, [{ name, type, content, duration }]: the recording goes through the survey's
 * onUploadFiles (the public form stores it, "upload:{hash}") and plays back through onDownloadFile; without an upload
 * handler (previews) it stays in the browser tab as a link (blob:). Nothing is ever kept as text (a data URL).
 */
import { CustomWidgetCollection, ElementFactory, Serializer, SvgRegistry } from "survey-core";
import { t, escape } from "./translate.js";
import "./microphone.css";

const TYPE = "microphone";

/** How the recording is encoded, first supported wins; each with the file extension it's saved under. */
const FORMATS = [
  ["audio/webm;codecs=opus", "webm"],
  ["audio/webm", "webm"],
  ["audio/mp4", "m4a"],
  ["audio/ogg;codecs=opus", "ogg"],
];

/** 24px stroke icons, drawn in the button's colour. */
const ICONS = {
  mic: '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>',
  stop: '<rect x="6" y="6" width="12" height="12" rx="2" fill="currentColor" stroke="none"/>',
  play: '<path d="M8 5.5v13a.5.5 0 0 0 .76.43l10.5-6.5a.5.5 0 0 0 0-.86L8.76 5.07A.5.5 0 0 0 8 5.5Z" fill="currentColor" stroke="none"/>',
  pause: '<rect x="7" y="5" width="3.5" height="14" rx="1" fill="currentColor" stroke="none"/><rect x="13.5" y="5" width="3.5" height="14" rx="1" fill="currentColor" stroke="none"/>',
  rerecord: '<path d="M4 12a8 8 0 1 0 2.34-5.66"/><path d="M4 4v4.5h4.5"/>',
  remove: '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/>',
  alert: '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/>',
};

/** The toolbox icon: filled outlines with no colour of their own, like the Creator's icons, so it takes the toolbox's. */
const TOOLBOX_ICON = '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">'
  + '<path fill-rule="evenodd" d="M12 2.25A3.75 3.75 0 0 0 8.25 6v5a3.75 3.75 0 0 0 7.5 0V6A3.75 3.75 0 0 0 12 2.25ZM9.75 6a2.25 2.25 0 0 1 4.5 0v5a2.25 2.25 0 0 1-4.5 0V6Z"/>'
  + '<path d="M4.25 11a.75.75 0 0 1 1.5 0 6.25 6.25 0 0 0 12.5 0 .75.75 0 0 1 1.5 0 7.75 7.75 0 0 1-7 7.71V21a.75.75 0 0 1-1.5 0v-2.29a7.75 7.75 0 0 1-7-7.71Z"/>'
  + "</svg>";

/** The one recording in progress on the page; a second one stops it first. */
let active = null;

/** Playable links for answers recorded in this page, by their content, so a take plays without fetching it back. */
const localUrls = new Map();

/** An icon as markup. */
function icon(name) {
  return `<svg class="surveyr-mic__icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name]}</svg>`;
}

/** Seconds as m:ss. */
function clock(seconds) {
  const whole = Math.max(0, Math.floor(Number.isFinite(seconds) ? seconds : 0));
  return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, "0")}`;
}

/** The answer's recording as { content, duration }, or null. */
function recordingOf(value) {
  const item = Array.isArray(value) ? value[0] : value && typeof value === "object" ? value : null;
  return item && typeof item.content === "string" && item.content !== "" ? { ...item, duration: Number(item.duration) || null } : null;
}

/** Why the microphone couldn't start, for the respondent. */
function startError(err) {
  if (!window.isSecureContext) return t("Recording needs a secure (https) page.");
  if (!navigator.mediaDevices?.getUserMedia || typeof window.MediaRecorder === "undefined") return t("This browser can't record audio.");
  if (err?.name === "NotAllowedError" || err?.name === "SecurityError") {
    return t("Microphone access is blocked. Allow it in your browser's site settings, then try again.");
  }
  if (err?.name === "NotFoundError" || err?.name === "OverconstrainedError") return t("No microphone was found. Connect one and try again.");
  if (err?.name === "NotReadableError") return t("The microphone is in use by another app. Close it and try again.");
  return t("The microphone couldn't be started. Try again.");
}

/**
 * Stores the recording through the survey's upload handler (SurveyJS's callback comes in two shapes), or as a link in
 * this browser tab when there's none (it's never sent); resolves to the answer's content.
 */
function store(question, file) {
  const survey = question.survey;
  if (!survey || typeof survey.uploadFiles !== "function" || survey.onUploadFiles.isEmpty) return Promise.resolve(URL.createObjectURL(file));

  return new Promise((resolve, reject) => {
    survey.uploadFiles(question, question.name, [file], (first, second) => {
      const failed = (errors) => reject(new Error((Array.isArray(errors) ? errors[0] : errors) || t("The recording couldn't be saved. Try again.")));
      if (Array.isArray(first)) {
        if (Array.isArray(second) && second.length) return failed(second);
        return first[0]?.content ? resolve(first[0].content) : failed();
      }
      if (first === "success" && Array.isArray(second) && second[0]?.content) return resolve(second[0].content);
      failed(second);
    });
  });
}

/** A link the player can load for an answer's content: a local take, a data or web link, or the survey's download. */
function playable(question, recording) {
  const content = recording.content;
  if (localUrls.has(content)) return Promise.resolve(localUrls.get(content));
  if (/^(blob|https?):/i.test(content) || content.startsWith("/")) return Promise.resolve(content);
  const survey = question.survey;
  if (!survey || typeof survey.downloadFile !== "function" || survey.onDownloadFile.isEmpty) return Promise.resolve(null);

  return new Promise((resolve) => {
    survey.downloadFile(question, question.name, recording, (status, data) => resolve(status === "success" && data ? data : null));
  });
}

/** Draws and runs one question's recorder in `root`; returns its teardown. */
function mount(question, root) {
  const design = !!question.isDesignMode;
  /** idle | starting | recording | saving | recorded | unsaved | confirm-rerecord | confirm-remove */
  let state = "idle";
  let error = "";
  let recorder = null;
  let stream = null;
  let audioContext = null;
  let frame = 0;
  let ticker = 0;
  let startedAt = 0;
  let pending = null; // { file, duration } of a take not yet stored
  let audio = null;
  let destroyed = false;
  let ignoreValue = false;

  const maxSeconds = () => Math.max(0, Number(question.maxDuration) || 0);
  const readOnly = () => question.isReadOnly || design;

  /** Back to the state the answer implies. */
  function settle() {
    state = recordingOf(question.value) ? "recorded" : "idle";
  }

  function render() {
    if (destroyed) return;
    stopPlayback();
    root.dataset.state = state;
    const recording = recordingOf(question.value);
    const labelled = (action, name, label, extra = "") =>
      `<button type="button" class="surveyr-mic__button" data-action="${action}" ${extra}>${icon(name)}<span>${escape(label)}</span></button>`;
    const iconButton = (action, name, label) =>
      `<button type="button" class="surveyr-mic__icon-button" data-action="${action}" title="${escape(label)}" aria-label="${escape(label)}">${icon(name)}</button>`;
    let html = "";

    if (state === "idle" || state === "starting") {
      if (question.isReadOnly && !design) {
        html = `<div class="surveyr-mic__bar surveyr-mic__bar--empty">${escape(t("No recording"))}</div>`;
      } else {
        const limit = maxSeconds() ? `<span class="surveyr-mic__hint">${escape(t("Up to :time", { time: clock(maxSeconds()) }))}</span>` : "";
        html = `<div class="surveyr-mic__bar">${labelled("record", "mic", t("Record"), state === "starting" || design ? "disabled" : "")}${limit}</div>`;
      }
    } else if (state === "recording") {
      const limit = maxSeconds() ? ` / ${clock(maxSeconds())}` : "";
      html = `<div class="surveyr-mic__bar surveyr-mic__bar--recording">${labelled("stop", "stop", t("Stop"))}`
        + `<span class="surveyr-mic__live" aria-hidden="true"></span>`
        + `<span class="surveyr-mic__time" data-elapsed role="timer">0:00${limit}</span>`
        + `<span class="surveyr-mic__level" aria-hidden="true"><span data-level></span></span>`
        + `<span class="surveyr-mic__sr" aria-live="polite">${escape(t("Recording"))}</span></div>`;
    } else if (state === "saving") {
      html = `<div class="surveyr-mic__bar"><span class="surveyr-mic__spinner" aria-hidden="true"></span><span class="surveyr-mic__hint" role="status">${escape(t("Saving the recording…"))}</span></div>`;
    } else if (state === "unsaved") {
      html = `<div class="surveyr-mic__bar">${labelled("retry", "rerecord", t("Try again"))}${iconButton("discard", "remove", t("Discard the recording"))}</div>`;
    } else if (state === "confirm-rerecord" || state === "confirm-remove") {
      const replacing = state === "confirm-rerecord";
      html = `<div class="surveyr-mic__bar surveyr-mic__bar--confirm" role="group">`
        + `<span class="surveyr-mic__prompt">${escape(replacing ? t("Record again? This replaces the current recording.") : t("Remove this recording?"))}</span>`
        + `<span class="surveyr-mic__actions"><button type="button" class="surveyr-mic__text-button" data-action="cancel">${escape(t("Keep it"))}</button>`
        + labelled(replacing ? "rerecord-confirmed" : "remove-confirmed", replacing ? "mic" : "remove", replacing ? t("Record again") : t("Remove"), replacing ? "" : 'data-danger')
        + `</span></div>`;
    } else if (state === "recorded" && recording) {
      const edit = question.isReadOnly ? "" : iconButton("rerecord", "rerecord", t("Record again")) + iconButton("remove", "remove", t("Remove the recording"));
      const length = recording.duration ? clock(recording.duration) : "0:00";
      html = `<div class="surveyr-mic__bar surveyr-mic__bar--player">`
        + iconButton("play", "play", t("Play"))
        + `<input type="range" class="surveyr-mic__seek" min="0" max="${recording.duration || 0}" step="0.01" value="0" aria-label="${escape(t("Position"))}" disabled>`
        + `<span class="surveyr-mic__time"><span data-position>0:00</span> / <span data-length>${length}</span></span>`
        + `${edit}<audio preload="metadata" hidden></audio></div>`;
    }

    if (error) {
      html += `<p class="surveyr-mic__error" role="alert">${icon("alert")}<span>${escape(error)}</span></p>`;
    }
    root.innerHTML = html;
    if (state === "recorded" && recording) wirePlayer(recording);
  }

  /** The player for the stored take: play / pause, seeking, and its length (a webm from MediaRecorder has none). */
  function wirePlayer(recording) {
    const player = root.querySelector("audio");
    audio = player;
    const play = root.querySelector('[data-action="play"]');
    const seek = root.querySelector(".surveyr-mic__seek");
    const position = root.querySelector("[data-position]");
    const length = root.querySelector("[data-length]");
    let total = recording.duration || 0;
    let probing = false;

    /** Moves the seek bar's filled part to the playing position. */
    const showPosition = (seconds) => {
      seek.value = String(seconds);
      seek.style.setProperty("--surveyr-mic-progress", `${total ? Math.min(100, (seconds / total) * 100) : 0}%`);
      position.textContent = clock(seconds);
    };
    const showLength = (seconds) => {
      total = seconds;
      seek.max = String(seconds);
      length.textContent = clock(seconds);
    };
    const setPlaying = (playing) => {
      const label = playing ? t("Pause") : t("Play");
      play.innerHTML = icon(playing ? "pause" : "play");
      play.title = label;
      play.setAttribute("aria-label", label);
    };

    player.addEventListener("loadedmetadata", () => {
      if (Number.isFinite(player.duration)) {
        if (!recording.duration) showLength(player.duration);
      } else {
        // a recorder's webm has no length until the browser reads to its end
        probing = true;
        player.currentTime = 1e7;
      }
    });
    player.addEventListener("durationchange", () => {
      if (probing && Number.isFinite(player.duration)) {
        probing = false;
        if (!recording.duration) showLength(player.duration);
        player.currentTime = 0;
      }
    });
    player.addEventListener("canplay", () => { seek.disabled = false; }, { once: true });
    player.addEventListener("timeupdate", () => {
      if (!probing) showPosition(player.currentTime);
    });
    player.addEventListener("play", () => setPlaying(true));
    player.addEventListener("pause", () => setPlaying(false));
    player.addEventListener("ended", () => {
      setPlaying(false);
      player.currentTime = 0;
    });
    let retried = false;
    player.addEventListener("error", () => {
      const src = player.getAttribute("src");
      if (!src) return;
      // a storage link that ran out mid-play: ask the app once more (it hands out a fresh one), carrying on from there
      if (!retried && !/^blob:/i.test(src)) {
        retried = true;
        const at = player.currentTime;
        playable(question, recording).then((url) => {
          if (!url || destroyed) return;
          player.src = url;
          player.addEventListener("loadedmetadata", () => { player.currentTime = at; }, { once: true });
        });
        return;
      }
      error = t("This recording can't be played here.");
      play.disabled = true;
      showError();
    });
    seek.addEventListener("input", () => {
      player.currentTime = Number(seek.value);
      showPosition(Number(seek.value));
    });

    play.disabled = true;
    playable(question, recording).then((url) => {
      if (destroyed || audio !== player || !player.isConnected) return;
      if (!url) {
        error = t("This recording can't be played here.");
        showError();
        return;
      }
      player.src = url;
      play.disabled = false;
    });
    if (total) showLength(total);
  }

  /** Shows the current error without redrawing the controls. */
  function showError() {
    root.querySelector(".surveyr-mic__error")?.remove();
    if (error) root.insertAdjacentHTML("beforeend", `<p class="surveyr-mic__error" role="alert">${icon("alert")}<span>${escape(error)}</span></p>`);
  }

  function stopPlayback() {
    if (audio) {
      audio.pause();
      audio.removeAttribute("src");
      audio.load();
      audio = null;
    }
  }

  /** Releases the microphone and the meter. */
  function release() {
    cancelAnimationFrame(frame);
    clearInterval(ticker);
    stream?.getTracks().forEach((track) => track.stop());
    audioContext?.close().catch(() => {});
    stream = null;
    audioContext = null;
    if (active?.question === question) active = null;
  }

  async function start() {
    error = "";
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia || typeof window.MediaRecorder === "undefined") {
      error = startError();
      render();
      return;
    }
    // only one recording at a time on the page
    active?.stop();
    state = "starting";
    render();

    try {
      stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
    } catch (err) {
      error = startError(err);
      settle();
      render();
      return;
    }
    if (destroyed) return release();

    const [mimeType, extension] = FORMATS.find(([type]) => MediaRecorder.isTypeSupported?.(type)) || ["", "webm"];
    const chunks = [];
    recorder = new MediaRecorder(stream, mimeType ? { mimeType } : undefined);
    recorder.addEventListener("dataavailable", (e) => e.data.size && chunks.push(e.data));
    recorder.addEventListener("stop", () => {
      const duration = (performance.now() - startedAt) / 1000;
      const type = (recorder.mimeType || mimeType || "audio/webm").split(";")[0];
      release();
      if (destroyed || !chunks.length) {
        settle();
        return render();
      }
      pending = { file: new File(chunks, `${question.name}.${extension}`, { type }), duration: Math.round(duration * 10) / 10 };
      save();
    });

    recorder.start(1000);
    startedAt = performance.now();
    state = "recording";
    active = { question, stop: finish };
    render();
    meter();
    ticker = setInterval(tick, 250);
  }

  /** The timer, and the stop at the question's limit. */
  function tick() {
    const elapsed = (performance.now() - startedAt) / 1000;
    const shown = root.querySelector("[data-elapsed]");
    if (shown) shown.textContent = clock(elapsed) + (maxSeconds() ? ` / ${clock(maxSeconds())}` : "");
    if (maxSeconds() && elapsed >= maxSeconds()) finish();
  }

  /** The input level, so the respondent sees the microphone hears them. */
  function meter() {
    const AudioContextClass = window.AudioContext || window.webkitAudioContext;
    if (!AudioContextClass || !stream) return;
    try {
      audioContext = new AudioContextClass();
      const analyser = audioContext.createAnalyser();
      analyser.fftSize = 512;
      audioContext.createMediaStreamSource(stream).connect(analyser);
      const samples = new Uint8Array(analyser.fftSize);
      const draw = () => {
        analyser.getByteTimeDomainData(samples);
        let peak = 0;
        for (const sample of samples) peak = Math.max(peak, Math.abs(sample - 128));
        const bar = root.querySelector("[data-level]");
        if (bar) bar.style.transform = `scaleX(${Math.min(1, (peak / 128) * 1.6).toFixed(3)})`;
        frame = requestAnimationFrame(draw);
      };
      draw();
    } catch (err) {
      // no meter; recording still works
    }
  }

  /** Stops recording; the take is then stored. */
  function finish() {
    if (recorder && recorder.state !== "inactive") {
      state = "saving";
      render();
      recorder.stop();
    }
  }

  async function save() {
    state = "saving";
    error = "";
    render();
    try {
      const content = await store(question, pending.file);
      if (destroyed) return;
      localUrls.set(content, URL.createObjectURL(pending.file));
      ignoreValue = true;
      question.value = [{ name: pending.file.name, type: pending.file.type, content, duration: pending.duration }];
      ignoreValue = false;
      pending = null;
      state = "recorded";
    } catch (err) {
      if (destroyed) return;
      error = err.message || t("The recording couldn't be saved. Try again.");
      state = "unsaved";
    }
    render();
  }

  function clear() {
    ignoreValue = true;
    question.clearValue();
    ignoreValue = false;
  }

  root.addEventListener("click", (e) => {
    const button = e.target.closest("button[data-action]");
    if (!button || button.disabled) return;
    const action = button.dataset.action;
    // playing works read-only too (a response on display)
    if (action === "play") {
      if (!audio) return;
      audio.paused ? audio.play().catch(() => {}) : audio.pause();
      return;
    }
    if (readOnly()) return;
    error = "";
    if (action === "record" || action === "rerecord-confirmed") return start();
    if (action === "stop") return finish();
    if (action === "retry") return save();
    if (action === "discard") {
      pending = null;
      settle();
    } else if (action === "rerecord") {
      state = "confirm-rerecord";
    } else if (action === "remove") {
      state = "confirm-remove";
    } else if (action === "remove-confirmed") {
      clear();
      state = "idle";
    } else if (action === "cancel") {
      settle();
    }
    render();
    // keep the keyboard on the recorder after its controls are redrawn
    root.querySelector("button:not([disabled])")?.focus();
  });

  // the answer changed from outside (cleared, loaded, another page): show it, unless a take is under way
  const onValue = () => {
    if (ignoreValue || ["starting", "recording", "saving", "unsaved"].includes(state)) return;
    settle();
    render();
  };
  question.valueChangedCallback = onValue;
  question.readOnlyChangedCallback = () => {
    if (!["starting", "recording", "saving"].includes(state)) {
      settle();
      render();
    }
  };

  settle();
  render();

  return () => {
    destroyed = true;
    if (recorder && recorder.state !== "inactive") recorder.stop();
    release();
    stopPlayback();
    question.valueChangedCallback = undefined;
    question.readOnlyChangedCallback = undefined;
  };
}

const teardowns = new WeakMap();

const widget = {
  name: TYPE,
  title: "Microphone",
  iconName: "icon-microphone",
  widgetIsLoaded: () => true,
  isFit: (question) => question.getType() === TYPE,
  htmlTemplate: '<div class="surveyr-mic"></div>',
  activatedByChanged() {
    if (Serializer.findClass(TYPE)) return;
    Serializer.addClass(TYPE, [{ name: "maxDuration:number", category: "general", default: 300, minValue: 0, displayName: "Time limit (seconds)" }], null, "empty");
    ElementFactory.Instance.registerCustomQuestion?.(TYPE);
  },
  afterRender(question, el) {
    teardowns.get(question)?.();
    const root = el.classList?.contains("surveyr-mic") ? el : el.querySelector(".surveyr-mic") || el;
    teardowns.set(question, mount(question, root));
  },
  willUnmount(question) {
    teardowns.get(question)?.();
    teardowns.delete(question);
  },
  pdfQuestionType: "file",
};

SvgRegistry.registerIconFromSvg?.("microphone", TOOLBOX_ICON);
CustomWidgetCollection.Instance.addCustomWidget(widget, "customtype");

export { TOOLBOX_ICON as microphoneIcon };
