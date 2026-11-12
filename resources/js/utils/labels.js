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

export function meta(map, key) {
    return map[key] ?? { label: key ?? '—', tone: 'neutral' };
}
