# Spice Route — Design System

> The visual language of Spice Route: warm, editorial, and operationally calm.
> Every token and component below is implemented in the admin application. This
> document is the single source of truth for colour, type, motion and component
> usage.

---

## 1. Brand Idea

Spice Route is a **wholesale distribution ERP** for food and grocery goods —
pickles, spices, oils and packaged staples. The brand leans into the trade
itself: saffron, chili, warm paper and dark ink. The interface should feel like
a well-kept ledger, not a generic SaaS dashboard.

Three words guide every screen:

| Principle | What it means in practice |
| :--- | :--- |
| **Editorial** | Serif display headings, generous whitespace, asymmetric panels, captions that read like a magazine. |
| **Grounded** | Cream paper surfaces, warm borders and ink navigation instead of cold grey-and-blue chrome. |
| **Trustworthy** | Status colour is reserved for real state. No invented metrics, no decorative charts, no fake numbers. |

---

## 2. Colour Tokens

Defined once in `apps/frontend/src/index.css` inside Tailwind's `@theme` block.
Always use the token utility (e.g. `bg-saffron`, `text-muted`, `border-line`),
never a raw hex value in a component.

### 2.1 Brand

| Token | Hex | Tailwind | Use |
| :--- | :--- | :--- | :--- |
| Saffron | `#E8890C` | `saffron` | Primary actions, active nav indicator, focus, brand highlights. |
| Saffron dark | `#C9760A` | `saffron-dark` | Hover state for primary actions. |
| Saffron soft | `#FCEFD9` | `saffron-soft` | Soft primary fills, icon tiles, selected rows. |
| Chili | `#B3361B` | `chili` | Secondary accent, eyebrow labels, links, destructive-adjacent emphasis. |
| Chili dark | `#952C16` | `chili-dark` | Hover state for accent actions. |
| Chili soft | `#F8E3DD` | `chili-soft` | Soft accent fills. |

### 2.2 Neutrals

| Token | Hex | Tailwind | Use |
| :--- | :--- | :--- | :--- |
| Dark Ink | `#1F1A17` | `ink` | Sidebar, brand panels, dark editorial surfaces. |
| Ink soft | `#2E2621` | `ink-soft` | Dark panel borders and layered ink surfaces. |
| Ink muted | `#4A4039` | `ink-muted` | Secondary text on light surfaces. |
| Text | `#2B2420` | `body` | Default body text. |
| Muted | `#7A6F66` | `muted` | Captions, helper text, metadata. |
| Background Cream | `#FBF7F0` | `cream` | Application background. |
| Cream dark | `#F3ECDF` | `cream-dark` | Inset panels, skeletons, table stripes. |
| Surface | `#FFFFFF` | `surface` | Cards, inputs, top bar. |
| Border | `#EADFCB` | `line` | Default hairline borders. |
| Border strong | `#DCCDB2` | `line-strong` | Hover borders, dividers that need weight. |

### 2.3 Status

Status colour must describe **real state only** — never decoration.

| Token | Hex | Tailwind | Meaning |
| :--- | :--- | :--- | :--- |
| Success | `#3F7D4E` | `success` | Healthy, paid, completed, balanced. |
| Warning | `#D99A00` | `warning` | Attention, partially complete, below threshold. |
| Danger | `#C0392B` | `danger` | Failed, overdue, destructive, unavailable. |
| Info | `#2F6F8F` | `info` | Neutral system information, skipped/not-required states. |

Each status also has a `-soft` tint (`success-soft`, `warning-soft`,
`danger-soft`, `info-soft`) for badges and icon tiles.

### 2.4 Colour rules

1. **One primary action per view.** Saffron marks the action the user should take.
2. **Chili is an accent, not a second primary.** Use it for eyebrow labels, inline
   links and editorial emphasis.
3. **Ink is for structure.** Sidebar, hero panels and dark callouts. Never use
   pure black.
4. **Cream is the page; surface is the content.** Cards lift off cream with a
   white surface and a warm hairline border.
5. **Never encode meaning with colour alone.** Pair every status dot/badge with
   a label or icon.
6. **Contrast.** Body text on cream/surface uses `body` or `ink`. `muted` is for
   secondary copy at 12px and above; do not use it for critical values.

