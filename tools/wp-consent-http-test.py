"""Check real Set-Cookie metadata on a disposable localhost WordPress fixture only."""
import json
import os
import time
from urllib.parse import quote
from urllib.request import Request, urlopen

assert os.getenv("GITHUB_ACTIONS") == "true", "CI only"
url = "http://127.0.0.1:18089/wp-consent-http-fixture.php"
now = int(time.time())

def consent(preferences=False, statistics=False, marketing=False, expired=False):
    data = dict(policy="ci-synthetic", at=now-120 if expired else now,
                until=now-1 if expired else now+3600,
                preferences=preferences, statistics=statistics, marketing=marketing)
    return "sscm_choice_v1=" + quote(json.dumps(data, separators=(",", ":")), safe="")

def inspect(label, cookie, expected):
    req = Request(url, headers={"Cookie":cookie} if cookie else {})
    with urlopen(req, timeout=10) as response:
        assert response.status == 200
        body = json.load(response)
        headers = response.headers.get_all("Set-Cookie") or []
    names = {x.split("=", 1)[0].strip() for x in headers if x.startswith("sscm_ci_")}
    assert names == expected, label + " optional response-cookie mismatch"
    assert body["functional"] is True
    assert body["statistics"] == ("sscm_ci_statistics" in expected)
    assert body["marketing"] == ("sscm_ci_marketing" in expected)
    for h in headers:
        if h.startswith("sscm_ci_"):
            attrs = {v.strip().lower() for v in h.split(";")[1:]}
            assert {"secure", "httponly", "samesite=lax", "path=/"} <= attrs
    # Output only synthetic names and booleans, never cookie contents.
    print("PASS C40", label, "optional response cookie names:", sorted(names))

inspect("fresh", None, set())
inspect("reject", consent(), set())
inspect("statistics-only", consent(statistics=True), {"sscm_ci_statistics"})
inspect("marketing-only", consent(marketing=True), {"sscm_ci_marketing"})
inspect("expired", consent(statistics=True, marketing=True, expired=True), set())
print("PASS C40 actual loopback HTTP Set-Cookie positive and negative controls; no production/provider traffic.")
