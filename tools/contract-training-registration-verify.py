#!/usr/bin/env python3
"""Independent one-page reference registration readback; disposable CI only."""
import hashlib
import json
import math
import os
from pathlib import Path
import re
import subprocess
import tempfile

if os.environ.get("GITHUB_ACTIONS") != "true" or os.environ.get("SS_SCREENSHOT_CONTEXT") != "disposable":
    raise SystemExit("Disposable CI only.")
root = Path(os.environ["SS_SCREENSHOT_DIR"])
prefix = "Fictional-SparkSprint-Training-Registration"
original, canonical, signed = [root / (prefix + "-" + suffix + ".pdf") for suffix in ("Original", "Canonical", "Signed")]
layout = json.loads((root / (prefix + "-Layout.json")).read_text())
audit = json.loads((root / (prefix + "-Audit.json")).read_text())
evidence = audit["evidence"]
snapshot = evidence["snapshot"]
sha = lambda b: hashlib.sha256(b).hexdigest()
compact = lambda obj: json.dumps(obj, ensure_ascii=False, separators=(",", ":")).encode()
font_sha = "9c142b2e515832c0dfc4ff8b8ea18f40314943bf937b72e2b23c4661bac14cc6"
assert sha(compact(evidence)) == audit["evidence_sha256"]
assert sha(compact(snapshot)) == evidence["snapshot_sha256"]
assert sha(original.read_bytes()) == layout["pdfSha256"] == snapshot["origin_source_sha256"]
assert sha(canonical.read_bytes()) == snapshot["canonical_sha256"]
assert sha(signed.read_bytes()) == evidence["final_pdf_sha256"]
assert len({sha(f.read_bytes()) for f in (original, canonical, signed)}) == 3
assert layout["version"] == 1 and layout["pages"] == 1 and len(layout["fields"]) == 13

expected = {
    "company": "Example Studio Inc.", "first": "Alex", "last": "Example",
    "email": "register@example.test", "title": "Marketing Coordinator",
    "phone": "9055550100", "cancel": False, "training": "2010-10-12 (DEMO)",
    "job": "Campaign Management", "dietary": "Vegetarian",
    "expectations": "Learn campaign planning.\nImprove client communication.",
}
expected_types = {
    "company": "company", "first": "text", "last": "text", "email": "email",
    "title": "title", "phone": "phone", "cancel": "checkbox",
    "training": "dropdown", "job": "radio", "dietary": "text",
    "expectations": "multiline", "client-sign": "signature", "agency-sign": "signature",
}
layout_fields = {f["id"]: f for f in layout["fields"]}
assert {k: f["type"] for k, f in layout_fields.items()} == expected_types
assert all(f["required"] is True and f["page"] == 1 for f in layout_fields.values())
assert evidence["schema"] == "sparksprint-disposable-allura-placement-v7"
assert snapshot["fields"]["script_types"] == {"client": {"signature": True}, "agency": {"signature": True}}
events = evidence["events"]
assert [x["event"] for x in events] == ["issued", "client_signed", "agency_signed"]
assert events[1]["actor"] != events[2]["actor"]
assert all(x["snapshot_sha256"] == evidence["snapshot_sha256"] for x in events)
assert all(x["reviewed"] is True and x["electronic_consent"] is True and x["authority_attested"] is True for x in events[1:])
assert events[1]["field_values"] == expected
# PHP stores empty associative sets as [] on JSON encoding.
assert events[2]["field_values"] in ({}, [])
for role, event, name in (("client", events[1], "Alex Example"), ("agency", events[2], "Taylor Example")):
    assert event["typed_name"] == name
    assert event["placement_values"] == {role + "-sign": name}
    adoption = event["script_adoption"]
    assert set(adoption) == {"signature"} and "drawing_adoption" not in event
    mark = adoption["signature"]
    content = {k: v for k, v in mark.items() if k != "sha256"}
    assert content == {"style": "allura-v1", "font": "Allura", "font_sha256": font_sha, "text": name}
    assert sha(compact(content)) == mark["sha256"]

descriptors = {f["field_id"]: f for f in snapshot["fields"]["scalars"]}
for group in snapshot["fields"]["placements"].values():
    for f in group:
        assert f["field_id"] not in descriptors
        descriptors[f["field_id"]] = f
