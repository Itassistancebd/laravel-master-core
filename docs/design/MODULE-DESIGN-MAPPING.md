# Laravel Master Core — Module Design Mapping

**Status:** Proposed mapping based on current checkout source
**Scope:** Registered Admin screens, shared interfaces, and nearby non-UI packages
**Source of truth:** Current `resources/js/admin/routes.ts`, package route factories, Auth router, page components, and package manifests

## 1. Architecture and route composition

The Laravel 12 host renders Blade entrypoints and mounts Vue applications. `resources/js/auth.ts` creates the authenticated Admin SPA; `resources/js/settings.ts` mounts the Settings entrypoint into the same Auth router and shell. Both import `resources/css/admin.css` and package CSS. `resources/js/admin/routes.ts` composes the dashboard with routes exported by the feature packages. `packages/core/auth/resources/js/src/router.ts` adds guest and support pages, protects `/app/*`, and delegates permission checks to the Roles & Permissions package.

Current explicit Admin route records are listed below. User Management contributes one parent route with five child screens, so it is mapped by its actual child paths. The Auth router also handles guest/support routes and a protected `/app/*` catch-all. `/app/account-security` is rendered through that Auth catch-all and the Auth page component. The navigation links are permission-filtered for usability; backend Gates and policies remain authoritative.

The actual code-owned `CoreModuleRegistry` contains these ten Module Manager catalog entries: Foundation, Settings, Authentication & Security, User Management, Roles & Permissions, Audit Logs, Module Registry & Manager, System Health & Readiness, Notifications & Notification Center, and CRUD Engine. This is a package inventory, not a claim that each entry has its own routed page. Their current UI status is mapped below.

## 2. Current Admin modules and screens

| Package / feature | Current screens and paths | Existing behavior and components | Design needs and responsive considerations |
|---|---|---|---|
| Shared Admin shell | Wraps `/app/*` and `/admin/settings`; shell route context; topbar, sidebar, search, quick navigation, notifications, profile, skip link | `AdminShell.vue`, `AdminIcon.vue`; grouped Workspace/System/Account navigation; permission-aware visibility; desktop collapse and mobile drawer | Apply navy sidebar and consistent shell tokens; preserve the Phase 1/2/4A focus, keyboard, inert, Escape, and focus-restoration behavior; keep controls clear and operable on touch widths. |
| Dashboard | `/app` | `DashboardPage.vue`, `DashboardStatCard.vue`, `DashboardUsersTable.vue`, `DashboardReadinessDonut.vue`; workspace metrics, user-growth SVG, health/readiness, activity and shortcuts | Maintain hierarchy and accessible chart summaries; stack summary cards and panels at narrow widths; avoid fake or unsupported metrics. |
| User Management | `/app/users`, `/app/users/create`, `/app/users/trash`, `/app/users/:user`, `/app/users/:user/edit` | `UserManagementLayout`, `UserListPage`, `UserFormPage`, `UserDetailsPage`, `UserTrashPage`; list filters/actions, lifecycle, create/edit/details, trash/restore/permanent delete; CSV import/export dialogs/actions | Keep table controls in the table/content bounds; group form sections; make destructive actions explicit; keep Import dialog focus and scroll behavior correct; preview/error tables use bounded horizontal scrolling. |
| Roles & Permissions | `/app/roles`, `/app/permissions`, `/app/users/:user/roles`, `/app/access-denied` | `RolesPage`, `PermissionsPage`, `UserRolesPage`, `AccessDeniedPage`; permission checks and assignment workflows | Show role-to-permission relationships legibly; keep access-denied state informative; UI visibility never substitutes for backend authorization. |
| Audit Logs | `/app/audit-logs` | `AuditLogsPage`; read-only event list with category and other filters | Data-dense filters and timestamps need stable wrapping; preserve read-only semantics and server pagination/filter contract. |
| Module Manager | `/app/modules` | `ModulesPage`; read-only, allowlisted Core package inventory and readiness states | Distinguish readiness statuses by label and icon as well as color; keep the table searchable and responsive; do not add lifecycle controls. |
| System Health & Readiness | `/app/system-health` | `SystemHealthPage`; authenticated read-only endpoint diagnostics | Present scope and limitations of checks clearly; separate healthy/degraded/error states; no unsupported health claims. |
| Notifications | `/app/notifications` | `NotificationCenterPage`; recipient-owned inbox, read/unread state, empty/error/loading states | Make read state and timestamps scannable; ensure status is not communicated by color alone; preserve recipient-only behavior. |
| Settings | `/admin/settings` | `SettingsApp.vue`; dynamic groups, text/color/select/multiselect/checkbox controls, branding asset upload, save/reset, field errors and toast/dialog feedback | Use shared field primitives; keep group navigation and Save/Reset actions obvious; preserve unsaved draft boundaries and API validation feedback. |
| Authentication and account support | `/login`, `/forgot-password`, `/reset-password/:token`, `/email/verify`, `/user/confirm-password`; `/app/account-security` through `/app/*` | `AuthPage.vue`; login, reset, verification, confirm-password, and account security/session-inventory presentation | Keep guest and protected contexts distinct; preserve authentication redirects, CSRF, session, password and verification behavior; keep forms readable and mobile-friendly. |

