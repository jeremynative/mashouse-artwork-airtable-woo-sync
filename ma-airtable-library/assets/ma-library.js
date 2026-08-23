(function () {
  const css = `
    .ma-library { color: #1f1b18; font-family: inherit; }
    .ma-library, .ma-library * { box-sizing: border-box; }
    .ma-library__search { background: #fff; border: 1px solid #dcc8bf; display: grid; gap: .75rem; grid-template-columns: minmax(0, 1fr) auto; margin: 0 0 1.25rem; padding: .75rem; }
    .ma-library__search input { border: 1px solid #bda69b; border-radius: 4px; font: inherit; min-height: 3rem; padding: .75rem .9rem; width: 100%; }
    .ma-library__search button { background: #8f2119; border: 0; border-radius: 4px; color: #fff; cursor: pointer; font: inherit; font-weight: 700; min-height: 3rem; padding: .75rem 1.15rem; }
    .ma-library__status { margin: 0 0 1rem; min-height: 1.4rem; }
    .ma-library__grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); }
    .ma-library-card { background: #fff; border: 1px solid #dcc8bf; border-radius: 6px; display: grid; gap: 1rem; grid-template-columns: 132px minmax(0, 1fr); min-height: 218px; min-width: 0; overflow-wrap: break-word; padding: 1rem; word-break: normal; }
    .ma-library-card__cover { aspect-ratio: 2 / 3; background: #eadbd3; border-radius: 3px; box-shadow: 0 8px 18px rgba(31, 27, 24, .14); object-fit: contain; width: 132px; }
    .ma-library-card__cover--fallback { align-items: flex-end; background: linear-gradient(160deg, #8f2119, #2a1f1c); color: #fffdfa; display: flex; font-size: .8rem; font-weight: 700; line-height: 1.2; overflow: hidden; padding: .75rem; }
    .ma-library-card__cover--fallback span { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 5; overflow: hidden; }
    .ma-library-card__title { font-size: 1.05rem; line-height: 1.25; margin: 0 0 .25rem; min-width: 0; overflow-wrap: break-word; word-break: normal; }
    .ma-library-card__title a { color: #8f2119; text-decoration-thickness: 1px; text-underline-offset: 3px; }
    .ma-library-card__meta, .ma-library-card__description, .ma-library-card__themes, .ma-library-card__tags { font-size: .9rem; line-height: 1.35; margin: .25rem 0 0; overflow-wrap: break-word; word-break: normal; }
    .ma-library-card__meta a { color: #8f2119; font-weight: 700; text-decoration-thickness: 1px; text-underline-offset: 2px; }
    .ma-library-card__description { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; overflow: hidden; }
    .ma-library-card__themes { color: #8f2119; font-weight: 700; }
    .ma-library-card__themes a, .ma-library-card__tags a { color: inherit; text-decoration-thickness: 1px; text-underline-offset: 2px; }
    .ma-library-card__tags { color: #625950; }
    @media (max-width: 760px) { .ma-library__search, .ma-library-card { grid-template-columns: minmax(0, 1fr); } .ma-library__grid { grid-template-columns: minmax(0, 1fr); } .ma-library-card { width: 100%; } .ma-library-card__cover { width: min(160px, 52vw); } }
  `;

  if (!document.getElementById("ma-library-runtime-css")) {
    const style = document.createElement("style");
    style.id = "ma-library-runtime-css";
    style.textContent = css;
    document.head.appendChild(style);
  }

  function card(item) {
    item = cleanItem(item);
    const cover = item.coverUrl
      ? `<img class="ma-library-card__cover" src="${escapeAttr(item.coverUrl)}" alt="${escapeAttr(item.title)} cover" loading="lazy" data-title="${escapeAttr(item.title)}" data-author="${escapeAttr(item.author)}">`
      : fallbackCover(item);
    const title = item.catalogUrl
      ? `<a href="${escapeAttr(item.catalogUrl)}">${escapeHtml(item.title)}</a>`
      : escapeHtml(item.title);
    const themes = Array.isArray(item.aiTags) && item.aiTags.length
      ? `<p class="ma-library-card__themes">${tagLinks(item.aiTags.slice(0, 5))}</p>`
      : "";
    const authorUrl = normalizeLibraryAuthorUrl(item.authorUrl);
    const author = item.author && item.authorUrl
      ? `<a href="${escapeAttr(authorUrl)}">${escapeHtml(item.author)}</a>`
      : escapeHtml(item.author);
    const meta = [author, escapeHtml(item.date)].filter(Boolean).join(" - ");

    return `
      <article class="ma-library-card">
        ${cover}
        <div>
          <h3 class="ma-library-card__title">${title}</h3>
          ${meta ? `<p class="ma-library-card__meta">${meta}</p>` : ""}
          ${item.description ? `<p class="ma-library-card__description">${escapeHtml(item.description)}</p>` : ""}
          ${item.note ? `<p class="ma-library-card__description">${escapeHtml(item.note)}</p>` : ""}
          ${themes}
        </div>
      </article>
    `;
  }

  async function fetchItems(path) {
    const response = await fetch(MaLibrary.restUrl + path);
    if (!response.ok) throw new Error("Library request failed");
    const body = await response.json();
    return body.items || [];
  }

  function render(container, items, limit) {
    const grid = container.querySelector(".ma-library__grid");
    grid.innerHTML = items.slice(0, limit || items.length).map(card).join("");
    attachCoverFallbacks(grid);
  }

  function fallbackCover(item) {
    item = cleanItem(item);
    return `<div class="ma-library-card__cover ma-library-card__cover--fallback" role="img" aria-label="${escapeAttr(item.title)}"><span>${escapeHtml([item.title, item.author].filter(Boolean).join(" - "))}</span></div>`;
  }

  function attachCoverFallbacks(grid) {
    grid.querySelectorAll("img.ma-library-card__cover").forEach((img) => {
      img.addEventListener("error", () => {
        const div = document.createElement("div");
        div.className = "ma-library-card__cover ma-library-card__cover--fallback";
        div.setAttribute("role", "img");
        div.setAttribute("aria-label", img.dataset.title || "Book cover");
        const span = document.createElement("span");
        span.textContent = [img.dataset.title, img.dataset.author].filter(Boolean).join(" - ");
        div.appendChild(span);
        img.replaceWith(div);
      }, { once: true });
    });
  }

  document.querySelectorAll("[data-ma-library-search]").forEach((container) => {
    const form = container.querySelector("form");
    const input = container.querySelector("input");
    const status = container.querySelector(".ma-library__status");

    async function search(query) {
      status.textContent = query ? "Searching..." : "Loading library highlights...";
      const path = query ? `search?q=${encodeURIComponent(query)}` : "highlights";
      const items = await fetchItems(path);
      render(container, items);
      status.textContent = items.length ? `${items.length} result${items.length === 1 ? "" : "s"} shown` : "No matching books found.";
    }

    form.addEventListener("submit", (event) => {
      event.preventDefault();
      search(input.value.trim()).catch(() => {
        status.textContent = "The library search is unavailable right now.";
      });
    });

    search("").catch(() => {
      status.textContent = "";
    });
  });

  document.querySelectorAll("[data-ma-library-highlights]").forEach((container) => {
    const limit = Number(container.getAttribute("data-limit")) || 6;
    fetchItems("highlights").then((items) => render(container, items, limit)).catch(() => {});
  });

  document.querySelectorAll("[data-ma-library-tag]").forEach((container) => {
    const tag = container.getAttribute("data-ma-library-tag") || "";
    const status = container.querySelector(".ma-library__status");
    status.textContent = "Loading books...";
    fetchItems(`tag/${encodeURIComponent(tag)}`).then((items) => {
      render(container, items);
      status.textContent = items.length ? `${items.length} book${items.length === 1 ? "" : "s"} shown` : "No books found for this library tag.";
    }).catch(() => {
      status.textContent = "This library tag is unavailable right now.";
    });
  });

  document.querySelectorAll("[data-ma-library-author]").forEach((container) => {
    const author = container.getAttribute("data-ma-library-author") || "";
    const status = container.querySelector(".ma-library__status");
    status.textContent = "Loading books...";
    fetchItems(`author/${encodeURIComponent(author)}`).then((items) => {
      render(container, items);
      status.textContent = items.length ? `${items.length} book${items.length === 1 ? "" : "s"} shown` : "No books found for this author.";
    }).catch(() => {
      status.textContent = "This library author page is unavailable right now.";
    });
  });

  document.querySelectorAll("[data-ma-library-home-carousel]").forEach((carousel) => {
    placeHomeCarousel(carousel);
    carousel.hidden = false;

    const slides = Array.from(carousel.querySelectorAll(".ma-library-home-slide"));
    if (!slides.length) return;

    let current = Math.max(0, slides.findIndex((slide) => slide.classList.contains("is-active")));
    let timer = null;

    function show(index) {
      current = (index + slides.length) % slides.length;
      slides.forEach((slide, slideIndex) => {
        slide.classList.toggle("is-active", slideIndex === current);
      });
    }

    function restart() {
      window.clearInterval(timer);
      timer = window.setInterval(() => show(current + 1), 5200);
    }

    carousel.querySelector("[data-ma-library-carousel-prev]")?.addEventListener("click", () => {
      show(current - 1);
      restart();
    });
    carousel.querySelector("[data-ma-library-carousel-next]")?.addEventListener("click", () => {
      show(current + 1);
      restart();
    });

    show(current);
    restart();
  });

  document.querySelectorAll("[data-ma-library-checkout]").forEach((container) => {
    const form = container.querySelector("form");
    const message = container.querySelector(".ma-library-checkout__message");
    const bookInput = form?.querySelector('input[name="book"]');
    const suggestions = container.querySelector(".ma-library-checkout__suggestions");
    let selected = {
      postId: Number(container.getAttribute("data-post-id")) || 0,
      title: container.getAttribute("data-book-title") || "",
    };
    let searchTimer = null;

    if (bookInput && suggestions) {
      bookInput.addEventListener("input", () => {
        selected = { postId: 0, title: bookInput.value.trim() };
        window.clearTimeout(searchTimer);
        if (bookInput.value.trim().length < 2) {
          suggestions.hidden = true;
          suggestions.innerHTML = "";
          return;
        }
        searchTimer = window.setTimeout(async () => {
          try {
            const items = await fetchItems(`checkout-search?q=${encodeURIComponent(bookInput.value.trim())}`);
            suggestions.innerHTML = items.map((item) => {
              item = cleanItem(item);
              return `
              <button type="button" data-post-id="${escapeAttr(item.postId)}" data-title="${escapeAttr(item.title)}" data-status="${escapeAttr(item.status)}">
                <span>${escapeHtml(item.title)}</span>
                <small>${escapeHtml([item.author, item.status].filter(Boolean).join(" - "))}</small>
              </button>
            `;
            }).join("");
            suggestions.hidden = !items.length;
          } catch {
            suggestions.hidden = true;
          }
        }, 250);
      });

      suggestions.addEventListener("click", (event) => {
        const button = event.target.closest("button[data-post-id]");
        if (!button) return;
        selected = {
          postId: Number(button.getAttribute("data-post-id")) || 0,
          title: button.getAttribute("data-title") || "",
        };
        bookInput.value = selected.title;
        suggestions.hidden = true;
      });
    }

    form?.addEventListener("submit", async (event) => {
      event.preventDefault();
      const submit = form.querySelector('button[type="submit"]');
      const data = new FormData(form);
      const payload = {
        postId: selected.postId,
        title: selected.title || String(data.get("book") || ""),
        name: String(data.get("name") || ""),
        email: String(data.get("email") || ""),
		website: String(data.get("website") || ""),
		physicalConfirmation: String(data.get("physical_confirmation") || ""),
        turnstileToken: String(data.get("cf-turnstile-response") || ""),
      };
	  if (payload.physicalConfirmation !== "physical_book_in_hand") {
		message.textContent = "Please confirm that you are at Ma's House and have the physical book in hand.";
		return;
	  }
      if (MaLibrary.turnstileSiteKey && !payload.turnstileToken) {
        message.textContent = "Please wait for the quick security check, then try again.";
        return;
      }
      message.textContent = "Saving checkout...";
      submit.disabled = true;
      try {
        const response = await fetch(MaLibrary.restUrl + "checkout", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(payload),
        });
        const body = await response.json();
        if (!response.ok) throw new Error(body.message || "Checkout failed");
        message.textContent = body.message || "Checkout saved.";
        submit.textContent = "Physical Book Checked Out";
        submit.disabled = true;
      } catch (error) {
        message.textContent = error.message || "The checkout could not be saved.";
        submit.disabled = false;
        if (window.turnstile) window.turnstile.reset();
      }
    });
  });

  function placeHomeCarousel(carousel) {
    const headings = Array.from(document.querySelectorAll("h1, h2, h3, h4"));
    const shinnecockHeading = headings.find((heading) => /now available:\s*shinnecock speaks/i.test(heading.textContent || ""));
    const targetSection = shinnecockHeading?.closest(".elementor-section, .elementor-top-section, section, .elementor-element");
    if (targetSection?.parentNode) {
      targetSection.parentNode.insertBefore(carousel, targetSection);
    }
  }

  function tagLinks(tags) {
    return tags.map((tag) => {
      tag = decodeEntities(tag);
      return `<a href="/library/tags/${slugify(tag)}/">${escapeHtml(tag)}</a>`;
    }).join(", ");
  }

  function slugify(value) {
    return String(value || "")
      .toLowerCase()
      .normalize("NFKD")
      .replace(/[\u0300-\u036f]/g, "")
      .replace(/[^a-z0-9]+/g, "-")
      .replace(/^-+|-+$/g, "");
  }

  function escapeHtml(value) {
    return String(value || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function escapeAttr(value) {
    return escapeHtml(value).replace(/`/g, "&#096;");
  }

  function cleanItem(item) {
    const clean = { ...item };
    ["title", "author", "date", "description", "note", "status"].forEach((key) => {
      clean[key] = decodeEntities(clean[key]);
    });
    if (Array.isArray(clean.aiTags)) clean.aiTags = clean.aiTags.map(decodeEntities);
    if (Array.isArray(clean.tags)) clean.tags = clean.tags.map(decodeEntities);
    clean.authorUrl = normalizeLibraryAuthorUrl(clean.authorUrl);
    return clean;
  }

  function normalizeLibraryAuthorUrl(value) {
    return String(value || "").replace("/library/author/", "/library/authors/");
  }

  function decodeEntities(value) {
    const textarea = document.createElement("textarea");
    let text = String(value || "");
    for (let i = 0; i < 3; i += 1) {
      textarea.innerHTML = text;
      const decoded = textarea.value;
      if (decoded === text) break;
      text = decoded;
    }
    return text.replace(/\s+/g, " ").trim();
  }
})();

