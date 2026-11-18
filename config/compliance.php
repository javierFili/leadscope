<?php

return [
    // Purposes for which consent/legal basis can be documented.
    'purposes' => [
        'commercial_outreach' => 'Commercial outreach (B2B marketing)',
    ],
    'channels' => ['email'],
    // When false (default) only opt-outs and the suppression list block a send:
    // no documented consent / legal review is required. Editable in Settings › Email.
    'require_legal_basis' => (bool) env('COMPLIANCE_REQUIRE_LEGAL_BASIS', false),
    'legal_bases' => [
        'consent' => 'Consent (GDPR art. 6.1.a / Codice Privacy art. 130.1)',
        'soft_spam' => 'Existing customer — soft spam (Codice Privacy art. 130.4)',
        'legitimate_interest' => 'Legitimate interest (requires documented legal review)',
    ],
    // Bases that are only valid together with an approved legal review.
    'bases_requiring_review' => ['soft_spam', 'legitimate_interest'],
    // When true, even documented consent needs an approved legal review.
    'require_legal_review_with_consent' => false,
    'legal_review_validity_days' => 365,
];
