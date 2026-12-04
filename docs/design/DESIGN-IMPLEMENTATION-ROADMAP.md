# Laravel Master Core — Design Implementation Roadmap

**Status:** Proposed; no implementation authorized by this document
**Design system:** [Premium Light Enterprise](MASTER-DESIGN-SYSTEM.md)
**Module inventory:** [Current route and package mapping](MODULE-DESIGN-MAPPING.md)

## 1. Guardrails

This roadmap describes a future UI-only rollout. It does not authorize changes to Vue, CSS, Blade, PHP, APIs, dependencies, authentication, permissions, database schema/data, or workflows. Each implementation phase needs its own approval and must preserve all pre-existing worktree changes.

Keep Laravel session/authentication and CSRF behavior, routes, endpoint methods and payloads, database structures, permission gates, validation rules, audit/notification behavior, imports/exports, CRUD lifecycle, and business logic unchanged. UI visibility is never a security boundary. Do not add fictional modules, routes, dashboard metrics, settings, or module lifecycle actions.

## 2. Proposed rollout

### Phase A — Baseline and token contract

**Scope:** Reconfirm current route/package inventory, identify CSS ownership/order, record screenshots and browser behavior for the current state, and finalize the proposed token table in `MASTER-DESIGN-SYSTEM.md`.

**Dependencies:** Approved design specification; a copy/reference for the user-approved concept image if pixel-level matching is expected; review of current uncommitted files before edits.

**Acceptance:** Every token has one shared owner; foreground/background pairs are measured; existing package-specific styling and route/permission ownership are documented; source baseline is reproducible without altering user data.

### Phase B — Shared application shell

**Scope:** Admin sidebar, header, breadcrumb/location, page search, quick navigation, notifications, profile dropdown, responsive drawer, base page frame, and focus/interaction treatments.

**Dependencies:** Phase A token approval; current Phase 4A drawer changes and current accessibility findings reviewed against source.

**Acceptance:** Desktop collapse and mobile drawer work at 320–1440px; closed mobile navigation is inert; open drawer focus and restoration work; Escape and scrim dismissal work; active route and permissions are preserved; keyboard, screen-reader names, visible focus, reduced motion, and contrast are verified in a browser.

### Phase C — Shared controls and authentication surfaces

**Scope:** `@itassistance-bd/ui` buttons, fields, inputs, select/multiselect, checkboxes, confirmation dialogs, toast feedback, form sections, data tables, and Auth page forms.

**Dependencies:** Stable shared tokens/shell; controls verified in isolation and in at least one real consuming module.

**Acceptance:** Existing component APIs and validation behavior are preserved; controls have labels and focus/disabled/loading/error states; modal dialogs manage focus and outside interaction; table keyboard semantics and local overflow remain intact; visual treatment is consistent across Auth and Admin entrypoints.

### Phase D — Registered Admin feature modules

Implement package pages in cohesive groups, verifying each group before moving on:

1. User Management list/forms/details/trash/import/export.
2. Roles, Permissions, User Role Assignment, and Access Denied.
3. Settings dynamic groups, branding upload, save/reset and feedback.
4. Audit Logs, Module Manager, System Health, and Notifications.

**Dependencies:** Shared component and shell acceptance; module owners and backend contracts remain unchanged.

**Acceptance:** For each registered path, existing controls and workflows still work; permissions and API requests are unchanged; loading/error/empty/success states are distinguishable; data tables and forms reflow; import previews and error rows remain keyboard-scrollable and readable.

### Phase E — Dashboard and system-wide verification

**Scope:** Dashboard statistics, charts, readiness/activity areas, shortcut presentation, final consistency and route-by-route regression.

**Dependencies:** Shared shell and relevant components have stabilized so dashboard polish does not diverge from the system.

**Acceptance:** Dashboard values and chart meaning remain tied to existing data; charts have text alternatives; responsive content order is logical; all current route states pass UI and isolated browser workflows; production-built CSS order has been checked; no unexpected console errors, failed frontend requests, or document-level overflow remain.

### Phase F — Host adoption and documentation closeout

**Scope:** Verify the package-owned style exports in a consuming Laravel host, document any host-specific constraints, and update the design specification only with approved decisions supported by implementation evidence.

**Acceptance:** Workspace and consuming-package builds pass with installed dependencies only; no destructive cleanup or production data changes; adoption instructions are complete; visual changes are reviewed against the approved reference at final target sizes.

## 3. Cross-phase acceptance checklist

### Functional and compatibility

- [ ] Routes, route guards, redirect behavior, API contracts, and endpoint payloads are unchanged.
- [ ] Authentication, CSRF, session, permission, and server-side authorization behavior is unchanged.
- [ ] Validation rules, data models, migrations, and persisted data are unchanged.
- [ ] Import/export, CRUD, audit, notification, setting-save, and role-assignment workflows behave as before.
- [ ] No route or feature has been inferred solely from a package name, API, fixture, or historical proposal.

### Visual and interaction

- [ ] One shared semantic token source; package CSS retains only justified local rules.
- [ ] Hierarchy, spacing, colors, borders, radii, controls, and states are consistent without flattening page-specific needs.
- [ ] Text is readable; important foreground/background pairs meet at least 4.5:1 for normal text; focus and non-text boundaries checked separately.
- [ ] All links and buttons remain keyboard-operable with visible focus; labels and accessible names are present.
- [ ] Dialogs and drawers enter/contain/restore focus correctly and expose correct semantics.
- [ ] Reduced-motion preference is respected; animation is brief, meaningful, and interruptible.

### Responsive and build verification

- [ ] Browser checks at 320, 375, 390, 425, 768, 820, 1024, and 1440px use freshly rebuilt assets.
- [ ] Document-level overflow checked across current registered pages; table scroll remains local and visibly indicated.
- [ ] Dashboard, forms, tables, dialog actions, notifications, profile, import preview, and error table checked for clipping and touch use.
- [ ] UI test suite, Vue TypeScript check, production build, and relevant isolated browser suite pass.
- [ ] Browser console, page errors, and frontend request failures are reported independently from unit/build results.
- [ ] Final Git diff and status confirm only specifically approved files changed; unrelated modified and untracked work is preserved.

## 4. Delivery and rollout controls

- Obtain separate approval for implementation scope before editing application sources.
- Make changes by shared surface/package with reviewable diffs. Do not combine visual work with unrelated cleanup or refactoring.
- Do not install or update packages as part of the design rollout unless separately approved.
- Do not run migrations or modify production data for visual verification. Use the existing guarded browser-test isolation process.
- Rebuild without clearing existing outputs. Keep screenshots and reports in unique QA locations; do not delete existing artifacts.
- If a regression or new serious accessibility defect appears, stop the relevant implementation slice, record file/location/reproduction/impact, and request approval for the correction scope.

## 5. Known dependencies and unresolved questions

1. Locate or provide the approved Premium Light Enterprise concept image if exact visual matching is a requirement. The pasted text supplied direction but not an image asset.
2. Confirm the intended Git/distribution status of the currently untracked `packages/core/plugin-runtime/`; its presence is documented as current worktree state, not a commitment to a new UI module.
3. Reconcile the historical Phase 12 Categories UI report with current route source before any future UI route work. Current `createAdminRoutes()` does not register Categories.
4. Recheck accessibility issues recorded in the latest source audit: page-search input labeling, User Import modal focus management, and dashboard muted-text contrast.
5. Verify package CSS production order after shared token adoption; current entrypoints import multiple package style bundles and `admin.css`.
