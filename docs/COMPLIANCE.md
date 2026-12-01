# Compliance

The pilot market is Bolivia (LeadScope 2.0); the rules of every other country start as drafts that block contact.
Commercial contact rules differ by country, channel and type of recipient, so they live in a **contactability matrix** that a person reviews.
This module implements the controls; **it is not legal advice**.

## Contactability matrix (`contactability_rules`, Compliance › Contactability matrix)
One row = country (ISO alpha-2, of the **recipient**) × channel (`email`, `phone`, `whatsapp`, `linkedin_manual`, `sms`) ×
recipient type (`generic_corporate` info@/ventas@…, `named_professional`, `personal` free-mail, `any`) × source type
(`published_official`, `provider_authorized`, `manual`, `inbound`, `inferred`, `any`) → rule:

| Rule | Meaning |
|---|---|
| `allowed_optout` | Allowed if the sender is identified and opt-out is offered. Only this rule is affected by `email.require_legal_basis`. |
| `legitimate_interest` | Needs consent or an approved legal review with basis `legitimate_interest`. |
| `consent_required` | Needs documented consent. |
| `review_required` | Needs an approved legal review (or consent). |
| `blocked` | Never allowed. |

- Only rows with status **reviewed** apply. A country/channel without a reviewed row, an unknown country, or a **draft** → **Blocked**.
- The most specific row wins (exact recipient type, then exact source, then highest version).
- `requirements` (JSON) lists what the message must do (`identify_sender`, `source_notice`, `unsubscribe`, `subject_prefix`, …);
  the applied rule and its requirements are stored in every `EligibilityResult` (and in `email_drafts.last_eligibility`).
- Versioning: a draft is edited in place; editing a reviewed row creates draft v+1 while the reviewed one keeps applying; reviewing v+1 retires
  older versions. Rows are never deleted (retire them). Every change is audited (`compliance.rule_created/updated/reviewed/retired`).
- Permission `compliance.rules.manage` (administrators only); everyone with `compliance.view` can read the matrix.
- Initial content: `ContactabilityRuleSeeder` (idempotent, never overwrites edits). Only **Bolivia** is reviewed (owner decision 2026-11-30);
  PE, CO, CL, AR, UY, BR, EC, PY, VE, MX, ES, DE, IT are drafts with the legal references found during the research of 2026-11-30.
  Companies of countries without a reviewed rule **cannot be contacted** until someone reviews their row.

## Rules implemented (`CommunicationEligibilityService`), in order
1. No valid email → **Blocked**.
2. Opt-out recorded for the address → **Opted Out** (always wins).
3. Address, domain or address hash in the suppression list (not lifted; for the channel or for every channel) → **Suppressed**.
4. No reviewed contactability rule for the recipient's country and channel → **Blocked**; rule `blocked` → **Blocked**.
5. Rule `allowed_optout` and **legal basis requirement disabled** (`email.require_legal_basis`, Settings › Email; default
   `COMPLIANCE_REQUIRE_LEGAL_BASIS=false`, owner decision 2026-11-18) → **Eligible** (`legal_basis = not_required`).
   The global setting can only make `allowed_optout` stricter; it never relaxes the other rules.
6. Otherwise the contact source must be documented (finding or verifying an address **never** makes it eligible) and the basis the rule asks for must exist:
   - `consent_required`: active consent (plus an approved legal review if `compliance.require_legal_review_with_consent`);
   - `review_required`: approved, non-expired legal review, or consent;
   - `legitimate_interest`: consent, or approved legal review with basis `legitimate_interest`;
   - `allowed_optout` with the setting on: consent, or approved legal review with basis `soft_spam` / `legitimate_interest`.
7. Otherwise the status shows the furthest step reached (*Contact Found / Contact Verified / Legal Review*) with the reasons.

`CommunicationEligibilityInterface::evaluate(CommunicationContext): EligibilityResult` is consumed by Outreach when approving, before queueing and
**immediately before sending**. Compliance does not depend on the Outreach UI.

## Contact provenance, people and other channels (LeadScope 2.0, phase 3)

- Every contact records its **origin** (`published_official`, `provider_authorized`, `manual`, `inbound`, `inferred`), the date obtained, the expiry,
  the recipient's country and **type** (`generic_corporate`, `named_professional`, `personal`). Eligibility uses the type and origin of the selected contact
  when they are recorded, so a rule can allow only generic company mailboxes, for example.
- A contact is **never "verified" without a documented method** (`manual`, `reply_received`, `provider:<name>`); inferred addresses stay "not verified".
- People (`company_people`) are stored only when published by the company (with the page URL), entered by a person, inbound or from an authorized provider.
  The website search reads at most two team pages of the company's own site, without login. Removing a person deletes their personal data and channels.
- Retention per origin: published 730 days, provider 365, inferred 180, manual/inbound until removed (`config/contact_intelligence.php`), enforced daily by
  `leads:enforce-contact-retention` (`--dry-run` to preview).
- Suppression by **phone** and **public profile** (SHA-256 of the normalized URL), per channel or for every channel. `POST /api/v1/compliance/check` accepts
  `phone`/`profile_url` for non-email channels. Consent and legal reviews are recorded per email address, so non-email channels are allowed only by an
  "allowed with opt-out" rule for now. Email verification by an external provider is pending decision D6.

## Records
| Record | Stored data |
|---|---|
| Consent (`consent_records`) | email, company, channel, purpose, legal basis, **source**, **obtained date**, **evidence**, recorder, revocation date/reason |
| Legal review (`legal_reviews`) | email or company, channel, purpose, outcome, legal basis, notes, validity date, **reviewer** |
| Suppression (`suppression_entries`) | email or domain, channel (null = all), phone, sha256 of the address (kept after erasure), **reason**, source (manual/opt_out/bounce/complaint), creator, lift date/reason (opt-out suppressions cannot be lifted) |
| Opt-out (`opt_out_records`) | email, company, channel, source (unsubscribe link/manual/reply), notes, IP, date |

Contact provenance lives in Leads (`company_contacts.source`, `source_reference`, `created_at`, `verified_at`).
All creations/changes are written to `audit_logs`. Only reviewers and administrators (`compliance.manage`) can record consents, reviews, suppressions and opt-outs.

## Opt-out
Every email contains a signed, expiring link (`/unsubscribe?t=…`, encrypted address, `OUTREACH_UNSUBSCRIBE_LINK_DAYS`), `List-Unsubscribe` and
`List-Unsubscribe-Post: List-Unsubscribe=One-Click` headers, and a fixed notice stating where the address was obtained (see `EMAIL_WORKFLOW.md`).
Confirming creates an opt-out and a permanent suppression; queued emails to that address are blocked at send time.
