# SparkSprint Integrity & Visitors Manager 0.1.0
Independent admin-only plugin. Tools > SS Integrity & Visitors.

- On-demand read-only HTTPS/HTTP homepage check for configured site only. Bounded fetch, no redirects, no raw HTML retained. Detects Google measurement/tag/container IDs in source. Does not establish ownership or runtime delivery.
- Per-day aggregate snapshot from verified GA4 data: users, sessions, views, confirmed enquiries and consultation bookings. Days can be corrected by resubmission. Blank is unknown; missing metrics cannot become zero. Active users are user-days in a multi-day sum.
- Source dashboard links for Google and social platforms. No platform credentials, calls, external outreach, tracking scripts, cookies or individually identifying data. Existing consent mechanisms remain necessary.
- Admin capability and POST nonces required; maximum 366 daily entries. Automatic GA4 Data API sync is not yet implemented. No claims of live collection or conversion tracking unless provider reports verify them.

Test on a disposable WordPress installation before activation. Check administrator-only access; save and replace a synthetic daily snapshot, confirm zero differs from unknown; verify an expected tag on the site's own homepage, and confirm no public endpoint or tracking script is installed.
