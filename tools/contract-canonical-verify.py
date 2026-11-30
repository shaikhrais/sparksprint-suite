#!/usr/bin/env python3
"""Independent Poppler readback of synthetic private canonical raster output, CI only."""
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile

if os.environ.get("GITHUB_ACTIONS") != "true" or os.environ.get("SS_SCREENSHOT_CONTEXT") != "disposable":
    raise SystemExit("Disposable CI only.")
root = Path(os.environ["SS_SCREENSHOT_DIR"])
pdf = root / "Fictional-Canonical-Raster-Review-Required.pdf"
source = root / "Fictional-Field-Designer-Source.pdf"
manifest = json.loads((root / "Fictional-Canonical-Raster-Manifest.json").read_text())
sha = lambda b: hashlib.sha256(b).hexdigest()
assert sha(pdf.read_bytes()) == manifest["derivative_sha256"]
assert sha(source.read_bytes()) == manifest["origin_source_sha256"]
assert manifest["derivative_sha256"] != manifest["origin_source_sha256"]
geometry = manifest["geometry"]
assert len(geometry) == 2

def run(*args):
    return subprocess.run(args, check=True, capture_output=True).stdout

info = run("pdfinfo", "-f", "1", "-l", "2", str(pdf)).decode()
assert re.search(r"^Pages:\s+2\s*$", info, re.M)
assert re.search(r"^Encrypted:\s+no\s*$", info, re.M)
assert not re.search(r"^JavaScript:\s+yes", info, re.M)
assert re.search(r"^Form:\s+none\s*$", info, re.M | re.I)
for i, g in enumerate(geometry, 1):
    match = re.search(rf"^Page\s+{i}\s+size:\s+([\d.]+)\s+x\s+([\d.]+)\s+pts", info, re.M)
    assert match, info
    assert float(match[1]) == g["width_pt_x2"] / 2
    assert float(match[2]) == g["height_pt_x2"] / 2
    assert 72 <= g["width_px"] <= 1800 and 72 <= g["height_px"] <= 1800

images = run("pdfimages", "-list", str(pdf)).decode().splitlines()[2:]
assert len(images) == 2, images
for i, (line, g) in enumerate(zip(images, geometry), 1):
    cols = line.split()
    assert int(cols[0]) == i and cols[2] == "image"
    assert int(cols[3]) == g["width_px"] and int(cols[4]) == g["height_px"]
    assert cols[5:9] == ["rgb", "3", "8", "jpeg"], cols
assert b"0 embedded files" in run("pdfdetach", "-list", str(pdf))
assert not run("pdftotext", str(pdf), "-").strip(), "Raster derivative unexpectedly has selectable text."

with tempfile.TemporaryDirectory() as temp:
    prefix = Path(temp) / "jpeg"
    run("pdfimages", "-j", str(pdf), str(prefix))
    extracted = sorted(Path(temp).glob("jpeg-*.jpg"))
    assert len(extracted) == 2
    for file, g in zip(extracted, geometry):
        assert sha(file.read_bytes()) == g["jpeg_sha256"], "Embedded JPEG bytes changed"
    render = Path(temp) / "render"
    run("pdftoppm", "-r", "36", str(pdf), str(render))
    ppm = sorted(Path(temp).glob("render-*.ppm"))
    assert len(ppm) == 2
    for i, file in enumerate(ppm):
        data = file.read_bytes()
        match = re.match(rb"P6\s+(\d+)\s+(\d+)\s+255\s", data)
        assert match, "Unsupported Poppler PPM header"
        width, height = int(match[1]), int(match[2])
        rgb = data[match.end():]
        assert len(rgb) == width * height * 3
        if i == 0:
            colored = sum(r > 150 and g < 80 and b < 80 for r, g, b in zip(rgb[0::3], rgb[1::3], rgb[2::3]))
        else:
            colored = sum(b > 150 and r < 80 and g < 80 for r, g, b in zip(rgb[0::3], rgb[1::3], rgb[2::3]))
        assert colored / (width * height) > .005, "Rendered expected colored fixture missing"

print("PASS: independent Poppler canonical SHA, original SHA, page geometry, exact embedded JPEG SHA, two distinct rendered pages, no form/text/attachments.")

