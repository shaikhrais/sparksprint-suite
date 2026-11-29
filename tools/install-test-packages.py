#!/usr/bin/env python3
"""Install only exact locally produced archives into a fresh disposable CI WordPress.

Test files are overlaid separately from the reviewed checkout; they are never
included in the downloadable archives. No production paths or external inputs.
"""
from pathlib import Path, PurePosixPath
import hashlib,json,os,re,shutil,stat,sys,zipfile

if os.environ.get('GITHUB_ACTIONS')!='true': raise SystemExit('Disposable CI only')
runner=Path(os.environ['RUNNER_TEMP']).resolve()
root=Path(sys.argv[1]).resolve()
packages=Path(sys.argv[2]).resolve()
source=Path(__file__).resolve().parents[1]
if root!=runner/'wordpress' or packages!=runner/'sparksprint-packages' or not (root/'wp-load.php').is_file() or (root/'wp-config.php').exists():
    raise SystemExit('A fresh disposable WordPress tree and its CI packages are required')
manifest=json.loads((packages/'manifest.json').read_text())
assert isinstance(manifest,list) and len(manifest)==34
expected={p.name for p in (source/'plugins').iterdir() if (p/(p.name+'.php')).is_file() and p.name!='sparksprint-clarity-consent'}
expected.add('sparksprint-agency')
assert len(expected)==34 and len({r['module'] for r in manifest})==34 and {r['module'] for r in manifest}==expected
for row in manifest:
    slug=row['module']; version=row['version']; name=row['archive']
    assert re.fullmatch(r'sparksprint-[a-z-]+',slug) and re.fullmatch(r'[0-9]+(?:\.[0-9]+)+',version)
    assert name==f'{slug}-{version}.zip'
    archive=packages/name
    raw=archive.read_bytes()
    assert len(raw)==row['bytes'] and hashlib.sha256(raw).hexdigest()==row['sha256']
    kind='themes' if slug=='sparksprint-agency' else 'plugins'
    target=root/'wp-content'/kind
    assert not (target/slug).exists(),'Refusing to overwrite an existing module'
    with zipfile.ZipFile(archive) as z:
        names=set()
        assert z.testzip() is None
        for info in z.infolist():
            p=PurePosixPath(info.filename)
            assert not p.is_absolute() and len(p.parts)>1 and p.parts[0]==slug and all(x not in ('.','..') for x in p.parts)
            assert '\\' not in info.filename and info.filename not in names and not info.is_dir()
            assert stat.S_IFMT(info.external_attr>>16)==stat.S_IFREG
            assert not any(x in ('tests','tools') for x in p.parts) and info.file_size<=10*1024*1024
            names.add(info.filename)
            dest=target.joinpath(*p.parts)
            dest.parent.mkdir(parents=True,exist_ok=True)
            assert not dest.exists() and (target/slug) in dest.parents
            data=z.read(info)
            assert data==(source/kind/slug/Path(*p.parts[1:])).read_bytes()
            dest.write_bytes(data)
        entry=slug+('/style.css' if kind=='themes' else '/'+slug+'.php')
        assert entry in names
    testdir=source/kind/slug/'tests'
    if testdir.is_dir():shutil.copytree(testdir,target/slug/'tests')
print('Installed and read back 34 exact package archives in disposable WordPress. Test fixtures overlaid separately.')
