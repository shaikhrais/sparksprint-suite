"""Confirm the planned public-page inventory has real registered shortcode routes and internal targets."""
import json
import pathlib
import re

root = pathlib.Path(__file__).resolve().parents[2]
folder = root / "docs/public-pages"
pages = json.loads((folder / "manifest.json").read_text())["pages"]
slugs = {row["slug"] for row in pages}
assert len(pages) == len(slugs), "duplicate page slug"
shortcodes = set()
for path in (root / "plugins").rglob("*.php"):
    if "tests" in path.parts:
        continue
    shortcodes.update(re.findall(r"""add_shortcode\(\s*['"]([^'"]+)""", path.read_text()))
for page in pages:
    body = (folder / page["file"]).read_text()
    assert body.strip(), page["slug"] + " empty"
    missing = set(re.findall(r"\{\{site:([a-z0-9-]+)\}\}", body)) - slugs
    assert not missing, (page["slug"], missing)
    used = set(re.findall(r"\[(sparksprint_[a-z_]+)", body))
    assert used <= shortcodes, (page["slug"], used - shortcodes)
print(f"{len(pages)} planned public pages: content, declared internal targets and shortcode registrations verified statically.")
