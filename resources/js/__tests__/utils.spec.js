import { describe, expect, it } from 'vitest';
import { sanitizeHtml, renderVariables, unresolvedPlaceholders, escapeHtml } from '@/utils/sanitize';
import { fmtNumber, fmtDuration, fmtBytes, scoreTone, initials, fmtRelative, logoColor } from '@/utils/format';
import { meta, COMMERCIAL_STATUS } from '@/utils/labels';

describe('sanitizeHtml', () => {
    it('removes scripts, event handlers, unsafe links and unknown tags', () => {
        const out = sanitizeHtml('<p onclick="x()">Hi <strong>you</strong><script>alert(1)</script><img src=x onerror=1></p><a href="javascript:alert(1)">bad</a><a href="https://ok.example" style="color:red">ok</a><div><span>kept text</span></div>');
        expect(out).not.toMatch(/script|onclick|onerror|<img|javascript:|style=|<div|<span/);
        expect(out).toContain('<strong>you</strong>');
        expect(out).toContain('href="https://ok.example"');
        expect(out).toContain('rel="noopener noreferrer"');
        expect(out).toContain('kept text');
    });
});

describe('renderVariables', () => {
    it('replaces known values with escaping and highlights missing ones', () => {
        const html = renderVariables('<p>Ciao {{company_name}} {{website_score}} [Nome]</p>', { company_name: 'Bar <Sole>', website_score: null });
        expect(html).toContain('Bar &lt;Sole&gt;');
        expect(html).toContain('<mark class="ph" title="Variable without value">{{website_score}}</mark>');
        expect(html).toContain('<mark class="ph" title="Placeholder to fill">[Nome]</mark>');
    });
    it('sanitizes the signature variable', () => {
        expect(renderVariables('{{signature}}', { signature: '<p>Giulia<script>x</script></p>' })).toBe('<p>Giulia</p>');
    });
    it('lists unresolved placeholders', () => {
        expect(unresolvedPlaceholders('<p>{{ company_name }} and [Telefono]</p>')).toEqual(['{{ company_name }}', '[Telefono]']);
        expect(unresolvedPlaceholders('<p>All good</p>')).toEqual([]);
    });
    it('escapes html', () => expect(escapeHtml('<a href="x">\'')).toBe('&lt;a href=&quot;x&quot;&gt;&#39;'));
});

describe('format helpers', () => {
    it('formats values without inventing data', () => {
        expect(fmtNumber(null)).toBe('—');
        expect(fmtNumber(1234)).toBe('1,234');
        expect(fmtDuration(850)).toBe('850 ms');
        expect(fmtDuration(4200)).toBe('4.2 s');
        expect(fmtDuration(null)).toBe('—');
        expect(fmtBytes(2048)).toBe('2.0 KB');
        expect(fmtRelative(null)).toBe('Never');
    });
    it('maps scores to tones', () => {
        expect(scoreTone(null)).toBe('neutral');
        expect(scoreTone(30)).toBe('danger');
        expect(scoreTone(55)).toBe('warning');
        expect(scoreTone(90)).toBe('success');
    });
    it('initials and stable colors', () => {
        expect(initials('Trattoria Da Mario')).toBe('TD');
        expect(logoColor('x')).toBe(logoColor('x'));
    });
    it('label metadata falls back safely', () => {
        expect(meta(COMMERCIAL_STATUS, 'in_review').label).toBe('In Review');
        expect(meta(COMMERCIAL_STATUS, 'weird')).toEqual({ label: 'weird', tone: 'neutral' });
    });
});
