# Design Direction (Draft Baseline)

**Product:** AI Accountant (Personal Wealth & Double-Entry Accounting)
**Dials:** `ENERGY 1` (Calm) | `RHYTHM 1` (Structured ledger grid) | `MOTION 1` (Hover & focus feedback only)

## Visual Decisions (One-Line Reasons)

- **Palette (`stone-50` canvas, `white` cards, `stone-900` ink, `teal-800` primary action accent):** Warm paper-and-ink tones keep long financial tables readable without glare, while a single deep teal accent marks primary actions clearly.
- **Contrast (WCAG AA & 1.4.11):** Normal text uses `stone-900` (17.9:1), `stone-700` (10.3:1), and `stone-600` (7.1:1) on white; primary buttons use white on `teal-800` (7.5:1); input and button borders use `stone-500` (4.6:1 >= 3:1 non-text contrast).
- **Typography:** System sans-serif for crisp Indonesian/English legibility and `tabular-nums` for amounts, dates, and IDs so financial columns align vertically.
- **Layout:** Task-focused single-column forms for authentication and structured stacked sections for workspace and security audit logs, avoiding generic 4-card template dashboards.
- **Navigation:** Only routes that exist in the current milestone appear in the header; every interactive target meets a `44px` (`min-h-11`) minimum touch area with clear spacing.
- **States:** Forms announce validation errors with text and `role="alert"` (never color alone); data lists include explicit empty states naming the cause and next action.