# Independent readback of actual candidate-only flattened typed-signature browser workflow.
frozen = root / "Fictional-Signing-Canonical-Test.pdf"
signed = root / "Fictional-Flattened-Signed-Test.pdf"
audit = json.loads((root / "Fictional-Flattened-Signed-Test-Audit.json").read_text())
evidence = audit["evidence"]
snapshot = evidence["snapshot"]
compact = lambda obj: json.dumps(obj, ensure_ascii=False, separators=(",", ":")).encode()
assert sha(compact(evidence)) == audit["evidence_sha256"]
assert sha(compact(snapshot)) == evidence["snapshot_sha256"]
assert sha(frozen.read_bytes()) == snapshot["canonical_sha256"]
assert sha(signed.read_bytes()) == evidence["final_pdf_sha256"]
assert evidence["final_pdf_sha256"] != snapshot["canonical_sha256"]
assert [x["event"] for x in evidence["events"]] == ["issued", "client_signed", "agency_signed"]
assert [x["typed_name"] for x in evidence["events"][1:]] == ["Fictional Client Signer", "Fictional Agency Signer"]
assert all(x["electronic_consent"] is True and x["authority_attested"] is True and x["reviewed"] is True for x in evidence["events"][1:])
assert evidence["events"][1]["actor"] != evidence["events"][2]["actor"]
assert snapshot["fields"]["client"]["field_id"] == evidence["events"][1]["field_id"]
assert snapshot["fields"]["agency"]["field_id"] == evidence["events"][2]["field_id"]
for filename in (frozen, signed):
    info = run("pdfinfo", "-f", "1", "-l", "2", str(filename)).decode()
    assert re.search(r"^Pages:\s+2\s*$", info, re.M)
    assert re.search(r"^Form:\s+none\s*$", info, re.M | re.I)
    assert not re.search(r"^JavaScript:\s+yes", info, re.M)
    assert b"0 embedded files" in run("pdfdetach", "-list", str(filename))
    assert not run("pdftotext", str(filename), "-").strip()
    for i, g in enumerate(snapshot["geometry"], 1):
        match = re.search(rf"^Page\s+{i}\s+size:\s+([\d.]+)\s+x\s+([\d.]+)\s+pts", info, re.M)
        assert match and float(match[1]) == g["width_pt_x2"] / 2 and float(match[2]) == g["height_pt_x2"] / 2
assert snapshot["geometry"][1] == evidence["final_geometry"][1], "Unsigned page must keep exact original JPEG"
assert snapshot["geometry"][0]["jpeg_sha256"] != evidence["final_geometry"][0]["jpeg_sha256"]

def ppm_rgb(path):
    data = path.read_bytes()
    match = re.match(rb"P6\s+(\d+)\s+(\d+)\s+255\s", data)
    assert match
    w, h = int(match[1]), int(match[2])
    rgb = data[match.end():]
    assert len(rgb) == w * h * 3
    return w, h, rgb

def navy(rgb, offset):
    r, g, b = rgb[offset:offset + 3]
    return r < 75 and g < 100 and b > r + 18 and b > g + 12

with tempfile.TemporaryDirectory() as directory:
    d = Path(directory)
    for filename, prefix, geom in ((frozen, "frozen", snapshot["geometry"]), (signed, "signed", evidence["final_geometry"])):
        run("pdfimages", "-j", str(filename), str(d / (prefix + "-jpeg")))
        files = sorted(d.glob(prefix + "-jpeg-*.jpg"))
        assert len(files) == 2
        for image, g in zip(files, geom):
            assert sha(image.read_bytes()) == g["jpeg_sha256"]
        run("pdftoppm", "-r", "144", str(filename), str(d / prefix))
    a = sorted(d.glob("frozen-*.ppm"))
    b = sorted(d.glob("signed-*.ppm"))
    assert len(a) == len(b) == 2
    assert a[1].read_bytes() == b[1].read_bytes(), "Unmarked page raster must remain identical"
    w, h, original = ppm_rgb(a[0])
    w2, h2, final = ppm_rgb(b[0])
    assert (w, h) == (w2, h2) == (snapshot["geometry"][0]["width_px"], snapshot["geometry"][0]["height_px"])
    rects = [snapshot["fields"][role]["rect"] for role in ("client", "agency")]
    for rect in rects:
        assert rect["page"] == 1
        colored = 0
        for y in range(rect["y"], rect["y"] + rect["height"]):
            for x in range(rect["x"], rect["x"] + rect["width"]):
                offset = (y * w + x) * 3
                colored += navy(final, offset) and not navy(original, offset)
        assert colored > 100, "Visible typed mark missing from its assigned rectangle"
        # Signature sits on a deliberately colored original page. Ignore ink and JPEG ringing;
        # the background underneath the glyph gaps must remain predominantly green, not white.
        tinted = preserved = 0
        for y in range(rect["y"] + 4, min(rect["y"] + 39, rect["y"] + rect["height"])):
            for x in range(rect["x"] + 4, min(rect["x"] + 260, rect["x"] + rect["width"])):
                off = (y * w + x) * 3
                r0, g0, b0 = original[off:off + 3]
                if g0 > 205 and g0 - b0 > 12 and g0 - r0 > 6:
                    tinted += 1
                    r1, g1, b1 = final[off:off + 3]
                    preserved += abs(r0-r1) <= 18 and abs(g0-g1) <= 18 and abs(b0-b1) <= 18
        assert tinted > 1000, "Colored source background missing behind signature"
        assert preserved / tinted > .55, "Transparent signature failed to preserve source background"

    # Recompression may alter a few neighboring pixels. The marks themselves must stay localized.
    outside = 0
    for y in range(h):
        for x in range(w):
            if any(r["x"] - 12 <= x < r["x"] + r["width"] + 12 and r["y"] - 12 <= y < r["y"] + r["height"] + 12 for r in rects):
                continue
            offset = (y * w + x) * 3
            outside += navy(final, offset) and not navy(original, offset)
    assert outside < 1000, "Unexpected new signature ink outside assigned rectangles"