### Current route count and historical discrepancy

The explicit `createAdminRoutes()` composition currently yields 15 records when the five nested User Management child screens and four Roles & Permissions screens are counted individually. The Auth router adds five explicit guest/support routes plus a protected `/app/*` catch-all and fallback. An older Phase 12 report lists `/app/categories` as a CRUD Engine pilot route; the current Admin route composition and current route factories do **not** register Categories. Do not include it in an implementation scope unless a later source inventory confirms it has been reintroduced.

## 3. Shared UI and visual ownership

### Shared package

`packages/core/ui` is the Vue UI workspace (`@itassistance-bd/ui`). It provides `CoreButton`, `CoreField`, `CoreTextInput`, `CoreColorInput`, `CoreCheckbox`, `CoreSearchSelect`, `CoreMultiSelect`, `CoreFormSection`, `CoreConfirmDialog`, `CoreToast`, and table primitives including `CoreDataTable`. Its shared styles live in `packages/core/ui/src/styles/forms.css`. Feature packages own their page-specific components and package styles.

### Global and package CSS

- `resources/css/admin.css` owns the Admin shell, base Admin typography/control styling, dashboard layout, responsive shell rules, and the root `--mc-*` tokens.
- `resources/css/app.css` is the host's general/public asset entrypoint; public Blade welcome styling is not automatically part of the Admin visual contract.
- Feature packages contain `resources/js/dev-styles.css` and Vue-scoped styles or their package style entry. The host Auth/Settings entrypoints import the CSS for selected packages plus the shared Admin stylesheet.
- `AdminIcon.vue` is the shared shell SVG icon component. Existing package illustrations/charts are SVG/component-based.

The proposal centralizes shared values in `admin.css` and maps component CSS to semantic tokens; it does not require deleting local styles or flattening module ownership. Production CSS order and each package's distribution build need verification during implementation.

## 4. Packages present without a current Admin screen

| Package / facility | Current UI status | Mapping constraint |
|---|---|---|
| Core Foundation | Shared Laravel configuration, health/API foundation; no distinct Admin page | Treat as host/service infrastructure, not a screen. |
| Master Core package | Package composition/distribution; no distinct route factory in the Admin UI | Do not invent a Core overview page. |
| CRUD Engine | Opt-in reusable query/response and Vue CRUD behavior; no generic production routes or standalone Admin page | Resource-owning package must provide its own routes, authorization, policies, forms, and domain-specific screens. Current source has no Categories route despite the historical Phase 12 pilot report. |
| Plugin Runtime | PHP runtime/discovery/manifest infrastructure; no Admin UI route or frontend package | Do not design an installer/lifecycle panel from runtime presence. Its directory is currently untracked in this worktree; source-control/package status is unresolved separately. |
| Project Generator | Standalone CLI under `packages/tools/project-generator`; Composer dev dependency; no Admin SPA route | Keep its command-line workflow outside the Admin module map. |
| Public welcome page | `/` returns `resources/views/welcome.blade.php` | Preserve a separate public-facing visual identity; no Admin shell treatment. |

## 5. Cross-module design rules

- Shared shell and controls use the approved token proposal in `MASTER-DESIGN-SYSTEM.md`.
- Feature pages retain their current user journeys, route paths, endpoint contracts, permission gates, and ownership boundaries.
- Prefer Core UI primitives. Where a package currently uses a specialized table or custom markup, migrate only if shared behavior fits without losing its documented interaction or response contract.
- Data-heavy pages use local table overflow with an accessible region name and a visible horizontal-scroll cue where needed.
- Forms use associated visible labels, field-level errors, disabled/loading/success feedback, and consistent control geometry.
- Dialogs and popovers retain proper naming, keyboard/focus behavior, dismissal, scroll containment, and return-focus behavior.
- Status and charts use label/shape/text in addition to hue. All type, focus, and state colors require pair-level contrast checks.

## 6. Verification inventory

Existing source tests include Admin routes and dashboard tests; package UI tests for Auth, Settings, Users, Roles & Permissions, Audit Logs, Module Manager, System Health, Notifications, shared UI controls, and CRUD helpers; and browser tests under `tests/browser/` for responsive Admin navigation, Categories historical workflow, core completion flows, and user/import workflows. Treat tests as evidence for their actual current assertions only. During implementation, refresh the route inventory from source and run the UI suite, Vue TypeScript check, build, and the relevant isolated browser tests. Do not claim an Admin screen merely because a PHP API package or a test fixture exists.

## 7. Open mapping questions

1. The approved concept image is not in this repository inventory or included in the pasted text. This mapping follows the written Premium Light Enterprise direction only.
2. The current checkout has uncommitted pre-existing modifications, including Admin CSS/Shell and User Import UI changes. Re-review those files against the approved spec before any implementation; do not treat this planning document as permission to overwrite or stage those changes.
3. The Plugin Runtime package exists in the current worktree and root Composer configuration but is untracked in Git. Confirm its intended source-control/distribution status separately; it is not a UI route either way.
