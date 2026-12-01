# Email workflow (Outreach)

```
Company → Composer (draft, versions) → Request review → Human review (approve / request changes / reject)
       → Compliance evaluation → Eligible for sending → Send (admin) → SendEmailJob (emails queue)
       → eligibility re-checked → SMTP → delivery record + events
```

## States
`Draft, Pending Review, Changes Requested, Approved, Eligible for Sending, Queued, Sending, Sent, Failed, Suppressed, Opted Out`
(`EmailStatus::allowedTransitions()`). **Approved ≠ eligible**: approval is a human decision; eligibility is computed by Compliance (opt-outs/suppressions always; a documented
legal basis only when *Settings › Email › Require a documented legal basis* is on — off by default — and always a **reviewed contactability rule**
for the recipient's country, see `COMPLIANCE.md`). Sending also requires the sender details (company name and a contact email, Settings › Email):
otherwise the send is refused with `sender_details_missing`.
The composer's *Sending requirements* panel lists recipient, subject/body, human approval, opt-out/suppression, legal basis (only in strict mode)
and SMTP; every missing item links to where it is fixed (`#to`, `#subject`, review card, `/compliance?tab=…`, `/integrations`, `/leads/{uuid}?tab=business`).
Editing the content, recipients or attachments after review creates a new version and resets the draft to *Draft* (the approval belongs to a version).

## Composer
- To (recorded contacts only, showing their provenance), CC, BCC; subject; rich-text editor (bold, italic, underline, lists, links, clear, undo/redo);
  variables (`{{company_name}}`, `{{company_city}}`, `{{company_area}}`, `{{company_website}}`, `{{website_score}}`, `{{opportunity_score}}`,
  `{{sender_name}}`, `{{sender_company}}`, `{{signature}}`); signature; report PDF attachments (only generated reports, max 10 MB, MIME checked).
- Live preview (desktop/mobile) updates while typing; unresolved `{{variables}}` and `[placeholders]` are highlighted and block the review request.
- Autosave (1.5 s debounce) → `email_draft_versions` with `change_source` (manual, template, ai:<action>, attachment, restore:vN); any version can be restored.
- HTML is sanitized in the browser for the preview and **server side** (symfony/html-sanitizer: p, br, strong/b, em/i, u, ul/ol/li, a[href http/https/mailto], blockquote).
- AI assistant actions run in the `ai` queue; the proposal is shown and applied only when the user clicks *Apply* (new version).

## Review
Analysts submit; reviewers (or admins) approve, request changes or reject (comment required for the last two). Four-eyes rule: the author of the last version
cannot approve it (administrators exempt; configurable in Settings › Email). Every decision is stored in `email_approvals` with reviewer, version and date.

## Sending
`EmailSendingService::queue()` (admin, `emails.send`): re-evaluates eligibility, requires approval of the *current* version, enforces the daily limit,
creates an `email_deliveries` row with a unique idempotency key and dispatches `SendEmailJob` after commit.
`SendEmailJob` locks the delivery, re-checks eligibility immediately before sending (opt-outs received meanwhile block it → `Suppressed/Opted Out`),
sends through Laravel Mail (SMTP) with `List-Unsubscribe` headers and a footer with a signed one-click opt-out link, records `message_id`
and events (`queued, sending, sent, attempt_failed, failed, suppressed, retry_requested`). Transport errors are retried (60/300/900 s);
definitive failures mark the delivery *Failed*; `RetryFailedEmailJob` (hourly, or *Retry* in Communication History) re-queues them after a new eligibility check.

## Templates
Spanish and Italian templates seeded (`EmailTemplateSeeder`, additive and idempotent): first contact, report delivery, follow-up.
New drafts use `OUTREACH_DEFAULT_LANGUAGE` (default `es`). Editing subject/body creates a template version.

## AI-written emails (prompt 4.0.0)
`AiEmailAssistant::format()` assembles: fixed opening · fixed reason · site overview, GDPR issues (only if detected), other observations + findings
(written by the AI) · fixed pitch · fixed question · **fixed source notice** (where the address was obtained — published on the website,
public directory or business contact — plus how to unsubscribe) · fixed closing + signature. Fixed texts exist in `es` (default), `it`, `en` and
make no unmeasured claims (no "problems holding back your growth"); the AI picks at most two services that answer an observed need and offers
an AI chatbot only when the evidence shows a concrete need. Claims of lost customers/sales/growth are flagged as warnings for the reviewer.

## Email design and internal copy
`outreach::mail.outreach` is a table-based, email-client-safe layout (600 px card, brand bar, header with the optional icon
`public/brand-logo.png` embedded inline via CID + company name, body, fixed contact footer, legal/unsubscribe footer).
Branding comes from `EmailBranding` (Settings › Email: `footer_team`, `footer_email`, `footer_phone`, `footer_website`,
`brand_color`, `accent_color`); the composer preview uses the same values. Every delivery gets an internal BCC copy to
`email.always_bcc` (empty by default = off), recorded on `email_deliveries.bcc` and not eligibility-checked.
