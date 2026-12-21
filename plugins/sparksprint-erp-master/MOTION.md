# SparkSprint motion system

Central Tabler styles provide practical motion (140 ms interaction, 240 ms content, 340 ms expressive), stagger capped at 60 ms, finite animations, reduced-motion support and print-safe styles. Native controls, form submission, permissions, routing and data remain unchanged. The existing transition manager uses delayed skeleton feedback and an accessible existing busy status. No additional library or network request.

Sources: [Material 3 motion](https://m3.material.io/styles/motion/overview/how-it-works), [IBM Carbon motion](https://v10.carbondesignsystem.com/guidelines/motion/overview/), [browser performance](https://web.dev/articles/animations-guide), [reduced-motion](https://web.dev/learn/accessibility/motion).

The CSS is a small browser-native interpretation of these guidelines, not a replacement for Tabler or a reproduction of another system.

## Motion Settings

On supported ERP pages, use Motion settings near the top of the content area to choose fast, normal or relaxed speed and independently toggle the 15 animation groups. The preference is stored only in local browser storage; it has no effect on accounts, access or actions. Reset restores defaults. OS reduced-motion takes priority. Turning loading motion off retains static progress feedback.

## Component assignment catalog

- Accordion: disclosures
- Alert: feedback
- App bar: navigation
- Autocomplete: forms
- Avatars: media
- Backdrop: dialogs
- Badges: badges
- Bottom navigation: navigation
- Box: layout
- Breadcrumbs: navigation
- Button group: buttons
- Buttons: buttons
- Cards: cards
- Checkboxes: forms
- Chips: badges
- Container: layout
- Dialogs: dialogs
- Dividers: layout
- Drawers: disclosures
- Floating action button: buttons
- Grid: layout
- Grid legacy: layout
- Image list: media
- Links: navigation
- Lists: tables
- Masonry: layout
- Menus: disclosures
- Modal: dialogs
- Number field: forms
- Pagination: navigation
- Paper: cards
- Popover: disclosures
- Popper: disclosures
- Progress: charts
- Radio buttons: forms
- Rating: forms
- Selects: forms
- Skeleton: loading
- Slider: forms
- Snackbars: feedback
- Speed dial: disclosures
- Stack: layout
- Steppers: tables
- Switches: forms
- Table: tables
- Tabs: navigation
- Text fields: forms
- Timeline: tables
- Toggle button: buttons
- Tooltips: feedback
- Transfer list: forms
- Transitions: page
- Typography: layout

These are group assignments for the 53 kitchen-sink families, not a claim that every individual object across all plugins was inspected. Shared controls use state feedback; native tooltips, fields and document content are never replaced or artificially delayed.
