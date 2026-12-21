#!/usr/bin/env python3
"""Independent verification of disposable branded application only."""
import hashlib,json,os,re,subprocess,tempfile
from pathlib import Path
if os.environ.get("GITHUB_ACTIONS")!="true" or os.environ.get("SS_SCREENSHOT_CONTEXT")!="disposable":
    raise SystemExit("Disposable CI only.")
root=Path(os.environ["SS_SCREENSHOT_DIR"])
sha=lambda b: hashlib.sha256(b).hexdigest()
compact=lambda obj: json.dumps(obj,ensure_ascii=False,separators=(",",":")).encode()
def run(*args): return subprocess.run(args,check=True,capture_output=True).stdout
def ppm_rgb(path):
    data=path.read_bytes();m=re.match(rb"P6\s+(\d+)\s+(\d+)\s+255\s",data);assert m
    w,h=int(m[1]),int(m[2]);rgb=data[m.end():];assert len(rgb)==w*h*3
    return w,h,rgb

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
