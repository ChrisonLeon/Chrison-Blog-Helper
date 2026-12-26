/* Read-only image viewer. Existing image URLs are relative, same-origin links. */
(() => {
    "use strict";
    const dialog = document.getElementById("image-preview");
    if (!dialog || typeof dialog.showModal !== "function") return; // links still open original
    const cards = [...document.querySelectorAll(".image-card")];
    const links = cards.map(card => card.querySelector(".image-thumb"));
    if (!links.length) return;
    const get = id => document.getElementById(id);
    const stage = get("preview-stage"), status = get("preview-error");
    let img = get("preview-image");
    const title = get("preview-title"), count = get("preview-count"), scaleText = get("preview-scale");
    const prev = get("preview-prev"), next = get("preview-next"), close = get("preview-close");
    const plus = get("preview-zoom-in"), minus = get("preview-zoom-out"), fitBtn = get("preview-fit");
    const original = get("preview-open"), url = get("preview-url"), message = get("preview-message");
    let current = 0, zoom = 1, trigger = null, request = 0;

    function resizeImage() {
        const ready = !img.hidden && img.naturalWidth > 0;
        plus.disabled = !ready || zoom >= 4;
        minus.disabled = !ready || zoom <= 0.5;
        fitBtn.disabled = !ready;
        scaleText.textContent = Math.round(zoom * 100) + "%";
        if (!ready) return;
        const fit = Math.min(1, Math.max(1,stage.clientWidth - 28) / img.naturalWidth,
            Math.max(1,stage.clientHeight - 28) / img.naturalHeight);
        img.style.width = Math.max(1, Math.round(img.naturalWidth * fit * zoom)) + "px";
        img.style.height = "auto";
    }

    function show(index) {
        if (index < 0 || index >= links.length) return;
        current = index; zoom = 1; message.textContent = "";
        const anchor = links[index], href = anchor.href;
        const seq = ++request;
        title.textContent = cards[index].querySelector(".image-name").textContent;
        count.textContent = (index + 1) + " / " + links.length + " · 本页";
        original.href = href; url.value = href;
        prev.disabled = index === 0; next.disabled = index === links.length - 1;
        status.hidden = false; status.textContent = "正在加载原图…";
        img.hidden = true; img.removeAttribute("src"); img.style.width = "";
        resizeImage(); stage.scrollTop = 0; stage.scrollLeft = 0;
        // Preload using a separate Image so a previous slow request cannot overwrite
        // the current selection's loading/error state.
        const loader = new Image();
        loader.onload = () => {
            if (seq !== request || !dialog.open) return;
            loader.id = "preview-image"; loader.alt = "原图预览";
            img.replaceWith(loader); img = loader;
            img.hidden = false; status.hidden = true;
            resizeImage();
        };
        loader.onerror = () => {
            if (seq !== request || !dialog.open) return;
            img.hidden = true; status.hidden = false;
            status.textContent = "原图加载失败，可尝试在新窗口打开。";
            resizeImage();
        };
        loader.src = href;
    }

    cards.forEach((card, index) => {
        const thumbnail = card.querySelector(".image-thumb img");
        const fallback = card.querySelector(".image-thumb-fallback");
        const failed = () => { thumbnail.hidden = true; fallback.hidden = false; };
        thumbnail.addEventListener("error", failed);
        if (thumbnail.complete && !thumbnail.naturalWidth) failed();
        card.querySelectorAll("[data-image-preview]").forEach(anchor => {
            anchor.addEventListener("click", event => {
                if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                trigger = anchor; dialog.showModal();
                show(index); close.focus();
            });
        });
    });

    prev.addEventListener("click", () => show(current - 1));
    next.addEventListener("click", () => show(current + 1));
    close.addEventListener("click", () => dialog.close());
    plus.addEventListener("click", () => { zoom = Math.min(4, zoom * 1.25); resizeImage(); });
    minus.addEventListener("click", () => { zoom = Math.max(0.5, zoom / 1.25); resizeImage(); });
    fitBtn.addEventListener("click", () => { zoom = 1; resizeImage(); stage.scrollTop = stage.scrollLeft = 0; });
    dialog.addEventListener("keydown", event => {
        if (event.target === url) return;
        if (event.key === "ArrowLeft") { event.preventDefault(); show(current - 1); }
        if (event.key === "ArrowRight") { event.preventDefault(); show(current + 1); }
    });
    dialog.addEventListener("close", () => {
        request++; img.removeAttribute("src"); img.hidden = true;
        if (trigger) trigger.focus();
    });
    dialog.addEventListener("click", event => {
        if (event.target !== dialog) return;
        const r = dialog.getBoundingClientRect();
        if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) dialog.close();
    });
    get("preview-copy").addEventListener("click", async () => {
        try {
            if (!navigator.clipboard) throw new Error("Clipboard unavailable");
            const copied = url.value;
            await navigator.clipboard.writeText(copied);
            if (url.value === copied && dialog.open) message.textContent = "链接已复制";
        } catch (_) {
            url.focus(); url.select();
            message.textContent = "请复制已选中的链接";
        }
    });
    window.addEventListener("resize", () => { if (dialog.open) resizeImage(); });
})();
