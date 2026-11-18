# Compliance

The platform targets Italian businesses. Commercial email to companies is subject to the GDPR and to **art. 130 of the Codice Privacy**
(prior consent for automated/e-mail marketing; "soft spam" exception only for existing customers). This module implements the controls; it is not legal advice.

## Rules implemented (`CommunicationEligibilityService`)
1. No valid email → **Blocked**.
2. Opt-out recorded for the address → **Opted Out** (always wins).
3. Address or domain in the suppression list (not lifted) → **Suppressed**.
4. **Legal basis requirement disabled** (`email.require_legal_basis`, Settings › Email; default `compliance.require_legal_basis` /
   `COMPLIANCE_REQUIRE_LEGAL_BASIS=false`) → **Eligible** (`legal_basis = not_required`). Rules 1–3 still apply. The owner chose this default;
   enabling it restores the strict rules 5–7 below.
5. Contact source not documented → **Blocked**. Finding (*Contact Found*) or technically verifying (*Contact Verified*) an address **never** makes it eligible.
6. **Eligible** only if the source is documented AND
   - an active consent record exists for the channel + purpose (and, if `compliance.require_legal_review_with_consent` is true, an approved legal review), OR
   - an approved, non-expired legal review states a basis that requires review (`soft_spam`, `legitimate_interest`).
7. Otherwise the status shows the furthest step reached (*Contact Found / Contact Verified / Legal Review*) with the reasons.

`CommunicationEligibilityInterface::evaluate(CommunicationContext): EligibilityResult` is consumed by Outreach when approving, before queueing and
**immediately before sending**. Compliance does not depend on the Outreach UI.

## Records
| Record | Stored data |
|---|---|
| Consent (`consent_records`) | email, company, channel, purpose, legal basis, **source**, **obtained date**, **evidence**, recorder, revocation date/reason |
| Legal review (`legal_reviews`) | email or company, channel, purpose, outcome, legal basis, notes, validity date, **reviewer** |
| Suppression (`suppression_entries`) | email or domain, **reason**, source (manual/opt_out/bounce/complaint), creator, lift date/reason (opt-out suppressions cannot be lifted) |
| Opt-out (`opt_out_records`) | email, company, channel, source (unsubscribe link/manual/reply), notes, IP, date |

Contact provenance lives in Leads (`company_contacts.source`, `source_reference`, `created_at`, `verified_at`).
All creations/changes are written to `audit_logs`. Only reviewers and administrators (`compliance.manage`) can record consents, reviews, suppressions and opt-outs.

## Opt-out
Every email contains a signed, expiring link (`/unsubscribe?t=…`, encrypted address, `OUTREACH_UNSUBSCRIBE_LINK_DAYS`) and `List-Unsubscribe` headers.
Confirming creates an opt-out and a permanent suppression; queued emails to that address are blocked at send time.
