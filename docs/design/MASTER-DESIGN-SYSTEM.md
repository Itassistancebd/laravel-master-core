# Laravel Master Core — Premium Light Enterprise Design System

**Status:** Proposed specification; implementation requires separate approval
**Scope:** Shared Admin shell, authenticated feature screens, and shared Vue UI
**Direction:** Premium Light Enterprise

## 1. Product and implementation context

Laravel Master Core is both a Laravel 12 host application and a set of Composer and npm workspace packages. The Admin is a Vue 3 and TypeScript single-page application mounted by Laravel Blade and routed with Vue Router. Vite builds the host entrypoints and package workspaces. The root `resources/css/admin.css` owns the shared Admin shell and global `--mc-*` tokens; feature packages ship their own Vue components and CSS. The shared `@itassistance-bd/ui` package contains reusable form, feedback, and table components.

The visual direction applies to people administering users, roles, permissions, settings, and operational records. Their work depends on scanning data and completing forms accurately. The interface should feel dependable and structured while keeping dense, repeated work easy to read. This is an **Operate** interface: familiar navigation and controls remain recognizable; the visual identity is expressed through the shell palette, typography, data density, and restrained component treatment.

### Design intent

- **Color:** deep navy navigation, existing professional blue action color, cool light-neutral page ground, white content surfaces, and semantic status colors.
- **Type:** retain the system sans-serif stack already used by the Admin; use a measured size and weight scale, with tabular numerals for counts and data.
- **Layout:** persistent desktop navigation and a clear top bar frame a left-aligned, grid-based work area. At small widths, the navigation becomes the established drawer and content stacks without document-level horizontal scrolling.
- **Principles:** clear hierarchy, readable dense data, consistent controls, accessible state changes, and little decorative treatment. One distinctive anchor is the deep-navy navigation spine with a clear blue active state; the working surfaces stay light and task-focused.

```text
Desktop
┌──────────────┬──────────────────────────────────────────────────────┐
│ Navy sidebar │ Header: location · search · notifications · profile  │
│              ├──────────────────────────────────────────────────────┤
│ Navigation   │ Page title and primary action                        │
│              │ Metrics / filters / content panels                    │
│              │ Data table or form                                    │
└──────────────┴──────────────────────────────────────────────────────┘

Mobile
┌────────────────────────────────────────┐
│ Header: menu · location · key actions  │
├────────────────────────────────────────┤
│ Page title and primary action           │
│ Stacked metrics, panels, forms, tables  │
└────────────────────────────────────────┘
       Navigation opens as a modal drawer
```

This avoids a generic arrangement of identical elevated cards: use cards for grouped summaries or independent work areas, while forms and tables can occupy the content plane directly when that makes the task clearer.

## 2. Token proposal

These are proposed shared tokens, not claims about current runtime values. Keep the `--mc-*` namespace and consolidate shared values in the single root token block in `resources/css/admin.css`. Component and package CSS should consume semantic variables rather than restating shared hex colors. Page-specific styles may add local tokens when a real component need warrants them.

### Color

| Token | Proposed value | Role |
|---|---|---|
| `--mc-sidebar` | `#14243D` | Admin navigation surface |
| `--mc-sidebar-hover` | `#203653` | Navigation hover surface |
| `--mc-sidebar-active` | `#29466D` | Active navigation surface |
| `--mc-sidebar-text` | `#E6EDF6` | Primary sidebar text and icons |
| `--mc-sidebar-muted` | `#B8C6D8` | Secondary sidebar text |
| `--mc-accent` | `#2563EB` | Primary action and active marker; retain current blue |
| `--mc-accent-hover` | `#1D4ED8` | Primary-action hover |
| `--mc-on-accent` | `#FFFFFF` | Text and icons on primary actions |
| `--mc-canvas` | `#F4F6FA` | Application background |
| `--mc-surface` | `#FFFFFF` | Cards, panels, dialogs, controls |
| `--mc-ink` | `#17233B` | Primary text and headings |
| `--mc-muted` | `#526175` | Secondary body text |
| `--mc-subtle` | `#64748B` | Metadata and quiet labels; use only where contrast remains sufficient |
| `--mc-line` | `#DCE3EC` | Borders, dividers, table rules |
| `--mc-accent-soft` | `#EFF6FF` | Selected/active light surface |
| `--mc-good` | `#15803D` | Success text and status |
| `--mc-good-soft` | `#F0FDF4` | Success surface |
| `--mc-warn` | `#92400E` | Warning text and status |
| `--mc-warn-soft` | `#FFFBEB` | Warning surface |
| `--mc-bad` | `#B42318` | Error/destructive text and status |
| `--mc-bad-soft` | `#FEF2F2` | Error surface |