print("PASS: independent Poppler signed test exact evidence/output hashes, preserved page geometry and untouched page, visible marks in both assigned rectangles.")

# Separate scalar test preserves the previous exact two-signature fixture.
scalar_frozen = root / "Fictional-Scalar-Canonical-Test.pdf"
scalar_signed = root / "Fictional-Scalar-Flattened-Signed-Test.pdf"
scalar_audit = json.loads((root / "Fictional-Scalar-Flattened-Signed-Test-Audit.json").read_text())
se = scalar_audit["evidence"]
ss = se["snapshot"]
assert sha(compact(se)) == scalar_audit["evidence_sha256"]
assert sha(compact(ss)) == se["snapshot_sha256"]
assert sha(scalar_frozen.read_bytes()) == ss["canonical_sha256"]
assert sha(scalar_signed.read_bytes()) == se["final_pdf_sha256"]
assert se["final_pdf_sha256"] != ss["canonical_sha256"]
assert [e["event"] for e in se["events"]] == ["issued", "client_signed", "agency_signed"]
scalar_fields = {f["name"]: f for f in ss["fields"]["scalars"]}
assert len(scalar_fields) == 23
client_event, agency_event = se["events"][1:]
assert client_event["field_values"] == {
    scalar_fields["Fictional client project"]["field_id"]: "Project Alpha",
    scalar_fields["Fictional client decision"]["field_id"]: False,
    scalar_fields["Fictional service choice"]["field_id"]: "Website",
    scalar_fields["Fictional quantity A"]["field_id"]: "12",
    scalar_fields["Fictional contact name"]["field_id"]: "Alex Test",
    scalar_fields["Fictional company"]["field_id"]: "Example Studio",
    scalar_fields["Fictional email"]["field_id"]: "qa@example.test",
    scalar_fields["Fictional project notes"]["field_id"]: "Line one\nLine two",
}
assert agency_event["field_values"] == {
    scalar_fields["Fictional agency amount"]["field_id"]: "125.50",
    scalar_fields["Fictional agency initials"]["field_id"]: "FA",
    scalar_fields["Fictional delivery choice"]["field_id"]: "Digital",
    scalar_fields["Fictional quantity B"]["field_id"]: "7",
    scalar_fields["Fictional title"]["field_id"]: "Manager",
    scalar_fields["Fictional phone"]["field_id"]: "9055550100",
    scalar_fields["Fictional business address"]["field_id"]: "123 Example Ave\nHamilton ON",
}
assert agency_event["system_values"] == {
    scalar_fields["Final UTC date"]["field_id"]: agency_event["timestamp_utc"][:10],
    scalar_fields["Final UTC time"]["field_id"]: agency_event["timestamp_utc"][11:19],
    scalar_fields["Fictional sum"]["field_id"]: "19",
    scalar_fields["Client signed UTC date"]["field_id"]: client_event["timestamp_utc"][:10],
    scalar_fields["Client signed UTC time"]["field_id"]: client_event["timestamp_utc"][11:19],
    scalar_fields["Agency signed UTC date"]["field_id"]: agency_event["timestamp_utc"][:10],
    scalar_fields["Agency signed UTC time"]["field_id"]: agency_event["timestamp_utc"][11:19],
    scalar_fields["Immutable test record reference"]["field_id"]: "SS-PDF-" + str(se["record_id"]),
}
for filename in (scalar_frozen, scalar_signed):
    info = run("pdfinfo", "-f", "1", "-l", "2", str(filename)).decode()
    assert re.search(r"^Pages:\s+2\s*$", info, re.M)
    assert re.search(r"^Form:\s+none\s*$", info, re.M | re.I)
    assert not re.search(r"^JavaScript:\s+yes", info, re.M)
    assert b"0 embedded files" in run("pdfdetach", "-list", str(filename))
    assert not run("pdftotext", str(filename), "-").strip()
    for i, g in enumerate(ss["geometry"], 1):
        match = re.search(rf"^Page\s+{i}\s+size:\s+([\d.]+)\s+x\s+([\d.]+)\s+pts", info, re.M)
        assert match and float(match[1]) == g["width_pt_x2"] / 2 and float(match[2]) == g["height_pt_x2"] / 2
