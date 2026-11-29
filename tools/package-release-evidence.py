#!/usr/bin/env python3
"""Written only after archive-installed WP/browser stages complete successfully."""
from pathlib import Path
import hashlib,json,os,re,sys,subprocess
if os.environ.get('GITHUB_ACTIONS')!='true':raise SystemExit('CI only')
root=Path(sys.argv[1]).resolve()
if root!=Path(os.environ['RUNNER_TEMP']).resolve()/'sparksprint-packages':
    raise SystemExit('Unexpected package path')
run_id=os.environ['GITHUB_RUN_ID']; commit=os.environ['GITHUB_SHA']
assert re.fullmatch('[0-9]+',run_id) and re.fullmatch('[0-9a-f]{40}',commit)
checkout=subprocess.check_output(['git','rev-parse','HEAD'],text=True).strip()
assert checkout==commit
event=json.loads(Path(os.environ['GITHUB_EVENT_PATH']).read_text())
pr=event.get('pull_request')
head=pr['head']['sha'] if pr else checkout
base=pr['base']['sha'] if pr else None
assert re.fullmatch('[0-9a-f]{40}',head) and (base is None or re.fullmatch('[0-9a-f]{40}',base))
manifest=(root/'manifest.json').read_bytes()
rows=json.loads(manifest)
assert len(rows)==34
for row in rows:
    raw=(root/row['archive']).read_bytes()
    assert hashlib.sha256(raw).hexdigest()==row['sha256'] and len(raw)==row['bytes']
bundle=root/'SparkSprint-Suite-0.1.0-installable.zip'
record={'candidate_head_sha':head,'tested_checkout_sha':checkout,'pull_request_base_sha':base,'run_id':run_id,'manifest_sha256':hashlib.sha256(manifest).hexdigest(),'installable_bundle_sha256':hashlib.sha256(bundle.read_bytes()).hexdigest(),'independent_package_count':len(rows),'verification':'Exact archive bytes installed in fresh disposable WordPress; smoke and browser workflow completed. Test fixtures are separate.','environment':'disposable fictional WordPress','production_deployed':False,'live_provider_verified':False}
(root/'release-evidence.json').write_text(json.dumps(record,indent=2)+'\n')
print('Recorded exact package manifest and tested archive evidence for',commit)
