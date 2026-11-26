(() => {
    const normalize = value => value.normalize("NFKD").replace(/\p{M}/gu, "").toLocaleLowerCase();
    for (const select of document.querySelectorAll("select[data-option-search]")) {
        const label = select.closest("label");
        const field = document.createElement("div");
        field.className = "curriculum-option-search";
        label.before(field);
        label.htmlFor = select.id;

        const search = document.createElement("input");
        search.type = "search";
        search.autocomplete = "off";
        search.placeholder = select.dataset.optionSearch;
        search.setAttribute("aria-label", select.dataset.optionSearch);
        search.setAttribute("aria-controls", select.id);

        const status = document.createElement("p");
        status.className = "curriculum-option-search-status";
        status.setAttribute("role", "status");
        field.append(label, search, select, status);

        const filter = () => {
            const terms = normalize(search.value).trim().split(/\s+/).filter(Boolean);
            let matches = 0;
            let choices = 0;
            for (const option of select.options) {
                if (!option.value) continue;
                choices++;
                const text = normalize(option.textContent);
                option.hidden = !terms.every(term => text.includes(term));
                if (!option.hidden) matches++;
            }
            search.disabled = select.disabled || choices === 0;
            status.textContent = !search.disabled && terms.length
                ? matches ? `${matches} ${matches === 1 ? "match" : "matches"}` : "No matching options."
                : "";
        };
        search.addEventListener("input", filter);
        new MutationObserver(filter).observe(select, {
            childList: true, subtree: true, attributes: true, attributeFilter: ["disabled"]
        });
        filter();
    }
})();
