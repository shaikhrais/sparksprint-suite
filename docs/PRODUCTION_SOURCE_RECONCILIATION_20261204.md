# Production source reconciliation — 2026-12-04

Source: successful UpdraftPlus plugin-only backup, started 10:38 ET and completed 10:40 ET. Baseline: `3254e8f95562b1f7652aa52420f116913a026780`. This is a source inventory, not a database, configuration export, deployment or assertion that every file is synchronized. No production content or credentials included.

| Module | Production version | Baseline GitHub version | Entry-point status |
|---|---:|---:|---|
| sparksprint-analytics | 0.2.9 | 0.2.9 | Byte match |
| sparksprint-audit | 0.1.0 | 0.1.0 | Byte match |
| sparksprint-backup | 0.1.6 | 0.1.6 | Byte match |
| sparksprint-booking | 0.1.1 | 0.1.2 | Different |
| sparksprint-campaigns | 0.2.4 | 0.1.0 | Different |
| sparksprint-cf7-duplicate-guard | 0.1.0 | 0.1.0 | Imported exact source |
| sparksprint-commerce | 0.2.0 | 0.1.0 | Different |
| sparksprint-content | 0.7.1 | 0.1.0 | Different |
| sparksprint-contracts | 0.2.27 | Missing | Missing |
| sparksprint-customers | 0.4.7 | 0.1.0 | Different |
| sparksprint-email-automation | 0.2.8 | Missing | Missing |
| sparksprint-erp-master | 0.3.8 | Missing | Missing |
| sparksprint-integrations | 0.2.0 | 0.1.0 | Different |
| sparksprint-kanban | 0.2.0 | Missing | Missing |
| sparksprint-leads | 0.1.7 | 0.1.7 | Byte match |
| sparksprint-mail | 0.2.9 | 0.1.0 | Different |
| sparksprint-manager | 0.2.3 | 0.2.2 | Different |
| sparksprint-messaging | 0.1.0 | Missing | Missing |
| sparksprint-meta-leads | 0.1.1 | Missing | Missing |
| sparksprint-notifications | 0.1.1 | 0.1.1 | Byte match |
| sparksprint-partners | 0.2.0 | 0.1.0 | Different |
| sparksprint-portal | 0.8.19 | 0.1.4 | Different |
| sparksprint-projects | 0.2.2 | 0.1.0 | Different |
| sparksprint-proposals | 0.3.3 | 0.1.0 | Different |
| sparksprint-reporting | 0.3.6 | 0.1.0 | Different |
| sparksprint-role-dashboards | 0.2.14 | Missing | Missing |
| sparksprint-sales | 0.3.1 | 0.1.0 | Different |
| sparksprint-seo | 0.4.3 | 0.1.0 | Different |
| sparksprint-services | 0.2.0 | 0.1.0 | Different |
| sparksprint-subscriptions | 0.2.1 | 0.1.0 | Different |
| sparksprint-support | 0.4.0 | 0.1.0 | Different |
| sparksprint-team | 0.1.0 | 0.1.0 | Byte match |
| sparksprint-visitors | 0.1.0 | 0.1.0 | Byte match |
| sparksprint-voip | 0.1.6 | 0.1.1 | Different |
| sparksprint-website-manager | 0.5.8 | 0.1.0 | Different |
| sparksprint-workflows | 0.1.0 | 0.1.0 | Byte match |

The CF7 duplicate guard entry point was imported from the actual backup after comparison against the already-public production fixture. Preserve repository-only tests and documentation. Review production-only source and template assets for proprietary content, customer information and credentials before publication; do not overwrite repository-newer modules without reconciling their changes.
