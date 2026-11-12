const ALLOWED = new Set(['P', 'BR', 'STRONG', 'B', 'EM', 'I', 'U', 'UL', 'OL', 'LI', 'A', 'BLOCKQUOTE']);

/**
 * Client-side whitelist sanitizer used for the live preview and editor paste.
 * The server sanitizes again on save (symfony/html-sanitizer); this is not a security boundary.
 */
export function sanitizeHtml(html) {
    const tpl = document.createElement('template');
    tpl.innerHTML = String(html ?? '');
    const walk = (node) => {
        [...node.childNodes].forEach((child) => {
            if (child.nodeType === Node.COMMENT_NODE) { child.remove(); return; }
            if (child.nodeType !== Node.ELEMENT_NODE) return;
            if (['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'LINK', 'META', 'IMG', 'SVG', 'FORM'].includes(child.tagName)) { child.remove(); return; }
            walk(child);
            if (!ALLOWED.has(child.tagName)) {
                const parent = child.parentNode;
                while (child.firstChild) parent.insertBefore(child.firstChild, child);
                child.remove();
                return;
            }
            [...child.attributes].forEach((attr) => {
                const keep = child.tagName === 'A' && attr.name === 'href' && /^(https?:|mailto:)/i.test(attr.value.trim());
                if (!keep) child.removeAttribute(attr.name);
            });
            if (child.tagName === 'A') { child.setAttribute('rel', 'noopener noreferrer'); child.setAttribute('target', '_blank'); }
        });
    };
    walk(tpl.content);
    return tpl.innerHTML;
}

/** Replace {{variables}} for the preview and highlight unresolved ones. */
export function renderVariables(html, values) {
    return String(html ?? '').replace(/\{\{\s*([a-z_]+)\s*\}\}/g, (m, key) => {
        const v = values?.[key];
        if (v === null || v === undefined || v === '') return `<mark class="ph" title="Variable without value">${m}</mark>`;
        return key === 'signature' ? sanitizeHtml(v) : escapeHtml(v);
    }).replace(/\[([^\]<>]{2,40})\]/g, '<mark class="ph" title="Placeholder to fill">[$1]</mark>');
}

export function escapeHtml(text) {
    return String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

export function unresolvedPlaceholders(html) {
    const text = String(html ?? '').replace(/<[^>]*>/g, ' ');
    return [...new Set([...(text.match(/\{\{\s*[a-z_]+\s*\}\}/g) ?? []), ...(text.match(/\[[^\]<>]{2,40}\]/g) ?? [])])];
}
