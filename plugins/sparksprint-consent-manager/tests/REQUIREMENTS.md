# Modular 52-requirement acceptance architecture

- `requirements/C01.cjs` through `C52.cjs`: one independently traceable contract each, with source references, expected evidence and mapped lanes. 27 contain direct standalone assertions against the shared consent implementation; the remaining contracts identify evidence needed from WordPress, provider, accessibility, inventory or manual QA. No contract marks itself PASS simply because it exists.
- `requirements-fixture.cjs`: reusable synthetic browser fixture; both legacy regression tests and individual contract assertions use it.
- `run-52.cjs`: executes available local lanes and each direct assertion, continues after failures, reports all 52 independent statuses and separate lane results. No production requests are initiated by default.
- Runtime stays in the shared consent engine, WordPress core integration, records and inventory modules; avoid 52 duplicated implementations.

Run `node tests/run-52.cjs --synthetic` from the plugin root for local checks. `node tests/run-52.cjs evidence.json` is the strict release gate: exit 0 only when all 52 are independently PASS; a result entry must have `status`, `reference`, `observedAt`, and `detail`. Authentic dated independent evidence from the authorized production tests is required; missing evidence stays NOT_TESTED, OFF stays OFF. Never substitute synthetic success for production provider receipt, private role coverage or legal certification.
