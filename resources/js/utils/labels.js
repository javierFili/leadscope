// Display metadata for backend enums (values come from the API, labels/tones here).
export const COMMERCIAL_STATUS = {
    new: { label: 'New', tone: 'primary' },
    interesting: { label: 'Interesting', tone: 'info' },
    in_review: { label: 'In Review', tone: 'warning' },
    contacted: { label: 'Contacted', tone: 'primary' },
    follow_up: { label: 'Follow Up', tone: 'warning' },
    converted: { label: 'Converted', tone: 'success' },
    discarded: { label: 'Discarded', tone: 'neutral' },
};

export const PROCESS_STATUS = {
    queued: { label: 'Queued', tone: 'neutral' },
    running: { label: 'Running', tone: 'primary' },
    completed: { label: 'Completed', tone: 'success' },
    failed: { label: 'Failed', tone: 'danger' },
    cancelled: { label: 'Cancelled', tone: 'neutral' },
    pending: { label: 'Pending', tone: 'neutral' },
    partial: { label: 'Partial', tone: 'warning' },
};

export const EMAIL_STATUS = {
    draft: { label: 'Draft', tone: 'neutral' },
    pending_review: { label: 'Pending Review', tone: 'warning' },
    changes_requested: { label: 'Changes Requested', tone: 'danger' },
    approved: { label: 'Approved', tone: 'success' },
    eligible_for_sending: { label: 'Eligible for Sending', tone: 'success' },
    queued: { label: 'Queued', tone: 'primary' },
    sending: { label: 'Sending', tone: 'primary' },
    sent: { label: 'Sent', tone: 'success' },
    failed: { label: 'Failed', tone: 'danger' },
    suppressed: { label: 'Suppressed', tone: 'danger' },
    opted_out: { label: 'Opted Out', tone: 'danger' },
};

export const ELIGIBILITY = {
    blocked: { label: 'Blocked', tone: 'danger' },
    contact_found: { label: 'Contact Found', tone: 'neutral' },
    contact_verified: { label: 'Contact Verified', tone: 'info' },
    consent_documented: { label: 'Consent Documented', tone: 'info' },
    legal_review: { label: 'Legal Review', tone: 'warning' },
    eligible: { label: 'Eligible', tone: 'success' },
    suppressed: { label: 'Suppressed', tone: 'danger' },
    opted_out: { label: 'Opted Out', tone: 'danger' },
};

// Contactability matrix (Compliance › Matrix).
export const CONTACT_RULE = {
    allowed_optout: { label: 'Allowed with opt-out', tone: 'success' },
    legitimate_interest: { label: 'Legitimate interest documented', tone: 'info' },
    consent_required: { label: 'Consent required', tone: 'warning' },
    review_required: { label: 'Legal review required', tone: 'warning' },
    blocked: { label: 'Blocked', tone: 'danger' },
};
export const CONTACT_RULE_STATUS = {
    draft: { label: 'Draft (blocks)', tone: 'warning' },
    reviewed: { label: 'Reviewed', tone: 'success' },
    retired: { label: 'Retired', tone: 'neutral' },
};
export const CONTACT_CHANNEL = { email: 'Email', phone: 'Phone', whatsapp: 'WhatsApp', linkedin_manual: 'LinkedIn (manual)', sms: 'SMS' };
export const RECIPIENT_TYPE = { generic_corporate: 'Generic company mailbox', role_based: 'Role mailbox', named_professional: 'Named professional', personal: 'Personal', any: 'Any' };
export const SOURCE_TYPE = { published_official: 'Published by the company', provider_authorized: 'Authorized provider', manual: 'Manual', inbound: 'Inbound', inferred: 'Inferred', any: 'Any' };
export const RULE_REQUIREMENTS = {
    identify_sender: 'Identify the sender', source_notice: 'State the data source', unsubscribe: 'Unsubscribe link', privacy_notice: 'Privacy notice',
    manual_only: 'Manual only', approved_template: 'Approved template', record_call: 'Record the call',
};

export const SEVERITY = {
    critical: { label: 'Critical', tone: 'danger' },
    high: { label: 'High', tone: 'danger' },
    medium: { label: 'Medium', tone: 'warning' },
    low: { label: 'Low', tone: 'info' },
    info: { label: 'Informational', tone: 'neutral' },
};

export const ASSESSMENT_STATUS = {
    pending: { label: 'Pending', tone: 'neutral' },
    running: { label: 'Running', tone: 'primary' },
    completed: { label: 'Completed', tone: 'success' },
    partially_completed: { label: 'Partially Completed', tone: 'warning' },
    failed: { label: 'Failed', tone: 'danger' },
    cancelled: { label: 'Cancelled', tone: 'neutral' },
};

