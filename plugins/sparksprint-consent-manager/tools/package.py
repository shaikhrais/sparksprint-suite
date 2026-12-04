"""Build exactly the installable cookie manager package, with deterministic ZIP bytes."""
from pathlib import Path
import argparse, hashlib, json, re, zipfile
root=Path(__file__).resolve().parents[1]
files=('sparksprint-consent-manager.php','assets/consent.js','assets/consent.css','includes/inventory-scan.php','includes/records.php','README.md')
parser=argparse.ArgumentParser()
parser.add_argument('output',type=Path)
parser.add_argument('--commit',required=True)
args=parser.parse_args()
if not re.fullmatch(r'[0-9a-f]{40}',args.commit): raise SystemExit('Full source commit required')
version=re.search(r'^\s*\* Version:\s*(\d+\.\d+\.\d+)',(root/files[0]).read_text(),re.M).group(1)
args.output.mkdir(parents=True,exist_ok=True)
zip_path=args.output/f'sparksprint-consent-manager-{version}.zip'
file_hashes={}
with zipfile.ZipFile(zip_path,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
    for name in sorted(files):
        source=root/name
        if not source.is_file() or source.is_symlink(): raise SystemExit(f'Unexpected file: {name}')
        data=source.read_bytes()
        info=zipfile.ZipInfo('sparksprint-consent-manager/'+name,date_time=(2020,1,1,0,0,0))
        info.compress_type=zipfile.ZIP_DEFLATED
        info.external_attr=0o100644 << 16
        z.writestr(info,data,compress_type=zipfile.ZIP_DEFLATED,compresslevel=9)
        file_hashes[name]=hashlib.sha256(data).hexdigest()
with zipfile.ZipFile(zip_path) as z:
    assert z.testzip() is None
    assert sorted(z.namelist())==sorted('sparksprint-consent-manager/'+n for n in files)
    assert all(hashlib.sha256(z.read('sparksprint-consent-manager/'+n)).hexdigest()==h for n,h in file_hashes.items())
manifest={'module':'sparksprint-consent-manager','version':version,'commit':args.commit,'packageSha256':hashlib.sha256(zip_path.read_bytes()).hexdigest(),'archive':zip_path.name,'files':file_hashes,'phase':'candidate-qualification'}
(args.output/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
print(json.dumps(manifest,indent=2))