assert set(descriptors) == set(layout_fields)
geometry = snapshot["geometry"]
assert len(geometry) == 1 and len(evidence["final_geometry"]) == 1
g = geometry[0]
w, h = g["width_px"], g["height_px"]
assert g["width_pt_x2"] == w and g["height_pt_x2"] == h
assert 72 <= w <= 1800 and 72 <= h <= 1800 and w*h <= 3_000_000
for field_id, f in descriptors.items():
    source = layout_fields[field_id]
    assert f["type"] == source["type"] and f["role"] == source["role"] and f["required"] is True
    x, y = math.ceil(source["x"]*w), math.ceil(source["y"]*h)
    expected_rect = {"page": 1, "x": x, "y": y,
                     "width": min(w, math.floor((source["x"]+source["width"])*w))-x,
                     "height": min(h, math.floor((source["y"]+source["height"])*h))-y}
    assert f["rect"] == expected_rect, (field_id, f["rect"], expected_rect)
    if "options" in source: assert f["options"] == source["options"]

def run(*args):
    return subprocess.run(args, check=True, capture_output=True).stdout

source_text = " ".join(run("pdftotext", str(original), "-").decode().split())
for label in ["Training registration form", "Company", "First name", "Last name", "Email address", "Title", "Phone",
              "Cancel registration", "252 Training Session 2010", "Job function", "Dietary requirements",
              "Expectations", "Applicant signature", "Agency acknowledgement"]:
    assert label in source_text, f"Missing supplied reference label {label}"

for filename in (original, canonical, signed):
    info = run("pdfinfo", "-f", "1", "-l", "1", str(filename)).decode()
    assert re.search(r"^Pages:\s+1\s*$", info, re.M)
    assert re.search(r"^Encrypted:\s+no\s*$", info, re.M | re.I)
    assert re.search(r"^Form:\s+none\s*$", info, re.M | re.I)
    assert not re.search(r"^JavaScript:\s+yes", info, re.M | re.I)
    assert b"0 embedded files" in run("pdfdetach", "-list", str(filename))
    if filename != original:
        assert not run("pdftotext", str(filename), "-").strip()
        match = re.search(r"^Page(?:\s+1)?\s+size:\s+([\d.]+)\s+x\s+([\d.]+)\s+pts", info, re.M)
        assert match and float(match[1]) == w/2 and float(match[2]) == h/2, info

def ppm(path):
    data = path.read_bytes()
    m = re.match(rb"P6\s+(\d+)\s+(\d+)\s+255\s", data)
    assert m
    pw, ph = int(m[1]), int(m[2])
    rgb = data[m.end():]
    assert len(rgb) == pw*ph*3
    return pw, ph, rgb

def navy(rgb, offset):
    r, g, b = rgb[offset:offset+3]
    return r < 100 and g < 130 and b > r+15 and b > g+10

with tempfile.TemporaryDirectory() as tmp:
    d = Path(tmp)
    for filename, label, geom in ((canonical, "frozen", geometry), (signed, "signed", evidence["final_geometry"])):
        assert geom[0]["width_px"] == w and geom[0]["height_px"] == h
        lines = run("pdfimages", "-list", str(filename)).decode().splitlines()[2:]
        assert len(lines) == 1
        cols = lines[0].split()
        assert int(cols[3]) == w and int(cols[4]) == h and cols[5:9] == ["rgb", "3", "8", "jpeg"]
        run("pdfimages", "-j", str(filename), str(d/(label+"-jpeg")))
        images = list(d.glob(label+"-jpeg-*.jpg"))
        assert len(images) == 1 and sha(images[0].read_bytes()) == geom[0]["jpeg_sha256"]
        run("pdftoppm", "-r", "144", str(filename), str(d/label))
    pw, ph, src = ppm(d/"frozen-1.ppm")
    fw, fh, final = ppm(d/"signed-1.ppm")
    assert (pw, ph) == (fw, fh) == (w, h)
    rects = []
    for field_id, descriptor in descriptors.items():
        r = descriptor["rect"]
        rects.append(r)
        visible = 0
        for y in range(r["y"], r["y"]+r["height"]):
            for x in range(r["x"], r["x"]+r["width"]):
                offset = (y*w+x)*3
                visible += navy(final, offset) and not navy(src, offset)
        assert visible > 25, f"Visible completed mark missing from exact field rectangle: {field_id} ({visible})"
    # Check every new strong navy pixel remains near an approved field. JPEG ringing is tolerated.
    outside = 0
    for y in range(h):
        for x in range(w):
            offset = (y*w+x)*3
            if not navy(final, offset) or navy(src, offset):
                continue
            if not any(r["x"]-12 <= x < r["x"]+r["width"]+12 and r["y"]-12 <= y < r["y"]+r["height"]+12 for r in rects):
                outside += 1
    assert outside < 1000, f"Unexpected newly visible mark pixels outside fields: {outside}"

print("PASS: one-page reference registration; original/canonical/signed and audit hashes; all 13 exact field rectangles and completed values; both pinned Allura styles; confined visible marks; no embedded object or active PDF form.")