// Outcome of one check: only "detected" is a problem; the others are never turned into one.
export const CHECK_STATUS = {
    detected: { label: 'Detected', tone: 'danger' },
    not_detected: { label: 'Not detected', tone: 'success' },
    not_applicable: { label: 'Not applicable', tone: 'neutral' },
    not_available: { label: 'Not available', tone: 'neutral' },
    error: { label: 'Error', tone: 'warning' },
    not_configured: { label: 'Not configured', tone: 'neutral' },
    completed: { label: 'Completed', tone: 'success' },
    skipped: { label: 'Skipped', tone: 'neutral' },
};

export const OPPORTUNITY_CLASS = {
    high: { label: 'High Opportunity', tone: 'primary' },
    medium: { label: 'Medium Opportunity', tone: 'info' },
    low: { label: 'Low Opportunity', tone: 'neutral' },
    not_prioritized: { label: 'Not Prioritized', tone: 'neutral' },
    insufficient_data: { label: 'Insufficient data', tone: 'warning' },
};

export const PRIORITY = {
    high: { label: 'High', tone: 'primary' },
    medium: { label: 'Medium', tone: 'info' },
    low: { label: 'Low', tone: 'neutral' },
};

export const OPPORTUNITY_LEVEL = {
    high: { label: 'High', tone: 'primary' },
    medium: { label: 'Medium', tone: 'info' },
    low: { label: 'Low', tone: 'neutral' },
    pending: { label: 'Pending', tone: 'neutral' },
};

// LeadScope 2.0, phase 2: Lead Score categories, company size, facts.
export const LEAD_CATEGORY = {
    strategic: { label: 'Strategic priority', tone: 'primary' },
    high: { label: 'High potential', tone: 'success' },
    medium: { label: 'Medium potential', tone: 'info' },
    low: { label: 'Low potential', tone: 'neutral' },
    insufficient_data: { label: 'Insufficient data', tone: 'warning' },
};
export const SIZE_BAND = { micro: 'Micro', small: 'Small', small_signals: 'Small with growth signals', medium: 'Medium', large: 'Large', corporate: 'Corporate' };
export const FACT_TYPE = {
    fact: { label: 'Fact', tone: 'success' },
    inference: { label: 'Inference', tone: 'info' },
    unknown: { label: 'Unknown', tone: 'neutral' },
};
export const FACT_SOURCE = { website: 'Website', assessment: 'Technical assessment', places: 'Google Maps listing', discovery: 'Discovery search', registry: 'Official registry', provider: 'Data provider', manual: 'Entered by a person', ai: 'AI (inference)' };
export const PERSON_ORIGIN = { published_official: 'Published by the company', provider_authorized: 'Authorized provider', manual: 'Entered by a person', inbound: 'Inbound', inferred: 'Inferred' };
export const VERIFICATION_STATUS = {
    verified: { label: 'Verified', tone: 'success' },
    accept_all: { label: 'Accept-all domain', tone: 'warning' },
    unknown: { label: 'Unknown', tone: 'neutral' },
    invalid: { label: 'Invalid', tone: 'danger' },
    unverified: { label: 'Not verified', tone: 'neutral' },
};

// CRM (LeadScope 2.0, phase 1)
export const DEAL_STAGE = {
    discovered: { label: 'Discovered', tone: 'neutral' },
    investigated: { label: 'Investigated', tone: 'neutral' },
    qualified: { label: 'Qualified', tone: 'info' },
    contact_prepared: { label: 'Contact prepared', tone: 'info' },
    approved: { label: 'Approved', tone: 'info' },
    contacted: { label: 'Contacted', tone: 'primary' },
    replied: { label: 'Replied', tone: 'primary' },
    meeting_scheduled: { label: 'Meeting scheduled', tone: 'warning' },
    proposal_sent: { label: 'Proposal sent', tone: 'warning' },
    negotiation: { label: 'Negotiation', tone: 'warning' },
    won: { label: 'Won', tone: 'success' },
    lost: { label: 'Lost', tone: 'danger' },
};
export const LOST_REASON = {
    no_response: 'No response', no_budget: 'No budget', no_need: 'No need', bad_timing: 'Bad timing', competitor: 'Chose a competitor',
    not_decision_maker: 'Could not reach the decision maker', price_too_high: 'Price too high', not_a_fit: 'Not a fit for our services', other: 'Other',
};
export const ACTIVITY_TYPE = { call: 'Call', email: 'Email', linkedin: 'LinkedIn', whatsapp: 'WhatsApp', meeting: 'Meeting', note: 'Note', task: 'Task', proposal: 'Proposal' };
export const MEETING_CHANNEL = { in_person: 'In person', video: 'Video call', phone: 'Phone' };
export const MEETING_OUTCOME = { held: 'Held', no_show: 'No show', rescheduled: 'Rescheduled', cancelled: 'Cancelled' };
export const PROPOSAL_STATUS = {
    draft: { label: 'Draft', tone: 'neutral' },
    sent: { label: 'Sent', tone: 'primary' },
    accepted: { label: 'Accepted', tone: 'success' },
    rejected: { label: 'Rejected', tone: 'danger' },
};

export function meta(map, key) {
    return map[key] ?? { label: key ?? '—', tone: 'neutral' };
}
