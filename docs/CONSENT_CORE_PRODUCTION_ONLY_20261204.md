# Current-release production-only acceptance — SparkSprint 0.1.9
Started 2026-12-04 20:46 UTC after owner clarified live production verification only. No staging/local/fixture or earlier-version result counts as a production pass. Deployed version 0.1.9, commit `fa7560f79b2e101ebccbf3dc0dbe712deacb80e4`, package SHA256 `d29cb4b0e628890118784898f58dfb152913d04ddfdbb64b277022fd15bebeb5`. Underlying service delivery/provider work is deferred. Pass scope refers to the explicitly tested routes and behaviors, not universal certification.

| ID | Current-live status | Evidence or outstanding scope |
|---|---|---|
| C01 | PASS | Anonymous current-release smoke fresh state no optional tracking. |
| C02 | PASS | Current anonymous smoke explicit rejection stored all false. |
| C03 | PASS | [Current live normal-choices run 4](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47422083817): accept-all actual cookie flags true/true/true and reloaded UI same. |
| C04 | PASS | [Current live statistics-only run 5](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47423724729): false/true/false stored and restored after reload. |
| C05 | PASS | Current approved audit route marketing-only excludes analytics. |
| C06 | PASS | Current anonymous preference-only excludes optional tracking. |
| C07 | PASS | Reject, accept, statistics, preferences and [marketing-only reload](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47427010841) verified on current production v0.1.9. |
| C08 | PASS | Current anonymous reopen and change without login. |
| C09 | NOT LIVE-VERIFIED | Expiry boundary verified in isolated tests, not current production. |
| C10 | NOT LIVE-VERIFIED | Policy version mismatch isolated, not changing actual policy to test. |
| C11 | NOT LIVE-VERIFIED | Malformed state isolated, no production state tampering. |
| C12 | NOT LIVE-VERIFIED | Blocked storage isolated; native live test not yet evidenced. |
| C13 | PASS | Native Firefox GPC verified on current public Cookie Policy. |
| C14 | PASS | Current browser cookie scope, secure, Lax, expiry. |
| C15 | NOT LIVE-VERIFIED | Retention and quota boundary intentionally not stressed on real records. |
| C16 | NOT LIVE-VERIFIED | Access to local records/CSV configured; not exported real records for test. |
| C17 | NOT LIVE-VERIFIED | Unauthorized role scenario not run on production. |
| C18 | PASS | Current browser-native offline receipt failure kept optional choices off. |
| C19 | PASS | Current one banner on tested public routes; no recognized competing CMP. |
| C28 | PARTIAL | Actual admin session preserved; real customer cart/form behavior not exercised. |
| C29 | PASS | Current anonymous public fresh/reject no recognized optional cookie or tracking. |
| C40 | PARTIAL | Current public responses no optional Set-Cookie headers; no actual production cooperating optional server positive control. |
| C41 | PASS | Current production admin Start new scan: 5/29 public routes, home/privacy/about/services/clients HTTP200. |
| C42 | PARTIAL | Current real metadata captured; unknown classification only controlled. |
| C43 | PASS | Current authorized five-page static scanner displays response status, metadata-only XFN link and cookie names, no values; dynamic browser inventory metadata-only also verified. |
| C44 | PASS | Current live 17-row policy, conditional vendor entries explicitly labeled, withdrawal instructions preserved. |
| C45 | PASS | Current desktop/mobile screenshots equal accept/reject prominence. |
| C46 | PASS | Current production Cookie Policy v0.1.9: keyboard open, tab order, customise focus, all three categories, save and returned focus; solid 3px indicator on every control. |
| C47 | PASS | Current desktop/mobile screenshots manually verified no overlap and responsive wrap. |
| C48 | PARTIAL | Current live contrast/reduced motion/320px reflow; actual 200% browser zoom not yet verified. |
| C49 | PASS | Current cold navigation three independent public pages, one current banner asset, no recognized tracking; cache header status unavailable. |
| C50 | NOT LIVE-VERIFIED | Old ZIP retained; deliberate live rollback is not needed and risks service interruption. |
| C51 | NOT LIVE-VERIFIED | Exact release source/build evidence is not a live visitor test. |
| C52 | PARTIAL | Current live reports separate metadata/requests/receipt evidence; strict all-live acceptance register incomplete. |

Current baseline: **20 PASS, 0 PENDING, 5 PARTIAL, 9 NOT LIVE-VERIFIED**. Production verification is not established by controlled results. No unsafe stress, deliberate live corruption, unauthorized access, real lead submission or provider activation. This report will be updated as actual current-release tests complete.

Current release evidence sources:
- [Run 4 layout](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47406774826)
- [Run 6 contrast/reflow](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47409791037)
- [Run 7 GPC](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47410244779)
- [Bounded current receipt outage](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47416944269)
- [Bounded current cold pages](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47418609670)
- [Bounded current inventory](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47420376506)
- [Public Cookie Policy](https://sparksprint.ca/cookie-policy/)

20:49 UTC: run 4 directly confirmed current live reject and accept-all cookie flags persisted after reload. Overall workflow partial before statistics-only evidence, HTTP200 observed and no known tracking. Do not misclassify missing evidence as defect. C03 newly passed; C07 incomplete until all choices persist on current release. No repeat rapid production requests.

20:57 UTC: statistics-only single scenario passed on current v0.1.9 public Cookie Policy, flags false/true/false saved/reloaded, final reject, no known tracking. C04 passed, C07 still pending preference/marketing reloads.

21:08 UTC: [granular run 6](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47425358720) confirmed preferences-only true/false/false stored and reloaded, HTTP200, no known tracking. Test harness did not complete marketing-open; isolate marketing-only in a fresh browser at next spaced run. No new full pass yet.

21:17 UTC: [marketing-only run 7](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47427010841) succeeded; false/false/true persisted and restored, HTTP200, current asset and root. C07 now passed. Next: bounded admin static scanner for C41/C43.

21:27 UTC: current production WordPress consent manager Start new scan completed five published routes (/, /privacy-policy/, /about/, /services/, /clients/); each HTTP200. Only XFN gmpg.org metadata hint, no response-cookie names in these rows, no values. C41/C43 passed. Next keyboard accessibility.

21:37 UTC: production Cookie Policy showed one banner root and one v0.1.9 asset. Enter opened preferences and focused Reject; Tab to Accept and Customise; Enter focused Preferences; Tab through Statistics, Marketing, Reject, Accept, Customise and Save. All focused controls had solid 3px outline. Enter saved all-denied selection, hid panel, restored focus to Privacy preferences. C46 passed.

21:47 UTC: production-only verification concluded at 20 PASS, 5 PARTIAL, 9 NOT LIVE-VERIFIED. The available cloud browser interface exposes page interactions rather than native zoom controls; actual 200% browser zoom remains unverified, not inferred from CSS or 320px responsive results. The remaining controlled scenarios involve expiry/policy/malformed or unavailable storage, receipt retention/quota, record export/access restrictions, rollback and source/CI evidence; actual provider activation remains deferred. These are not production failures; production-only completeness is not established. See the separate functional acceptance report for controlled evidence. No production settings changed during these checks.
