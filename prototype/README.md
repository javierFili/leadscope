# LeadScope — Business Leads Platform (UI/UX prototype)

A navigable **frontend-only** prototype for a platform that discovers, analyzes and manages business leads.
It is meant for presenting and validating the interface with the team **before** any backend is built.

> All data is fictitious. Domains use the reserved `.example` TLD, phone numbers are simulated,
> and no email is ever sent. There is no backend, no API, no database and no real authentication.

## How to run

No build step and no dependencies to install.

**Option A — open the file directly**

Double-click `index.html` (or drag it into Chrome, Edge or Firefox).

**Option B — local static server** (recommended for demos)

```bash
# from the project folder
python3 -m http.server 8080
# then open http://localhost:8080
```

An internet connection is needed for the CDN assets (Inter font, Lucide icons, Chart.js).
Offline, the app still works but shows fallback messages instead of charts and hides icons.

## Views

| Route | View |
|---|---|
| `#/dashboard` | **Dashboard**: 6 KPIs, discovery chart (7/30/90 days), opportunity distribution, conversion funnel, background jobs (live simulated progress, retry/cancel), recent activity |
| `#/leads` (`/new`, `/pending`, `/analyzed`, `/favorites`) | **Business Leads**: search, 8 combinable filters, column sorting, pagination, multi-select with bulk actions, CSV export, per-row actions |
| `#/lead/:id` (`/analysis`, `/findings`, `/business`, `/sources`) | **Lead Profile**: header and actions, Website and Opportunity scores with breakdowns, 5 tabs (Overview, Website Analysis, Findings & Opportunities, Business Information, Sources & History) |
| `#/composer/:id` | **Email Composer**: recipient data, editable subject, rich-text editor (bold, italic, lists, links, undo/redo), live desktop/mobile preview, simulated AI assistant, save/download/request review, compliance states |
| `#/activity`, `#/analysis`, `#/reports`, `#/benchmark`, `#/sources`, `#/settings`, `#/emails/*` | Secondary views (lists built from the same data, plus clearly labelled “planned” sections) |

Suggested demo path: **Dashboard → Business Leads → Ristorante Da Mario → Website Analysis → Findings → Prepare Email → AI “Personalize with Findings” → Request Review**.

## Project structure

```
index.html                  App shell (sidebar, topbar, view container, toasts, modals)
assets/
  css/
    variables.css           Design tokens (palette, type scale, spacing, radii, shadows)
    reset.css               Base reset
    layout.css              Shell: sidebar (collapsible / mobile drawer), topbar, grid helpers
    components.css          Buttons, inputs, cards, badges, tables, tabs, dropdowns, modals,
                            toasts, tooltips, progress, rings, skeletons, empty states
    dashboard.css | leads.css | lead-profile.css | email-composer.css   Per-view styles
  js/
    mock-data.js            Single source of fictitious data and derived metrics
    ui.js                   UI kit: render helpers, toast, modal, confirm, dropdowns,
                            tooltips, downloads, shared lead actions (analyze/report/email/favorite)
    navigation.js           Hash router, sidebar menu, dynamic breadcrumbs, global search, notifications
    dashboard.js            View 1
    leads.js                View 2
    lead-profile.js         View 3
    email-composer.js       View 4
    placeholders.js         Secondary views and 404
    app.js                  Bootstrap
  images/                   (reserved)
```

Architecture notes:

- **Single-page app with hash routing.** It works over `file://` because it uses classic scripts, not ES modules.
- **One data source (`mock-data.js`).** Website analysis metrics are derived deterministically from each lead's
  `websiteScore`, so numbers match across screens (e.g. Da Mario 48/100 → LCP 4.8 s → “Slow page loading” finding → email text).
- Changes made in the UI (analysis runs, favorites, edits, review requests) live in memory for the session.
  Email drafts and the sidebar state are also saved in `localStorage`.
- Every visible button either works or shows a “Demo feature” toast.

## Responsive behaviour

Designed for 1440 / 1280 px desktop and adapted to 1024, 768 and 375 px:

- ≤ 1024 px: the sidebar becomes a drawer.
- ≤ 768 px: lead rows become cards and forms use one column.
- ≤ 1100 px: the Email Composer switches to **Editor / Preview / AI** tabs.

## Compliance-related UI

- Technical email verification, **approval status** and **legal eligibility** are shown as three separate states.
- The composer states that technical verification does not demonstrate legal authorization for commercial communications.
- Sending is disabled. “Request Review” only changes the approval state.

## Out of scope for this phase

Backend, real data providers (Google Places, OSM, TomTom, PagineGialle, Hunter, Apollo), real AI,
authentication, persistence and email delivery.
