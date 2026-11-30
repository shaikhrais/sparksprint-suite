# Fuse HTML5 design reference — SparkSprint

Source: separately held Fuse React 17.0.0 Vite skeleton archive, read-only inspection, and PrimeCare's metadata-only skeleton inventory. The archive contains 389 TypeScript/TSX/CSS/SCSS source files matching the inventory count; 817 ZIP entries include supporting assets, folders, and documentation. The separately held Next.js skeleton has 373 source files and is not a second set of SparkSprint components.

No commercial vendor source, fonts, icons, illustrations, screenshots or React bundle are copied into this repository. The SparkSprint library is an original semantic HTML/CSS/JavaScript equivalent of useful visual and interaction patterns, not a React/Flutter port or a vendor product. Existing SparkSprint WordPress authentication, role-scoped data, actions and permissions remain authoritative.

## Reference inventory (source files, not individual visual widgets)

| Category | Files |
|---|---:|
| Auth Infrastructure | 25 |
| Configuration Or Infrastructure | 62 |
| Demo Reference | 4 |
| Core Component | 103 |
| Example Page | 5 |
| Route Definition | 3 |
| Auth Reference | 14 |
| Error Page | 2 |
| Page Support | 1 |
| Shared Component | 105 |
| Layout Component | 65 |
| **Total** | **389** |

The 105 shared-component files include **97 rich-text editor/Tiptap implementation and extension files**, 3 data-table files, and 5 other shared UI files. The 65 layout files include 32 shared layout components, 31 files distributed across three layout variants, and 2 layout configuration/registry files. The 78 MUI import identifiers include hooks, types, color palettes, theme utilities and framework helpers; these are not 78 separate visible UI widgets.

## Core family coverage map

| Reference family | SparkSprint HTML5 design-system disposition |
|---|---|
| FuseAuthProvider / FuseAuthorization | Existing WordPress authentication and authorization; not reimplemented in JavaScript. |
| FuseLayout / FuseNavigation | Responsive workspace shell, hierarchical navigation and search. |
| FusePageCarded / FusePageSimple | Consistent page heading, cards, sections and grid layouts. |
| FuseDialog | Native accessible dialog pattern; use when a workflow requires confirmation. |
| FuseCountdown | Optional timer/status widget, only if a genuine business use exists. |
| FuseExample / FuseHighlight | Owner-only component showcase and safe static examples; no vendor source display. |
| FuseLoading / FuseSplashScreen / FuseSuspense | Honest loading/status presentation where existing asynchronous workflows actually wait. |
| FuseScrollbars | Browser-native scrolling, accessible scrolling containers. |
| FuseSearch / FuseShortcuts | Existing portal navigation search and owner shortcuts, no sensitive cross-role search. |
| FuseSettings / FuseTheme / FuseThemeSelector | Original design tokens and scoped display preferences; public theme and permissions unchanged. |
| FuseSidePanel | Responsive navigation and panel/drawer patterns. |
| FuseSvgIcon | Original or standard locally drawn SVG icon primitives. |
| Link / NavLinkAdapter / withRouter | Native same-origin links and fixed WordPress routes; no replacement router. |

Other meaningful visual categories: buttons/groups, input fields, select, checkboxes and radios, chips/status, avatar/identity, cards/paper, table, breadcrumbs, toolbar, tabs, headings, alerts, confirmation dialog, menu, disclosure, drawer, progress/status, responsive grids and spacing. Framework-only React hooks, context, Material-UI theming utilities, and editor extension internals are not individual HTML5 visual components. Rich text editing, specialized charts and advanced data-table interactions require separately scoped, accessible original implementations if the business needs them.

A reference family does not imply implementation or verified visual parity. Review the exact SparkSprint library showcase, runtime tests and authenticated screenshot artifact for actual supported components. No new system, vendor installation, external requests or production release is implied by this reference.
