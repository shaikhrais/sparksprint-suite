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
