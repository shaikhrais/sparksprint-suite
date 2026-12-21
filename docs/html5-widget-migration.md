# SparkSprint UI component inventory and production migration

This is the complete current Kitchen Sink inventory, grouped by source. The 53 base families plus 9 variants, 6 charts, 31 reference widget patterns and 6 advanced examples are not 105 distinct production endpoints; several overlap. The demo examples use synthetic data only and must not be copied into a live data panel.

## Base HTML5 families (53)
Accordion, Alert, App bar, Autocomplete, Avatars, Backdrop, Badges, Bottom navigation, Box, Breadcrumbs, Button group, Buttons, Cards, Checkboxes, Chips, Container, Dialogs, Dividers, Drawers, Floating action button, Grid, Grid legacy, Image list, Links, Lists, Masonry, Menus, Modal, Number field, Pagination, Paper, Popover, Popper, Progress, Radio buttons, Rating, Selects, Skeleton, Slider, Snackbars, Speed dial, Stack, Steppers, Switches, Table, Tabs, Text fields, Timeline, Toggle button, Tooltips, Transfer list, Transitions, Typography.

## Card variants (9)
Basic, Outlined, Image media, Media, Action area, Multiple actions, Selectable, Review, Media control.

## Chart examples (6)
Area, Line, Column, Bar, Donut, Radial.

## Reference dashboard patterns (31)
- Project (13): Summary, Overdue, Issues, Features, Issue activity, Task distribution, Schedule, Team members, Yearly expenses, Budget details, Weekly expenses, Budget distribution, Monthly expenses.
- Finance (5): Current statement, Budget, Account balance, Previous statement, Recent transactions.
- Analytics (9): Language, Visitors vs page views, Age, Conversions, New vs returning, Visits, Gender, Impressions, Visitor overview.
- Market reference (4): Watchlist, Market chart, Value summary, Buy/sell form (excluded; not part of agency ERP).

## Advanced interactive examples (6)
Searchable data table, Multi-step intake, Formatted text editor, Kanban board, Interactive chart, Milestones and timeline.

## Production migration by component family
| Pattern | Existing source / real data | State |
|---|---|---|
| KPI / outlined / action cards and icons | Role dashboards admin, caller, manager, delivery, customer; account portfolio customer module | Updated in spectrum candidate; verify runtime |
| Native progress / meter / status | Existing caller, manager, delivery, owner CRM data; shared ratio helper | Updated, no ratio for empty/unknown denominator |
| Donut and column | Owner lead outcomes and six-month snapshot | Existing measured-data charts, visual polish |
| Timeline / stepper | Owner customer journey, workflows | Owner sequence updated; no false completion status |
| Campaign planning / expenses / conversions | Campaign Planning, same private records | Candidate 0.2.3 colorful cards and stage bars; test before deploy |
| Search/sort table and Kanban | Existing CRM, role records and tables | Existing real modules, further visual rollout and keyboard tests |
| Charts requiring visitor/demographic data, sparklines, expense trend | Analytics and Reporting | Use provider-verified data or explicit unavailable; never fill with sample values |
| Finance account balance/recent transactions | Commerce ledger / payment evidence | No bank balance claim; use ledger evidence only |
| Media and image controls, formatted editor | Creative Studio and contract/email builders | Existing module flow; avoid duplicate editors |
| Tabs, modals, disclosures, forms, choices, buttons, navigation, alerts, skeleton and transitions | Existing portal and central Tabler component assets | Reuse on actual forms; no fake progress or unverified actions |
| Non-applicable rating/reviews or buy/sell | None | Keep review placeholders and trading disabled; do not create false public ratings |

Use the original central library and Tabler primitives rather than adding a new application. Keep role permissions and links unchanged, minimum performance overhead and reduced-motion support. For every genuinely useful remaining pattern, require an actual data source, accessible keyboard/visual state, and tests on desktop/mobile. [Tabler components](https://docs.tabler.io/ui/components), [Tabler dashboard and chart expansion](https://tabler.io/blog/tabler-1.5), [native progress](https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/progress).