---

## 3. Typography

| Role | Family | Token | Usage |
| :--- | :--- | :--- | :--- |
| Display | Georgia, Cambria, Times New Roman, serif | `font-display` | Page titles, hero headings, card titles, brand lockup. |
| Interface | Inter, system UI stack | `font-sans` (default) | Body, labels, tables, navigation, buttons. |

### Scale

| Element | Classes | Notes |
| :--- | :--- | :--- |
| Page title | `font-display text-3xl sm:text-[2rem] font-semibold tracking-tight` | One per page, via `PageHeader`. |
| Hero title | `font-display text-[2rem] sm:text-4xl font-semibold leading-[1.1]` | Dashboard welcome panel. |
| Card title | `font-display text-lg font-semibold tracking-tight` | `CardTitle`. |
| Eyebrow | `text-[10px] font-semibold uppercase tracking-[0.22em] text-chili` | Section context above titles. |
| Body | `text-sm leading-relaxed text-body` | Default reading size. |
| Caption / meta | `text-[11px] text-muted` | Supporting detail. |
| Micro label | `text-[9px] font-semibold uppercase tracking-[0.18em]` | Sidebar section labels, chips. |
| Numeric / KPI | `font-display tabular-nums` | Money and counts (apply `tabular-nums`). |

Rules:

- Never use more than one display heading per section.
- Keep uppercase tracking only for short labels; never for sentences.
- Use `truncate` on variable-length identifiers (emails, names) in tight rows.

---

## 4. Shape, Spacing & Elevation

| Token | Value | Usage |
| :--- | :--- | :--- |
| `rounded-lg` | 0.5rem | Inputs, buttons, icon tiles, nav items. |
| `rounded-xl` | 0.75rem | Brand mark, status tiles. |
| `rounded-card` | 1rem | Cards, panels, auth form shell. |
| `rounded-full` | — | Badges, avatars, pills. |
| `shadow-card` | soft 1px + long ambient | Default card elevation. |
| `shadow-panel` | deeper ambient | Dark hero panels, mobile drawer. |

Spacing rhythm: 4px base. Common steps — `gap-2` (tight), `gap-3` (controls),
`gap-6` (card sections), `space-y-6` (page sections). Page padding is
`px-4 py-6 sm:px-6 lg:px-8 lg:py-8`, capped at `max-w-[1440px]`.

---

## 5. Components

All primitives live in `apps/frontend/src/components/` and compose class names
through `cn()` (`lib/utils.ts`).

### 5.1 Button — `ui/Button.tsx`

| Variant | Appearance | Use |
| :--- | :--- | :--- |
| `default` | Saffron fill, ink text | Primary action on a page. |
| `secondary` | Saffron-soft fill, ring | Supporting action. |
| `outline` | Surface fill, warm border | Neutral/secondary action. |
| `accent` | Chili fill, white text | High-emphasis alternate action. |
| `destructive` | Danger fill, white text | Irreversible actions only. |
| `ghost` | Transparent, cream hover | Toolbar and inline actions. |

Sizes: `sm` (`text-xs`), `md` (`text-sm`, default), `lg` (`text-base`).
`isLoading` disables the button and renders a `Spinner`. Always state the
consequence in destructive confirmations; never use a destructive button for a
reversible action.

### 5.2 Card — `ui/Card.tsx`

`Card`, `CardHeader`, `CardTitle`, `CardDescription`, `CardContent`,
`CardFooter`. White surface, warm border, `shadow-card`. Card titles are serif.
Use cards for one coherent idea; do not nest cards more than one level.

### 5.3 Badge — `ui/Badge.tsx`

Variants: `default` (saffron), `success`, `warning`, `destructive`, `info`,
`secondary`. Uppercase micro type. A badge must correspond to a real record
status. Never use `warning`/`danger` decoratively.

### 5.4 Input — `ui/Input.tsx`

Labelled field with optional `helperText` and `error`. The label is an uppercase
micro-label; errors are danger text with `aria-invalid` and
`aria-describedby`. Saffron focus ring by default, danger ring on error. Wrap
inputs in RHF + Zod forms; the backend remains authoritative.

