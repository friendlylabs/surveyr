/**
 * pages/account.js — on every signed-in page (layouts/app): the password confirmation that sensitive actions need, and
 * the sidebar's QR button that signs the Collect app in.
 *
 * Sensitive actions sit behind Laravel's password.confirm middleware, which answers 423 once the confirmation has
 * lapsed (auth.password_timeout). pcAccount.guarded(action) runs an action; on a 423 it opens #confirmPassword
 * (layouts/partials/confirm-password) and runs the same action again once the password is confirmed, so nobody leaves
 * the page. pages/profile.js builds its security sections on the same two helpers:
 *   pcAccount.call(url, options)       fetch: a 423 throws one that guarded() catches; other failures throw the server's message
 *   pcAccount.guarded(action, button)  run, asking for the password first when needed; button shows the loading state
 *
 * The QR button ([data-collect-connect]) asks for a sign-in code (its URL in data-collect-connect) and shows it in
 * #deviceCode (layouts/partials/collect-code) with a countdown, and a new one once it runs out. On the profile, closing
 * it reloads, so a device that just signed in shows among the sessions.
 */
(function () {
  const confirmModal = document.getElementById("confirmPassword");
  if (!confirmModal) return;

  /* ---------- password confirmation ---------- */
  let pending = null;
  const confirmForm = confirmModal.querySelector("form");
  confirmForm.removeAttribute("onsubmit");
  confirmForm.addEventListener("submit", (e) =>
    submitForm(e, (data, response) => {
      if (!(response.ok && data.success)) return toast.error({ message: data.message });
      const retry = pending; // before close: pc:close drops the pending action
      pcModal.close("confirmPassword");
      if (retry) retry();
    })
  );
  confirmModal.addEventListener("pc:close", () => (pending = null));

  class ConfirmRequired extends Error {}

  /** Fetch that turns a 423 into ConfirmRequired; anything else not ok becomes an Error with the server's message. */
  async function call(url, options = {}) {
    const res = await pc.jsonFetch(url, options);
    if (res.status === 423) throw new ConfirmRequired();
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      const err = new Error(data.message || pc.t("Something went wrong. Try again."));
      err.data = data;
      throw err;
    }
    return data;
  }

  /** Run action(); a 423 asks for the password, then runs it again. button (optional) shows the loading state. */
  async function guarded(action, button) {
    if (button) buttonState(button, "loading");
    try {
      return await action();
    } catch (err) {
      if (err instanceof ConfirmRequired || err.confirmRequired) {
        pending = () => guarded(action, button);
        pcModal.open("confirmPassword");
        return;
      }
      if (err.name === "NotAllowedError" || err.name === "AbortError") return; // passkey prompt dismissed
      toast.error({ message: err.message });
    } finally {
      if (button && document.body.contains(button)) buttonState(button, "reset");
    }
  }

  window.pcAccount = { call, guarded };

  /* ---------- Collect app sign-in code ---------- */
  const codeModal = document.getElementById("deviceCode");
  if (!codeModal) return;
  const qr = codeModal.querySelector("[data-device-qr]");
  const expiry = codeModal.querySelector("[data-device-expiry]");
  const renew = codeModal.querySelector('[data-device-action="renew"]');
  let codeUrl = null;
  let timer = null;

  /** Counts the code down; once it's gone, offers a new one. */
  function countDown(seconds) {
    clearInterval(timer);
    const ends = Date.now() + seconds * 1000;
    const tick = () => {
      const left = Math.max(0, Math.round((ends - Date.now()) / 1000));
      qr.classList.toggle("opacity-20", left === 0);
      renew.hidden = left > 0;
      expiry.textContent = left > 0 ? pc.t("Works once, for :time", { time: `${Math.floor(left / 60)}:${String(left % 60).padStart(2, "0")}` }) : pc.t("This code has expired.");
      if (left === 0) clearInterval(timer);
    };
    tick();
    timer = setInterval(tick, 1000);
  }

  /** Asks for a new code and shows it. */
  function showCode(button) {
    return guarded(async () => {
      const data = await call(codeUrl, { method: "POST" });
      qr.innerHTML = data.qr;
      countDown(data.expiresIn);
      if (!pcModal.isOpen("deviceCode")) pcModal.open("deviceCode");
    }, button);
  }

  document.addEventListener("click", (e) => {
    const button = e.target.closest("[data-collect-connect]");
    if (!button) return;
    e.preventDefault();
    codeUrl = button.dataset.collectConnect;
    window.pcSidebar?.close();
    showCode(button);
  });
  renew.addEventListener("click", () => showCode(renew));
  codeModal.addEventListener("pc:close", () => {
    clearInterval(timer);
    qr.innerHTML = "";
    if (document.getElementById("profilePage")) location.reload();
  });
})();