Use status iconography or text as well as color. Test actual foreground/background pairs at implementation time; normal text must reach at least 4.5:1 contrast, and focus indicators and meaningful graphical boundaries need their own contrast checks. Do not assume a token is compliant on every surface merely because it works on white.

### Typography

Keep the existing system stack as the default. It avoids an external font request, renders immediately, and already matches the app’s product-tool context. Use a single sans-serif family for interface text; do not add a second display face or a monospaced face except where code or identifiers need one.

| Role | Proposed size / line height | Weight |
|---|---:|---:|
| Page title | 28–32 / 1.2 | 650–700 |
| Section title | 20–22 / 1.3 | 600–650 |
| Card or group title | 17–18 / 1.35 | 600 |
| Body and form help | 15–16 / 1.5 | 400 |
| Table body | 14–15 / 1.45 | 400–500 |
| Control text and labels | 14 / 1.4 | 500–600 |
| Table heading | 13–14 / 1.35 | 600 |
| Caption and metadata | 12–13 / 1.4 | 400–500 |
| KPI value | 30–36 / 1.1 | 650–700 |

Reserve 12px for short, nonessential metadata. Do not shrink content text to fit a layout; wrap or reflow instead. Use tabular numerals for counts, dates, and comparable values where alignment improves scanning.

### Spacing, shape, elevation, and motion

| Family | Proposed scale |
|---|---|
| Spacing | 4, 8, 12, 16, 20, 24, 32, 40, 48px |
| Control height | 44px standard touch-friendly target; dense table filters may use 40px only where the surrounding hit target remains usable |
| Radius | 6px compact tags; 8px controls and menus; 10–12px panels; 14px dialogs |
| Borders | 1px semantic line token; stronger outline for focus, selected rows, and invalid fields |
| Card shadow | `0 1px 3px rgb(15 23 42 / 5%), 0 6px 18px rgb(15 23 42 / 4%)` |
| Floating shadow | `0 16px 36px rgb(15 23 42 / 16%)` for menus and dialogs only |
| Motion | 140–200ms for color/opacity/transform state feedback; no decorative entrance choreography |

Prefer spacing and border hierarchy over shadows. Animate only properties needed for state feedback. Respect `prefers-reduced-motion`, retain visible focus, and keep focus clear of sticky bars and overlays.

## 3. Application shell

### Sidebar and navigation

- Desktop: dark navy vertical navigation, brand at the top, grouped navigation labels, visible current-page state, and version/footer information at the bottom. Preserve desktop collapse behavior and existing permission-filtered items.
- Mobile: retain the existing off-canvas drawer and breakpoint behavior. Keep the drawer and scrim state synchronized; closed mobile navigation must remain inert and absent from assistive technology. Maintain opening focus, Escape and scrim dismissal, focus restoration, and inert page content while open.
- Keep text labels with icons. Use the existing `AdminIcon` SVG vocabulary; do not introduce emoji or mix icon families casually.
- Indicate current location with text-weight and a marker/surface as well as color. Preserve `aria-current="page"` on active links.

### Header and page frame

- Keep the sticky top bar compact, aligned with the content grid, and layered above page content only where necessary.
- Preserve breadcrumb/location, page search, quick navigation, notification panel, and account/profile actions. Maintain distinct accessible names and keyboard behavior for each.
- Use consistent content gutters that contract at tablet and mobile sizes. Let page content set its own readable width rather than applying a restrictive fixed-width shell to tables or reports.
- Preserve the skip link and main-content target. Route changes should continue to establish a clear page heading and location.

### Dashboard

Prioritize a page title and current workspace context, followed by summary metrics, user growth, readiness/system health, recent activity, and available shortcuts. Use data visualizations only where the current dashboard supports them; preserve accessible text summaries and labels. On narrow screens, stack metrics and work areas in reading order. Do not invent telemetry, percentages, or operational claims to decorate the dashboard.

### Search, notifications, profile, and overlays

- Page search: keep the existing keyboard shortcut and result navigation. Give the input a programmatic label in addition to its placeholder. Search result links remain ordinary links.
- Notification panel: preserve the dynamic unread count, readable timestamps, error/empty states, and route to the notification center.
- Profile control: preserve disclosure semantics and sign-out error/loading feedback; keep a focusable close path and Escape behavior.
- Dialogs: use a real dialog name, move focus into modal dialogs, trap sequential keyboard focus, close on Escape where appropriate, and restore focus to the invoking control. Mark outside content inert only while modal. Preserve scroll containment on narrow screens.

## 4. Shared component specifications

The existing `@itassistance-bd/ui` package is the source for shared Vue controls. Reuse and refine those primitives before creating package-specific variants.

