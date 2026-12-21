"""Create individual installable WordPress ZIPs, plus a source bundle (not installable)."""
from pathlib import Path
import zipfile, re, json, hashlib, sys, stat
root=Path(__file__).resolve().parents[1]
dest=Path(sys.argv[1]).resolve(); dest.mkdir(parents=True,exist_ok=True)
expected=['erp-master','analytics','consent-manager', 'audit', 'backup', 'booking', 'campaigns', 'commerce', 'content', 'customers', 'integrations', 'leads', 'mail', 'manager', 'notifications', 'partners', 'portal', 'projects', 'proposals', 'reporting', 'sales', 'seo', 'services', 'subscriptions', 'support', 'team', 'visitors', 'voip', 'website-manager', 'workflows', 'kanban', 'email-automation', 'messaging', 'meta-leads', 'role-dashboards', 'contracts']
modules=[root/'plugins'/f'sparksprint-{m}' for m in expected]+[root/'themes'/'sparksprint-agency']
def files(p, install=False):
    for f in sorted(p.rglob('*')):
        rel=f.relative_to(p)
        if any(part.startswith('.') or part=='__pycache__' for part in rel.parts): continue
        if f.is_file() and not f.is_symlink():
            if install and ('tests' in rel.parts or 'tools' in rel.parts or f.suffix in {'.md','.py','.cjs'}): continue
            yield f
def member(z,f,name):
    # Reproducible bytes from the same source, independent of checkout times.
    info=zipfile.ZipInfo(name,(2026,1,1,0,0,0))
    info.compress_type=zipfile.ZIP_DEFLATED
    info.external_attr=(stat.S_IFREG|0o644)<<16
    z.writestr(info,f.read_bytes())
assert (root/'plugins/sparksprint-erp-master/assets/vendor/tabler-scoped.css').is_file(), 'Build central Tabler first: bash tools/tabler-build/build.sh'
manifest=[]
for module in modules:
    entry=module/('style.css' if module.parent.name=='themes' else module.name+'.php')
    assert entry.is_file(), f'Missing entry: {entry}'
    header=entry.read_text()
    assert ('Theme Name:' if module.parent.name=='themes' else 'Plugin Name:') in header
    version=re.search(r'(?m)^\s*\*?\s*Version:\s+([0-9.]+)',header).group(1)
    assert (module/'README.md').is_file(), f'missing README: {module}'
    archive=dest/(module.name+'-'+version+'.zip')
    with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
        for f in files(module,install=True): member(z,f,module.name+'/'+f.relative_to(module).as_posix())
    with zipfile.ZipFile(archive) as z:
        assert z.testzip() is None,archive
        assert module.name+'/'+entry.name in z.namelist()
        assert not any('/tests/' in n for n in z.namelist())
    manifest.append({'module':module.name,'version':version,'archive':archive.name,'sha256':hashlib.sha256(archive.read_bytes()).hexdigest(),'bytes':archive.stat().st_size,'runtime_verified':False})
(dest/'manifest.json').write_text(json.dumps(manifest,indent=2))
with zipfile.ZipFile(dest/'SparkSprint-Suite-0.1.0-source.zip','w',zipfile.ZIP_DEFLATED) as z:
    for f in files(root): member(z,f,'sparksprint-suite/'+f.relative_to(root).as_posix())
with zipfile.ZipFile(dest/'SparkSprint-Suite-0.1.0-installable.zip','w',zipfile.ZIP_DEFLATED) as z:
    for m in manifest: member(z,dest/m['archive'],m['archive'])
    member(z,dest/'manifest.json','manifest.json')
    for f in sorted((root/'docs').glob('*.md')): member(z,f,'docs/'+f.name)
print('Packaged and ZIP CRC verified:',len(manifest),'independent modules.')
