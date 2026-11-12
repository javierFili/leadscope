import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { reactive } from 'vue';
import EvidenceList from '@/Components/assessments/EvidenceList.vue';
import AssessmentOverview from '@/Components/assessments/AssessmentOverview.vue';
import AssessmentTab from '@/Pages/Leads/Partials/AssessmentTab.vue';
import CommercialTab from '@/Pages/Leads/Partials/CommercialTab.vue';

const get = vi.fn();
const post = vi.fn();
vi.mock('@/utils/http', () => ({
    http: { get: (...a) => get(...a), post: (...a) => post(...a) },
    apiCall: async (fn) => { try { const { data } = await fn({ get, post }); return data ?? {}; } catch { return null; } },
    errorMessage: (e) => e?.message ?? 'error',
}));

const company = { uuid: 'c1', website: 'https://www.trattoria.example', website_domain: 'trattoria.example' };
const provideLead = (state = {}) => ({ global: { provide: { lead: { company, state: reactive({ ai: null, reports: [], ...state }), reload: vi.fn() } }, stubs: { Teleport: true } } });

const finding = (o) => ({ id: Math.random(), code: 'x', category: 'tls', analyzer: 'tls', analyzer_version: '1.0', status: 'detected', severity: 'high', confidence: 1, title: 'Problem', description: 'Desc', recommendation: 'Fix it', evidence: { days_left: -3 }, affected: 'www.trattoria.example', reference: null, detected_at: '2026-11-12T10:00:00Z', ...o });
const assessment = (o = {}) => ({
    uuid: 'a1', type: 'security', status: 'completed', score: 62, coverage: 85.7, confidence: 0.81, stale: false, scoring_version: '1.0', profile_version: 1,
    summary: { by_severity: { critical: 1, high: 0, medium: 2, low: 0, info: 1 } }, created_at: '2026-11-12T10:00:00Z', finished_at: '2026-11-12T10:01:00Z',
    categories: [{ key: 'tls', label: 'HTTPS & TLS' }, { key: 'reputation', label: 'Reputation' }],
    breakdown: [{ factor: 'tls', label: 'HTTPS & TLS', value: 30, weight: 25, available: true }, { factor: 'reputation', label: 'Reputation', value: null, weight: 10, available: false }],
    runs: [{ analyzer: 'tls', version: '1.0', status: 'completed' }, { analyzer: 'reputation', version: '1.0', status: 'not_configured', message: 'No provider' }],
    findings: [finding({ title: 'TLS certificate expired', severity: 'critical' }), finding({ id: 2, status: 'not_configured', severity: 'info', title: 'Domain reputation', description: 'No reputation provider is configured' })],
    ...o,
});

beforeEach(() => { get.mockReset(); post.mockReset(); });

describe('EvidenceList', () => {
    it('renders key/values and never invents values for empty evidence', () => {
        const w = mount(EvidenceList, { props: { evidence: { days_left: -3, names: ['a', 'b'], empty: null } } });
        expect(w.text()).toContain('days_left');
        expect(w.text()).toContain('a, b');
        expect(w.text()).not.toContain('empty');
        expect(mount(EvidenceList, { props: { evidence: {} } }).text()).toContain('No evidence values');
    });
});

describe('AssessmentTab', () => {
    it('shows the passive-check disclaimer, score, detected issues and non-configured checks separately', async () => {
        get.mockImplementation((url) => Promise.resolve({ data: { data: url.includes('/latest') ? assessment() : [assessment()] } }));
        const w = mount(AssessmentTab, { props: { type: 'security' }, ...provideLead() });
        await flushPromises();
        expect(w.text()).toContain('not a penetration test');
        expect(w.text()).toContain('Security Score');
        expect(w.text()).toContain('TLS certificate expired');
        expect(w.text()).toContain('Coverage 86%');
        expect(w.text()).toContain('Critical: 1');
        // The not-configured check is not listed among the detected issues.
        expect(w.findAll('article.finding')).toHaveLength(1);
        expect(w.text()).toContain('All checks (1)');
    });

    it('shows an empty state with a run action when never executed', async () => {
        get.mockResolvedValue({ data: { data: null } });
        const w = mount(AssessmentTab, { props: { type: 'technical' }, ...provideLead() });
        await flushPromises();
        expect(w.text()).toContain('No technical assessment yet');
    });
});

describe('CommercialTab', () => {
    it('shows score, formula, signals with evidence refs and keeps compliance separate', async () => {
        get.mockResolvedValue({ data: { data: {
            processing: false, history: [],
            compliance: { email: 'info@trattoria.example', status: 'contact_found', eligible: false, checks: [{ key: 'consent_documented', label: 'Consent documented', passed: false, detail: null }], reasons: ['No documented consent'] },
            latest: { uuid: 'o1', score: 83, classification: 'high', coverage: 100, signals_count: 1, services_count: 1, scoring_version: '1.0', profile_version: 1, computed_at: '2026-11-12T10:00:00Z',
                formula: 'Score = Σ (weight × dimension value) ÷ Σ weights of the available dimensions',
                breakdown: [{ factor: 'technical_needs', label: 'Technical Needs', value: 70, weight: 30, contribution: 21, available: true, detail: '1 signal(s)' }],
                signals: [{ code: 'no_online_booking', name: 'No online booking', need: 'Automation', priority: 'high', confidence: 0.72, relevance: 1, evidence: [{ ref: 'technical.conv_no_online_booking', severity: 'medium' }], services: ['Online booking system'] }],
                services: [{ code: 'booking_system', name: 'Online booking system', priority_score: 25.2, signal_codes: ['no_online_booking'] }], inputs: { insufficient_data: [] } },
        } } });
        const w = mount(CommercialTab, provideLead());
        await flushPromises();
        expect(w.text()).toContain('Business Opportunity Score');
        expect(w.text()).toContain('High Opportunity');
        expect(w.text()).toContain('technical.conv_no_online_booking');
        expect(w.text()).toContain('Σ (weight × dimension value)');
        expect(w.text()).toContain('A high opportunity does not mean the company may be contacted');
        expect(w.text()).toContain('Consent documented');
    });
});

describe('AssessmentOverview', () => {
    it('renders real aggregates without inventing values', () => {
        const data = { technically_analyzed: 3, security_analyzed: 2, with_security_problems: 1, with_opportunities: 2, pending: 0, failed: 1,
            opportunity_levels: { high: 1, medium: 1, low: 0, not_prioritized: 0, insufficient_data: 0 },
            top_services: [{ code: 'booking_system', label: 'Online booking system', value: 2 }], top_technical_problems: [], top_security_problems: [{ code: 'dns_dmarc_missing', label: 'No DMARC policy', value: 1 }] };
        const w = mount(AssessmentOverview, { props: { data } });
        expect(w.text()).toContain('Online booking system');
        expect(w.text()).toContain('No DMARC policy');
        expect(w.text()).toContain('No problems detected yet.');
    });
});
