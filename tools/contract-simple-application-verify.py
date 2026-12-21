#!/usr/bin/env python3
"""Disposable one-page branded application readback."""
import hashlib,json,os,re,subprocess
from pathlib import Path
if os.environ.get("GITHUB_ACTIONS")!="true" or os.environ.get("SS_SCREENSHOT_CONTEXT")!="disposable":
    raise SystemExit("Disposable CI only.")
root=Path(os.environ["SS_SCREENSHOT_DIR"]); prefix="Fictional-SparkSprint-Simple-Application"
sha=lambda b:hashlib.sha256(b).hexdigest()
compact=lambda obj:json.dumps(obj,ensure_ascii=False,separators=(",",":")).encode()
audit=json.loads((root/(prefix+"-Audit.json")).read_text());e=audit["evidence"];s=e["snapshot"]
layout=json.loads((root/(prefix+"-Layout.json")).read_text())
assert sha(compact(e))==audit["evidence_sha256"]
assert sha(compact(s))==e["snapshot_sha256"]
assert len(layout["fields"])==19 and layout["pages"]==1
assert sha((root/(prefix+"-Original.pdf")).read_bytes())==layout["pdfSha256"]
assert sha((root/(prefix+"-Canonical.pdf")).read_bytes())==s["canonical_sha256"]
pdf=root/(prefix+"-Signed.pdf");assert sha(pdf.read_bytes())==e["final_pdf_sha256"]
info=subprocess.check_output(["pdfinfo",str(pdf)]).decode()
assert re.search(r"^Pages:\s+1\s*$",info,re.M)
assert re.search(r"^Form:\s+none\s*$",info,re.M|re.I)
assert b"0 embedded files" in subprocess.check_output(["pdfdetach","-list",str(pdf)])
assert e["events"][1]["placement_values"]["contact"]==e["events"][1]["placement_values"]["repeatname"]=="Alex Example"
assert e["events"][1]["placement_values"]["client-sign"]=="Alex Example"
assert e["events"][2]["placement_values"]["agency-sign"]=="Taylor Example"
assert e["events"][1]["field_values"]["business"]=="Example Studio Inc."
assert e["events"][1]["field_values"]["budget"]=="1250.00"
assert e["events"][2]["field_values"]["route"]=="Email"
assert e["events"][2]["system_values"]["reference"]=="SS-PDF-"+str(e["record_id"])
print("PASS: compact one-page fictional SparkSprint application, exact original/signed/audit SHA and typed signatures.")
