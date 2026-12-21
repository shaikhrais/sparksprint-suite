import base64
import hashlib
import json
import re
import sys
import zipfile
from io import BytesIO
from pathlib import PurePosixPath
import importlib.util
from pathlib import Path
_spec=importlib.util.spec_from_file_location("manager_builder",Path(__file__).resolve().parents[1]/"tools"/"build_bundle.py")
_builder=importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(_builder)
root="sparksprint-manager/"
guard=b"<?php exit; ?>\n"
with zipfile.ZipFile(sys.argv[1]) as outer:
    assert outer.testzip() is None
    names=outer.namelist()
    assert len(names)==len(set(names))
    assert all(n.startswith(root) and all(p not in {"..","."} for p in PurePosixPath(n).parts) and "/tests/" not in n for n in names)
    raw=outer.read(root+"bundles/manifest.json.php")
    assert raw.startswith(guard)
    manifest=base64.b64decode(raw[len(guard):].strip(),validate=True)
    digest=hashlib.sha256(manifest).hexdigest()
    assert digest in outer.read(root+"bundle-sha.php").decode()
    modules=json.loads(manifest)["modules"]
    assert len(modules)==28 and "manager" not in modules
    for key,expected in modules.items():
        slug="sparksprint-"+key
        wrapper=outer.read(root+"bundles/"+slug+".zip.php")
        assert wrapper.startswith(guard)
        raw=base64.b64decode(wrapper[len(guard):].strip(),validate=True)
        assert len(raw)==expected["bytes"] and hashlib.sha256(raw).hexdigest()==expected["sha256"], key
        with zipfile.ZipFile(BytesIO(raw)) as child:
            assert child.testzip() is None
            assert slug+"/"+slug+".php" in child.namelist()
            assert all(n.startswith(slug+"/") and all(p not in {"..","."} for p in PurePosixPath(n).parts) for n in child.namelist())
            assert len(child.namelist())==len(set(child.namelist()))
            if key=="email-automation":
                expected_paths={slug+"/"+rel for rel in _builder.EMAIL_ASSET_PATHS}
                actual_paths={name for name in child.namelist() if name.endswith(".json")}
                assert actual_paths==expected_paths
                for name in sorted(actual_paths):
                    _builder.validate_email_asset(slug,name[len(slug)+1:],child.read(name))

            assert re.search(r"(?m)^\s*\*?\s*Version:\s*"+re.escape(expected["version"])+r"\s*$",child.read(slug+"/"+slug+".php").decode())
    print(f"Outer and all {len(modules)} nested ZIPs passed full CRC, membership, guard, version, digest and manifest-anchor verification.")
