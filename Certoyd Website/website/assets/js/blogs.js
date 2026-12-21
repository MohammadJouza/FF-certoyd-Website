(() => {
  const grid = document.querySelector("#blog-grid");
  const status = document.querySelector("#blog-status");
  const retry = document.querySelector(".blog-retry");
  const retryButton = document.querySelector("#blog-retry-button");
  if (!grid || !status || !retry || !retryButton) return;

  function message(value, showRetry = false) {
    status.textContent = value;
    status.hidden = false;
    retry.hidden = !showRetry;
    grid.hidden = true;
    grid.replaceChildren();
  }

  function safeLinkedIn(value) {
    try {
      const url = new URL(value);
      const host = url.hostname.toLowerCase();
      if (url.protocol !== "https:" || url.username || url.password || url.port ||
          !(host === "linkedin.com" || host.endsWith(".linkedin.com") || host === "lnkd.in")) return null;
      return url.href;
    } catch (_) { return null; }
  }

  function validDate(value) {
    if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const d = new Date(value + "T00:00:00Z");
    return !Number.isNaN(d.valueOf()) && d.toISOString().slice(0, 10) === value;
  }

  function dateLabel(value) {
    return new Intl.DateTimeFormat("en-GB", {
      day: "2-digit", month: "short", year: "numeric", timeZone: "UTC"
    }).format(new Date(value + "T00:00:00Z"));
  }
  function element(tag, cls, value) {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (value !== undefined) node.textContent = value;
    return node;
  }
  function card(post) {
    const box = element("article", "blog-card");
    const image = element("img", "blog-card-image");
    image.src = "api/image.php?name=" + encodeURIComponent(post.image);
    image.alt = typeof post.alt === "string" && post.alt.trim() ? post.alt : post.title;
    image.loading = "lazy";
    image.decoding = "async";
    image.width = 960;
    image.height = 540;
    const body = element("div", "blog-card-body");
    const time = element("time", "blog-card-date", dateLabel(post.date));
    time.dateTime = post.date;
    const title = element("h2", "", post.title);
    const text = element("p", "", post.paragraph);
    const read = element("a", "blog-read-more", "Read more");
    read.href = safeLinkedIn(post.linkedin);
    read.target = "_blank";
    read.rel = "noopener noreferrer";
    const arrow = element("span", "", "↗");
    arrow.setAttribute("aria-hidden", "true");
    read.append(arrow);
    body.append(time, title, text, read);
    box.append(image, body);
    return box;
  }
  function isPost(post) {
    return post && typeof post.title === "string" && typeof post.paragraph === "string" &&
      validDate(post.date) && typeof post.image === "string" &&
      /^[a-f0-9]{32}\.(jpg|png|webp)$/.test(post.image) && !!safeLinkedIn(post.linkedin);
  }
  async function load() {
    if (location.protocol === "file:") {
      message("No news published yet.");
      return;
    }
    message("Loading news…");
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 12000);
    try {
      const response = await fetch("api/blogs.php", {
        method: "GET", credentials: "same-origin", cache: "no-store", signal: controller.signal,
        headers: { Accept: "application/json" }
      });
      if (!response.ok) throw new Error("News unavailable");
      const data = await response.json();
      if (!Array.isArray(data.posts)) throw new Error("Invalid news data");
      const posts = data.posts.filter(isPost).sort((a,b) =>
        b.date.localeCompare(a.date) || String(b.createdAt || "").localeCompare(String(a.createdAt || ""))
      );
      if (!posts.length) {
        message("No news published yet.");
        return;
      }
      grid.replaceChildren(...posts.map(card));
      grid.hidden = false;
      status.hidden = true;
      retry.hidden = true;
    } catch (_) {
      message("News is currently unavailable. Please try again later.", true);
    } finally { clearTimeout(timeout); }
  }
  retryButton.addEventListener("click", load);
  load();
})();