with tempfile.TemporaryDirectory() as directory:
    d = Path(directory)
    for filename, prefix, geom in ((scalar_frozen, "frozen", ss["geometry"]), (scalar_signed, "signed", se["final_geometry"])):
        run("pdfimages", "-j", str(filename), str(d / (prefix + "-jpeg")))
        files = sorted(d.glob(prefix + "-jpeg-*.jpg"))
        assert len(files) == 2
        for image, g in zip(files, geom):
            assert sha(image.read_bytes()) == g["jpeg_sha256"]
        run("pdftoppm", "-r", "144", str(filename), str(d / prefix))
    before = sorted(d.glob("frozen-*.ppm"))
    after = sorted(d.glob("signed-*.ppm"))
    assert len(before) == len(after) == 2
    descriptors = [ss["fields"]["client"], ss["fields"]["agency"]] + ss["fields"]["scalars"]
    for page_index, (a, b) in enumerate(zip(before, after), 1):
        w, h, original = ppm_rgb(a)
        w2, h2, final = ppm_rgb(b)
        assert (w, h) == (w2, h2) == (ss["geometry"][page_index - 1]["width_px"], ss["geometry"][page_index - 1]["height_px"])
        rects = [f for f in descriptors if f["rect"]["page"] == page_index]
        for field in rects:
            rect = field["rect"]
            ink = 0
            for y in range(rect["y"], rect["y"] + rect["height"]):
                for x in range(rect["x"], rect["x"] + rect["width"]):
                    offset = (y * w + x) * 3
                    ink += navy(final, offset) and not navy(original, offset)
            assert ink > (30 if field.get("type") in ("checkbox", "number", "calculated") else 80), "Missing visible scalar/signature mark: " + field["field_id"]
            # A field on a colored page must not paint a white strip beneath the text.
            count_tinted = white_changed = 0
            for y in range(rect["y"] + 4, min(rect["y"] + 39, rect["y"] + rect["height"])):
                for x in range(rect["x"] + 4, min(rect["x"] + 260, rect["x"] + rect["width"])):
                    off = (y*w+x)*3
                    r0,g0,b0 = original[off:off+3]
                    r1,g1,b1 = final[off:off+3]
                    if g0 > 205 and g0-b0 > 12 and g0-r0 > 6:
                        count_tinted += 1
                        white_changed += r1>248 and g1>248 and b1>248
            if count_tinted > 100:
                assert white_changed / count_tinted < .04, "Opaque white background drawn under scalar field"

        outside = 0
        for y in range(h):
            for x in range(w):
                if any(f["rect"]["x"] - 12 <= x < f["rect"]["x"] + f["rect"]["width"] + 12 and f["rect"]["y"] - 12 <= y < f["rect"]["y"] + f["rect"]["height"] + 12 for f in rects):
                    continue
                offset = (y * w + x) * 3
                outside += navy(final, offset) and not navy(original, offset)
        assert outside < 1000, "Unexpected scalar ink outside assigned rectangles"

print("PASS: independent Poppler scalar output, exact role values and server UTC evidence, visible marks in twenty-five assigned rectangles, unchanged canonical geometry.")