### 5.5 Alert — `ui/Alert.tsx`

Inline, non-blocking messaging. Variants `info`, `success`, `warning`,
`destructive`, each with a matching icon and `role="alert"`. Use for
server-side errors and outcomes — not for field validation (use `Input error`).

### 5.6 Spinner — `ui/Spinner.tsx`

Accessible (`role="status"`, `aria-label="Loading"`). Sizes `sm`/`md`/`lg`.
Prefer skeletons for content loading and spinners for actions.

### 5.7 BrandMark / BrandLockup — `brand/BrandMark.tsx`

The mark is a routed path with a chili seal on an ink tile (or saffron tile on
dark backgrounds). `BrandLockup` adds the serif wordmark and the
"Wholesale Distribution" tagline. Use `inverted` on ink, `compact` when space is
tight. Decorative mark is `aria-hidden`; the surrounding link carries the label.

### 5.8 Layout

- **`AppShell`** — ink sidebar (collapsible on desktop, drawer on mobile),
  sticky top bar with breadcrumb, Asia/Karachi date, user identity, page
  content and footer. Planned modules are shown as roadmap items, visibly
  disabled, never as dead links.
- **`AuthLayout`** — split screen: editorial ink panel on the left, form on
  cream. Collapses to a single column on mobile.
- **`PageHeader`** — eyebrow, serif title, description and action slot. Every
  authenticated page starts with it.
- **`ErrorBoundary`**, **`ProtectedRoute`**, **`PublicRoute`** — branded
  loading, error and redirect states.

---

## 6. Motion

Motion is subtle, purposeful and fully optional.

| Utility | Effect | Use |
| :--- | :--- | :--- |
| `animate-fade-up` | 10px rise + fade, 450ms ease-out | Page entry, hero content. |
| `animate-fade-in` | Opacity, 300ms | Overlays, secondary reveals. |
| `animate-scale-in` | 98% → 100% + fade | Popovers, small panels. |
| `skeleton` | Warm shimmer | Content placeholders. |

Rules:

- Do not animate layout-affecting properties in lists.
- Respect `prefers-reduced-motion`: the global stylesheet clamps all animation
  and transition durations to ~0ms and disables smooth scrolling.
- Never rely on motion alone to convey state.

---

## 7. Accessibility

Target: **WCAG 2.2 AA**.

1. **Semantics first** — real `<nav>`, `<main>`, `<header>`, `<footer>`, `<button>`
   and heading order. Icons that are decorative carry `aria-hidden="true"`.
2. **Visible focus** — every interactive element shows a 2px ring with offset,
   using saffron (or danger on destructive actions).
3. **Touch targets** — icon-only controls are at least 32–36px square; mobile
   nav rows are full-height.
4. **Escape and focus** — the mobile drawer closes on Escape and backdrop click.
   The drawer is `aria-hidden` when closed.
5. **Status is text + colour** — badges include their label; status tiles include
   a value and a detail line.
6. **Motion** — reduced-motion is honoured globally.
7. **Forms** — every input has a programmatic label, error text is associated,
   and buttons expose loading state.

---

## 8. Voice & Content

- Use **sentence case** for titles, **uppercase micro tracking** only for labels.
- Prefer plain, operational language: "Stock inward", "Trip settlement",
  "Customer ledger".
- Be honest. If a metric or module is not implemented, say so and link to the
  roadmap. Never show placeholder figures as if they were real.
- Currency is **PKR**; timezone is **Asia/Karachi**; dates are shown in `en-PK`.
- Write helper text that explains the business consequence, not the widget.

---

## 9. Implementation Checklist

Before shipping a new screen:

- [ ] Uses tokens only — no raw hex in components.
- [ ] One primary (saffron) action, clearly identified.
- [ ] Serif display heading plus a sans body hierarchy.
- [ ] Cards on cream with warm borders; no cold grey chrome.
- [ ] Status colour matches a real state and includes a label.
- [ ] Loading uses a skeleton or spinner; empty and error states are designed.
- [ ] Keyboard reachable, visible focus, labelled controls.
- [ ] Reduced-motion safe.
- [ ] No fake metrics, dead buttons or unimplemented module links.
