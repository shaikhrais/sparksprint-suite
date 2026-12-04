"""Cookie-manager package source hygiene; reports paths only, never secret values.
This narrow review complements CI, not a claim that unrelated repository history is clean.
"""
from pathlib import Path
import re
root = Path(__file__).resolve().parents[1]
rules = [
    re.compile(r"-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----"),
    re.compile(r"\b(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{40,}|AKIA[A-Z0-9]{16}|AIza[A-Za-z0-9_-]{35})\b"),
    re.compile(r"(?i)\b(?:client_secret|api_secret|access_token|private_key|password)\b\s*(?:=|=>|:)\s*['\"][A-Za-z0-9_./+=-]{12,}['\"]"),
]
paths = [root / "sparksprint-consent-manager.php", *(root / "assets").rglob("*"), *(root / "includes").rglob("*")]
files = [p for p in paths if p.is_file()]
findings = []
for p in files:
    if p.suffix.lower() not in {".php", ".js", ".css", ".json", ".html", ".md", ".txt"}:
        continue
    content = p.read_text(encoding="utf-8")
    for n, rule in enumerate(rules, 1):
        if rule.search(content):
            findings.append((str(p.relative_to(root)), n))
if findings:
    for path, rule in findings:
        print(f"Review required: {path}; rule {rule}")
    raise SystemExit(1)
print(f"PASS C51 scoped cookie plugin source scan: {len(files)} files, no configured secret patterns found.")
