# SparkSprint Forms product roadmap

Original implementation informed by publicly documented competitor capabilities:
- https://wpforms.com/features/
- https://ninjaforms.com/documentation/
- https://fluentforms.com/pricing/
- https://codecanyon.net/item/quform-wordpress-form-builder/706149

Status is source implementation only until specific CI, WordPress and browser evidence is recorded. Existing SparkSprint CRM/Booking forms remain unchanged until a tested migration.

| # | Capability | State |
|---|---|---|
| 1 | Visual drag/drop and keyboard ordering | Pending |
| 2 | Template library | Pending |
| 3 | Multiple named drafts | Implemented, tests pending |
| 4 | Saved draft preview | Implemented |
| 5 | Typed field library | Initial nine types implemented |
| 6 | Styling and theme controls | Pending |
| 7 | Mobile responsive layout | Pending browser QA |
| 8 | Gutenberg block | Pending |
| 9 | Elementor integration | Pending |
| 10 | Existing CRM form shortcode adapter | Implemented |
| 11 | Submit-time validation | Initial schema implemented |
| 12 | Conditional logic | Pending |
| 13 | Multi-step forms | Pending |
| 14 | Conversational forms | Pending |
| 15 | Save/resume | Pending |
| 16 | File uploads | Pending |
| 17 | Calculations | Pending |
| 18 | Quizzes | Pending |
| 19 | Surveys | Pending |
| 20 | Signatures | Pending |
| 21 | Private entries | Pending |
| 22 | Entry search/filter | Pending |
| 23 | CSV/Excel export | Pending |
| 24 | PDF export | Pending |
| 25 | Email notifications | Pending |
| 26 | Confirmations | Pending |
| 27 | Spam protection | Pending standalone |
| 28 | Role-based access | Admin draft only |
| 29 | Privacy export/erase and retention | Pending |
| 30 | Scheduling/limits | Pending |
| 31 | CRM integration | Existing adapters; standalone mapping pending |
| 32 | Webhook integrations | Pending |
| 33 | Google Sheets | Pending |
| 34 | Email marketing | Pending |
| 35 | Payment gateways | Pending |
| 36 | Registration forms | Pending |
| 37 | Booking forms | Existing adapter only |
| 38 | Form analytics | Pending |
| 39 | GA4 and Meta events | Pending consent-gated standalone verification |
| 40 | Import/export reusable schemas | Pending |

Release sequence: standalone published form revisions, private submissions, validation and privacy controls; builder UX and templates; notification/CRM actions; integration and advanced modules; commercial packaging and documentation. Do not send analytics personal details or treat failed/duplicate submissions as conversions. No external tracker installation or activation by default.
