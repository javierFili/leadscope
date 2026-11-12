import { intlLocale, t } from '@/i18n';

export function fmtNumber(n, digits = 0) {
    if (n === null || n === undefined || Number.isNaN(Number(n))) return '—';
    return Number(n).toLocaleString(intlLocale(), { maximumFractionDigits: digits, minimumFractionDigits: 0 });
}

export function fmtDate(iso, withTime = false) {
    if (!iso) return '—';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return '—';
    return d.toLocaleDateString(intlLocale(), { day: '2-digit', month: 'short', year: 'numeric', ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}) });
}

export function fmtRelative(iso, now = Date.now()) {
    if (!iso) return t('Never');
    const diff = (new Date(iso).getTime() - now) / 1000;
    const abs = Math.abs(diff);
    const rtf = new Intl.RelativeTimeFormat(intlLocale(), { numeric: 'auto' });
    const units = [['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60]];
    for (const [unit, secs] of units) {
        if (abs >= secs) return rtf.format(Math.round(diff / secs), unit);
    }
    return t('just now');
}

export function fmtDuration(ms) {
    if (ms === null || ms === undefined) return '—';
    if (ms < 1000) return `${ms} ms`;
    const s = ms / 1000;
    return s < 60 ? `${s.toFixed(1)} s` : `${Math.floor(s / 60)}m ${Math.round(s % 60)}s`;
}

export function fmtBytes(bytes) {
    if (!bytes && bytes !== 0) return '—';
    const units = ['B', 'KB', 'MB', 'GB'];
    let i = 0; let v = bytes;
    while (v >= 1024 && i < units.length - 1) { v /= 1024; i++; }
    return `${v.toFixed(i ? 1 : 0)} ${units[i]}`;
}

/** success | warning | danger tone for a 0-100 quality score (higher is better). */
export function scoreTone(score) {
    if (score === null || score === undefined) return 'neutral';
    if (score >= 70) return 'success';
    if (score >= 40) return 'warning';
    return 'danger';
}

/** Deterministic colour for company avatars. */
export function logoColor(text = '') {
    const palette = ['#2563EB', '#0D9488', '#7C3AED', '#DB2777', '#EA580C', '#16A34A', '#0891B2', '#4F46E5'];
    let h = 0;
    for (const ch of String(text)) h = (h * 31 + ch.charCodeAt(0)) >>> 0;
    return palette[h % palette.length];
}

export function initials(text = '') {
    return String(text).split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
}