# Decorative image and stamp: independently read exact preview evidence and final raster,
# without trusting browser screenshots or introducing external image processing.
import struct
decorative_frozen = root / "Fictional-Decorative-Canonical-Test.pdf"
decorative_signed = root / "Fictional-Decorative-Flattened-Signed-Test.pdf"
decorative_audit = json.loads((root / "Fictional-Decorative-Flattened-Signed-Test-Audit.json").read_text())
de = decorative_audit["evidence"]
ds = de["snapshot"]
assert de["schema"] == "sparksprint-disposable-plain-text-attachment-v4"
assert sha(compact(de)) == decorative_audit["evidence_sha256"]
assert sha(compact(ds)) == de["snapshot_sha256"]
assert sha(decorative_frozen.read_bytes()) == ds["canonical_sha256"]
assert sha(decorative_signed.read_bytes()) == de["final_pdf_sha256"]
assert [event["event"] for event in de["events"]] == ["issued", "client_signed", "agency_signed"]
for index, role in ((1, "client"), (2, "agency")):
    entry = de["events"][index]["image_review"]
    review = entry["review"]
    field = ds["fields"]["images"][role]
    rect = field["rect"]
    assert entry["approved"] is True and review["rect"] == rect
    assert review["snapshot_sha256"] == de["snapshot_sha256"] and review["role"] == role
    assert review["field_id"] == field["field_id"] and review["actor"] == de["events"][index]["actor"]
    assert "jpeg_base64" not in review and "png_base64" not in review
    source = root / f"Fictional-Decorative-{role}-Source.png"
    preview = root / f"Fictional-Decorative-{role}-Preview.png"
    assert sha(source.read_bytes()) == review["image"]["source_sha256"]
    preview_bytes = preview.read_bytes()
    assert sha(preview_bytes) == entry["preview_sha256"]
    assert preview_bytes[:8] == b"\x89PNG\r\n\x1a\n"
    assert struct.unpack(">II", preview_bytes[16:24]) == (rect["width"], rect["height"])
    te = de["events"][index]["attachment_review"]
    tr = te["review"]
    tf = ds["fields"]["attachments"][role]
    assert te["approved"] is True and te["preview_downloaded"] is True
    assert tr["role"] == role and tr["actor"] == de["events"][index]["actor"] and tr["field_id"] == tf["field_id"]
    assert tr["snapshot_sha256"] == de["snapshot_sha256"] and tr["rect"] == tf["rect"]
    text_preview = root / f"Fictional-Decorative-{role}-Text-Preview.txt"
    text_final = root / f"Fictional-Decorative-{role}-Text-Final.txt"
    assert text_preview.read_bytes() == text_final.read_bytes()
    assert sha(text_final.read_bytes()) == te["preview_sha256"] == tr["normalized_sha256"]
    assert "text" not in tr

for filename in (decorative_frozen, decorative_signed):
    info = run("pdfinfo", "-f", "1", "-l", "2", str(filename)).decode()
    assert re.search(r"^Pages:\s+2\s*$", info, re.M)
    assert re.search(r"^Form:\s+none\s*$", info, re.M | re.I)
    assert not re.search(r"^JavaScript:\s+yes", info, re.M)
    assert b"0 embedded files" in run("pdfdetach", "-list", str(filename))
with tempfile.TemporaryDirectory() as directory:
    d = Path(directory)
    for filename, prefix, geom in ((decorative_frozen, "frozen", ds["geometry"]), (decorative_signed, "signed", de["final_geometry"])):
        run("pdfimages", "-j", str(filename), str(d / (prefix + "-jpeg")))
        images = sorted(d.glob(prefix + "-jpeg-*.jpg"))
        assert len(images) == 2
        for image, g in zip(images, geom):
            assert sha(image.read_bytes()) == g["jpeg_sha256"]
        run("pdftoppm", "-r", "144", str(filename), str(d / prefix))
    before = sorted(d.glob("frozen-*.ppm"))
    after = sorted(d.glob("signed-*.ppm"))
    assert len(before) == len(after) == 2
    for role in ("client", "agency"):
        rect = ds["fields"]["images"][role]["rect"]
        i = rect["page"] - 1
        w, h, original = ppm_rgb(before[i])
        w2, h2, final = ppm_rgb(after[i])
        assert (w, h) == (w2, h2)
        art, label = 0, 0
        for y in range(rect["y"], rect["y"] + rect["height"]):
            for x in range(rect["x"], rect["x"] + rect["width"]):
                off = (y * w + x) * 3
                r, g, b = final[off:off + 3]
                colored = (g > 120 and r < 80 and b < 130) if role == "client" else (r > 100 and g < 80 and b > 140)
                art += colored
                label += rect["y"] <= y < rect["y"] + 24 and x < rect["x"] + 220 and max(r,g,b) < 160
        assert art > 500, "Decorative source hue missing in assigned rectangle"
        assert label > 350, "Not-signature label missing from top of assigned rectangle"
        ar = ds["fields"]["attachments"][role]["rect"]
        i = ar["page"] - 1
        w, h, original = ppm_rgb(before[i])
        _, _, final = ppm_rgb(after[i])
        ink=0
        for y in range(ar["y"], ar["y"]+ar["height"]):
            for x in range(ar["x"], ar["x"]+ar["width"]):
                off=(y*w+x)*3
                ink += navy(final,off) and not navy(original,off)
        assert ink > 80, "Missing printed text-attachment fingerprint"