| Component family | Existing implementation | Design specification |
|---|---|---|
| Buttons | `CoreButton` | Primary, secondary, quiet, and destructive hierarchy; stable dimensions; explicit loading/disabled states; labels describe the action. |
| Fields and inputs | `CoreField`, `CoreTextInput`, password, color, checkbox | Visible associated labels; persistent help where needed; inline errors and invalid state; consistent height, border, and focus ring. |
| Selects | `CoreSearchSelect`, `CoreMultiSelect` | Keep native keyboard expectations, clear selected values, search, empty state, and removal affordance. |
| Forms | `CoreFormSection` and feature forms | Group fields by task, preserve entered values on validation failure when safe, show field-level errors, and keep save/cancel actions predictable. |
| Tables | `CoreDataTable` plus package-specific result tables | Preserve server-side search/filter/sort/page contracts; labeled sortable headers; readable row density; empty/loading/error states; responsive horizontal scroll only within the table region with a visible cue. |
| Dialogs | `CoreConfirmDialog` and feature dialogs | Explicit title and description, correct modal focus behavior, clear cancel/confirm labels, destructive emphasis where appropriate, contained scrolling. |
| Toasts and feedback | `CoreToast` | Concise success/error/information feedback; `aria-live` announcement; never steal focus; inline field errors remain adjacent to their fields. |
| Charts | Dashboard SVG chart components | Keep labels, legend/summary and status meaning understandable without color alone. Do not animate essential values. |
| Icons | `AdminIcon` and package SVGs | Consistent stroke/size; hide decorative icons from assistive technology; accessible names on icon-only controls. |

### Form and table states

Each data surface must distinguish initial loading, no matching results, empty source data, request failure, validation failure, disabled state, and successful completion. Do not collapse these into an empty table or color-only state. Table overflow must be local to the table container. Toolbars, filters, pagination, and primary actions should wrap or stack rather than widen the document.

## 5. Access, compatibility, and scope boundaries

- Authentication remains Laravel session, Fortify/Sanctum, and the existing Auth SPA flow. Do not change route guards, redirect behavior, CSRF handling, password/reset/verification workflows, or session semantics as part of visual work.
- The router and shell may hide links or redirect users based on current permissions for clarity. Laravel authorization remains authoritative for every API request and mutation.
- Preserve all API methods, payloads, response envelopes, validation rules, imports/exports, audit behavior, role grants, database schemas, migrations, and business workflows.
- Do not infer an Admin screen from a Composer package. CRUD Engine is opt-in infrastructure with no generic production route. Plugin Runtime and Project Generator are runtime/CLI facilities, not current Admin UI modules.
- The public `resources/views/welcome.blade.php` is intentionally outside this Admin design system. Keep the page appropriate to the public landing context; do not copy the Admin sidebar or dashboard onto it.

## 6. Responsive and accessibility acceptance

Verify rebuilt assets in a real browser at 320, 375, 390, 425, 768, 820, 1024, and 1440px. For all routed Admin pages and important dialog states, confirm:

1. No document-level horizontal overflow; tables and long previews scroll inside named regions with visible scroll cues.
2. Sidebar/drawer behavior, keyboard reachability, focus entry/restoration, Escape handling, scrim dismissal, touch sizing, and desktop sidebar availability.
3. Dashboard metric and content grids reflow without clipping; forms, toolbars, buttons, profile and notification panels fit.
4. Import preview, errors, and dialog content remain usable when the viewport is narrow or short.
5. Every interactive control has a visible focus state and accessible name; form labels are associated; active route state is programmatically exposed.
6. Text/background and non-text UI boundaries meet the applicable contrast target; meaning never depends on color alone.
7. Reduced-motion settings suppress nonessential motion without hiding state or feedback.
8. Browser console, page errors, and frontend requests show no new failures; existing UI, type, PHP, and browser suites pass.

Use the current responsive tests and add narrow regression coverage as part of a separately approved implementation. A successful build alone does not establish browser acceptance.

## 7. Baseline observations to recheck before implementation

These are current-source observations, not newly implemented fixes:

- `resources/css/admin.css` already has one shared `:root` block with `--mc-*` color, control, radius, shadow, spacing, and typography values, but several selectors still use raw colors. Consolidation should be selective and preserve module-specific styles.
- Current admin shell uses a white sidebar and blue active treatment; the approved proposal changes the sidebar surface to navy while retaining blue as the primary action color.
- Current search dialog's search input relies on placeholder text without an explicit accessible label.
- `UserImportDialog.vue` declares itself modal; verify and address focus entry/trapping/restoration and background modality as an implementation requirement.
- The latest Phase 4 audit also reported muted-text contrast below normal-text guidance for some dashboard metadata. Recheck exact foreground/surface pairs after token mapping.
- The current repository contains package CSS entrypoints and a shared Admin stylesheet. Confirm production bundle order and visual output after any future token changes.

The user-provided concept image was not present in the pasted specification or repository inventory available during this planning run. This specification uses the written Premium Light Enterprise direction; pixel matching to the original concept remains open until that reference is supplied or located.
