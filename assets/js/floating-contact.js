(() => {
  const topButton = document.getElementById("back-to-top");
  const contact = document.getElementById("wechat-contact");
  const toggle = document.getElementById("wechat-toggle");
  const panel = document.getElementById("wechat-contact-panel");
  const copy = document.getElementById("wechat-copy");
  const id = document.getElementById("wechat-contact-id");
  const status = document.getElementById("wechat-contact-status");

  if (topButton) {
    let framePending = false;
    const update = () => {
      framePending = false;
      const pageHeight = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
      const threshold = Math.min(160, Math.max(12, pageHeight * 0.2));
      topButton.hidden = window.scrollY < threshold;
    };
    const schedule = () => {
      if (!framePending) {
        framePending = true;
        window.requestAnimationFrame(update);
      }
    };
    window.addEventListener("scroll", schedule, { passive: true });
    window.addEventListener("resize", schedule);
    window.addEventListener("pageshow", schedule);
    topButton.addEventListener("click", () => {
      const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      window.scrollTo({ top: 0, behavior: reduceMotion ? "instant" : "smooth" });
    });
    update();
  }

  if (!contact || !toggle || !panel || !copy || !id || !status) return;
  const setOpen = (open, refocus = false) => {
    panel.hidden = !open;
    toggle.setAttribute("aria-expanded", String(open));
    if (!open) {
      status.textContent = "";
      if (refocus) toggle.focus();
    }
  };
  toggle.addEventListener("click", () => setOpen(panel.hidden));
  document.addEventListener("click", (event) => {
    if (!panel.hidden && !contact.contains(event.target)) setOpen(false);
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !panel.hidden) setOpen(false, true);
  });

  copy.addEventListener("click", async () => {
    let copied = false;
    const value = id.textContent.trim();
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(value);
        copied = true;
      }
    } catch (_) { /* Selectable fallback below. */ }
    if (!copied) {
      try {
        const selection = window.getSelection();
        const range = document.createRange();
        range.selectNodeContents(id);
        selection.removeAllRanges();
        selection.addRange(range);
        copied = Boolean(document.execCommand("copy"));
        if (copied) selection.removeAllRanges();
      } catch (_) { /* Keep the visible ID available for manual copying. */ }
    }
    status.textContent = copied ? "Copied" : "Select and copy the ID.";
  });
})();