print("PASS: independent decorative PNG preview hashes, role/record-bound approvals, no embedded payload, visible labelled image/stamp and text attachment reference marks in final PDF.")

# Multi-placement independent verification of every explicitly approved field.
multi_frozen = root / "Fictional-Multi-Canonical-Test.pdf"
multi_signed = root / "Fictional-Multi-Flattened-Signed-Test.pdf"
multi_audit = json.loads((root / "Fictional-Multi-Flattened-Signed-Test-Audit.json").read_text())
me = multi_audit["evidence"]
ms = me["snapshot"]
assert me["schema"] == "sparksprint-disposable-drawn-placement-v6"
assert sha(compact(me)) == multi_audit["evidence_sha256"]
assert sha(compact(ms)) == me["snapshot_sha256"]
assert sha(multi_frozen.read_bytes()) == ms["canonical_sha256"]
assert sha(multi_signed.read_bytes()) == me["final_pdf_sha256"]
assert [e["event"] for e in me["events"]] == ["issued", "client_signed", "agency_signed"]
assert set(me["events"][1]["drawing_adoption"]) == {"signature","initials"}
assert "drawing_adoption" not in me["events"][2]
for kind, adoption in me["events"][1]["drawing_adoption"].items():
    assert sha(compact(adoption["strokes"])) == adoption["sha256"]
    assert 1 <= len(adoption["strokes"]) <= 12
    assert sum(map(len,adoption["strokes"])) <= 256
    assert all(0 <= pt[0] <= 1000 and 0 <= pt[1] <= 320 for st in adoption["strokes"] for pt in st)

for role, index, count in (("client", 1, 15), ("agency", 2, 4)):
    fields = ms["fields"]["placements"][role]
    assert len(fields) == count and all(f["role"] == role and f["required"] for f in fields)
    expected = {f["field_id"]: ("FC" if role=="client" else "FA") if f["type"] == "initials" else me["events"][index]["typed_name"] for f in fields}
    assert me["events"][index]["placement_values"] == expected
for filename in (multi_frozen, multi_signed):
    info = run("pdfinfo", "-f", "1", "-l", "2", str(filename)).decode()
    assert re.search(r"^Pages:\s+2\s*$", info, re.M)
    assert re.search(r"^Form:\s+none\s*$", info, re.M | re.I)
    assert b"0 embedded files" in run("pdfdetach", "-list", str(filename))
with tempfile.TemporaryDirectory() as directory:
    d = Path(directory)
    for filename, prefix, geom in ((multi_frozen, "frozen", ms["geometry"]), (multi_signed, "signed", me["final_geometry"])):
        run("pdfimages", "-j", str(filename), str(d / (prefix + "-jpeg")))
        files = sorted(d.glob(prefix + "-jpeg-*.jpg"))
        assert len(files) == 2
        for image, g in zip(files, geom):
            assert sha(image.read_bytes()) == g["jpeg_sha256"]
        run("pdftoppm", "-r", "144", str(filename), str(d / prefix))
    before = sorted(d.glob("frozen-*.ppm"))
    after = sorted(d.glob("signed-*.ppm"))
    assert len(before) == len(after) == 2
    all_fields = ms["fields"]["placements"]["client"] + ms["fields"]["placements"]["agency"]
    for page, (a,b) in enumerate(zip(before,after),1):
        w,h,original = ppm_rgb(a)
        w2,h2,final = ppm_rgb(b)
        assert (w,h)==(w2,h2)
        for f in (f for f in all_fields if f["rect"]["page"]==page):
            rect=f["rect"]; ink=0
            for y in range(rect["y"],rect["y"]+rect["height"]):
                for x in range(rect["x"],rect["x"]+rect["width"]):
                    off=(y*w+x)*3
                    ink += navy(final,off) and not navy(original,off)
            assert ink > (30 if f["type"]=="initials" else 100), "Missing explicitly approved mark: "+f["field_id"]
print("PASS: independent multi-placement signing PDF and exact evidence, all nineteen distinct role-assigned marks including ten repeated client names on two pages.")

# Complete branded fictional application: exact signed PDF, all field evidence, transparent logo.
app_original = root / "Fictional-SparkSprint-Full-Application-Original.pdf"
app_canonical = root / "Fictional-SparkSprint-Full-Application-Canonical.pdf"
app_signed = root / "Fictional-SparkSprint-Full-Application-Signed.pdf"
app_layout = json.loads((root / "Fictional-SparkSprint-Full-Application-Layout.json").read_text())
app_audit = json.loads((root / "Fictional-SparkSprint-Full-Application-Audit.json").read_text())
ae = app_audit["evidence"]; aps = ae["snapshot"]
assert sha(compact(ae)) == app_audit["evidence_sha256"]
assert sha(compact(aps)) == ae["snapshot_sha256"]
assert sha(app_original.read_bytes()) == app_layout["pdfSha256"]
assert sha(app_canonical.read_bytes()) == aps["canonical_sha256"]
assert sha(app_signed.read_bytes()) == ae["final_pdf_sha256"]
assert len(app_layout["fields"]) == 22
assert ae["events"][1]["placement_values"]["contact"] == ae["events"][1]["placement_values"]["repeatname"] == "Alex Example"
assert ae["events"][1]["field_values"]["business"] == "Example Studio Inc."
assert ae["events"][1]["field_values"]["service"] == "Website development"
assert ae["events"][1]["field_values"]["budget"] == "1250.00"
assert ae["events"][2]["field_values"]["route"] == "Email"
iar = ae["events"][2]["image_review"]
assert iar["approved"] is True and iar["preview_downloaded"] is True
assert iar["review"]["schema"] == "decorative-raster-review-v2-rgba"
assert iar["review"]["image"]["source_sha256"] == "ff6eae0782c849370c1b0a3ed21d23776456110512e16a0a2bd217083f194891"
assert iar["review"]["image"]["normalized_mime"] == "image/png"
assert sha((root / "Fictional-SparkSprint-Full-Application-Logo-Preview.png").read_bytes()) == iar["preview_sha256"]
for filename in (app_canonical,app_signed):
    info=run("pdfinfo","-f","1","-l","2",str(filename)).decode()
    assert re.search(r"^Pages:\s+2\s*$",info,re.M)
    assert re.search(r"^Form:\s+none\s*$",info,re.M|re.I)
    assert b"0 embedded files" in run("pdfdetach","-list",str(filename))
with tempfile.TemporaryDirectory() as directory:
    d=Path(directory)
    for filename,prefix in ((app_canonical,"original"),(app_signed,"signed")):
        run("pdftoppm","-f","2","-l","2","-r","144",str(filename),str(d/prefix))
    ow,oh,org=ppm_rgb(d/"original-2.ppm")
    fw,fh,fin=ppm_rgb(d/"signed-2.ppm")
    assert (ow,oh)==(fw,fh)
    r=aps["fields"]["images"]["agency"]["rect"]
    # Outside the centered logo and label, transparent pixels must retain the original tint.
    preserved=total=changed=0
    for y in range(r["y"]+30,r["y"]+r["height"]-10):
        for x in range(r["x"]+4,r["x"]+r["width"]-4):
            off=(y*ow+x)*3; a=org[off:off+3];b=fin[off:off+3]
            if x<r["x"]+35 or x>r["x"]+r["width"]-35:
                total+=1;preserved+=max(abs(a[i]-b[i]) for i in range(3))<=16
            else:
                changed += max(abs(a[i]-b[i]) for i in range(3))>35
    assert total>1000 and preserved/total>.92, "Logo field painted an opaque rectangle"
    assert changed>300, "Actual logo pixels missing"
print("PASS: full branded fictional application, exact field and audit hashes, actual transparent logo and preserved background.")
