"""Private offline render spool for explicitly approved, already-generated local WebM assets.

No WordPress endpoint, scheduler, network, provider transport or production daemon.
A trusted local operator submits and runs each job explicitly.
"""
import argparse
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import tempfile
from contextlib import contextmanager
from motion_export import copy_exact, convert, sha, MAX_DURATION, MAX_PIXELS, MAX_SIDE

SCHEMA = "sparksprint.offline-render-job/1"
MAX_JOBS = 100
ID = re.compile(r"[a-f0-9]{64}")
REF = re.compile(r"[A-Za-z0-9][A-Za-z0-9._:-]{0,79}")

def canonical(v):
    return json.dumps(v,sort_keys=True,separators=(",",":"),ensure_ascii=True).encode()

def digest(v):
    return hashlib.sha256(canonical(v)).hexdigest()

def write_json(path,value):
    fd,name=tempfile.mkstemp(prefix=".state-",dir=path.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(canonical(value)+b"\n")
            f.flush()
            os.fsync(f.fileno())
        os.replace(name,path)
    finally:
        if os.path.exists(name): os.unlink(name)

def check_spec(spec):
    if not isinstance(spec,dict) or set(spec)!={"business","creative","revision","approval","sha256","width","height","duration_ms"}:
        raise ValueError("Exact approved job fields required")
    if not all(isinstance(spec[k],str) and REF.fullmatch(spec[k]) for k in ("business","creative")):
        raise ValueError("Opaque local business and creative references required")
    if not all(isinstance(spec[k],str) and ID.fullmatch(spec[k]) for k in ("approval","sha256")):
        raise ValueError("Exact lowercase approval and source SHA-256 required")
    if type(spec["revision"]) is not int or not 1<=spec["revision"]<=100000:
        raise ValueError("Valid exact revision required")
    w,h,ms=(spec[k] for k in ("width","height","duration_ms"))
    if not all(type(n) is int and 64<=n<=MAX_SIDE and n%2==0 for n in (w,h)) or w*h>MAX_PIXELS or type(ms) is not int or not 500<=ms<=MAX_DURATION*1000:
        raise ValueError("Bounded approved dimensions and duration required")
    return spec

def private_root(root):
    path=Path(root).absolute()
    if not path.exists(): path.mkdir(mode=0o700,parents=False)
    info=path.lstat()
    if not stat.S_ISDIR(info.st_mode) or info.st_mode & 0o077 or info.st_uid!=os.getuid():
        raise ValueError("Spool must be an owned, private ordinary directory")
    return path

@contextmanager
def lock(root):
    fd=os.open(root/".lock",os.O_CREAT|os.O_RDWR|getattr(os,"O_NOFOLLOW",0),0o600)
    try:
        fcntl.flock(fd,fcntl.LOCK_EX)
        yield
    finally:
        os.close(fd)

def job_path(root,job):
    if not isinstance(job,str) or not ID.fullmatch(job): raise ValueError("Invalid job ID")
    p=root/job
    if not p.is_dir() or p.is_symlink() or p.stat().st_mode&0o077: raise ValueError("Unknown or unsafe job")
    return p

def load_state(path):
    state_file=path/"state.json"
    if state_file.is_symlink() or state_file.stat().st_size>16384:raise ValueError("Unsafe job state")
    row=json.loads(state_file.read_text())
    if row.get("schema")!=SCHEMA or digest(check_spec(row.get("spec")))!=path.name or row.get("job")!=path.name:
        raise ValueError("Job state does not match exact approval")
    if row.get("status") not in {"queued","running","verified","failed","withdrawn"} or type(row.get("attempts")) is not int or not 0<=row["attempts"]<=3 or row.get("publication_authorized") is not False:
        raise ValueError("Invalid job status")
    return row

def submit(root,source,spec):
    root=private_root(root);spec=check_spec(spec);job=digest(spec)
    with lock(root):
        existing=root/job
        if existing.exists():
            st=load_state(job_path(root,job))
            if st["spec"]!=spec:raise ValueError("Conflicting job")
            return st
        if sum(1 for p in root.iterdir() if ID.fullmatch(p.name))>=MAX_JOBS:raise ValueError("Spool capacity reached")
        with tempfile.TemporaryDirectory(prefix=".enqueue-",dir=root) as tmp:
            p=Path(tmp)/job;p.mkdir(mode=0o700)
            copy_exact(source,p/"source.webm",spec["sha256"])
            st={"schema":SCHEMA,"job":job,"spec":spec,"status":"queued","attempts":0,"publication_authorized":False}
            write_json(p/"state.json",st);os.rename(p,existing)
        return st

def read_verified(path,row):
    out=path/"exports"
    if not out.is_dir() or out.is_symlink():raise ValueError("Verified exports absent")
    manifest=out/"manifest.json"
    if manifest.is_symlink() or manifest.stat().st_size>16384:raise ValueError("Invalid manifest")
    if row["status"]=="verified" and sha(manifest)!=row.get("verified_manifest_sha256"):raise ValueError("Verified manifest changed")
    m=json.loads(manifest.read_text());s=row["spec"]
    if m.get("status")!="offline_verified_exports" or m.get("publication_authorized") is not False or m.get("source",{}).get("sha256")!=s["sha256"]:
        raise ValueError("Source approval mismatch")
    requested=m.get("requested",{})
    if (requested.get("width"),requested.get("height"),requested.get("duration"))!=(s["width"],s["height"],s["duration_ms"]/1000):
        raise ValueError("Verified manifest dimensions/duration mismatch")
    entries=m.get("exports",[])
    if not isinstance(entries,list) or len(entries)!=2 or {v.get("file") for v in entries}!={"motion.mp4","motion.gif"}:
        raise ValueError("Unexpected exports")
    for v in entries:
        file=out/v["file"]
        if file.is_symlink() or not file.is_file() or file.stat().st_size!=v.get("bytes") or sha(file)!=v.get("sha256"):
            raise ValueError("Export changed or missing")
    return m

def run_job(root,job,approval):
    root=private_root(root)
    with lock(root):
        path=job_path(root,job);row=load_state(path);spec=row["spec"]
        if approval!=spec["approval"]:raise ValueError("Exact approval required")
        if row["status"]=="withdrawn":raise ValueError("Approval withdrawn")
        if row["status"]=="verified":
            read_verified(path,row);return row
        # Restart only a bounded interrupted or failed local job. Never overwrite exports.
        if row["attempts"]>=3:raise ValueError("Attempt limit reached")
        row["status"]="running";row["attempts"]+=1;write_json(path/"state.json",row)
        try:
            if (path/"exports").exists():read_verified(path,row)
            else:
                convert(path/"source.webm",path/"exports",spec["sha256"],spec["width"],spec["height"],spec["duration_ms"]/1000)
                read_verified(path,row)
            row["status"]="verified"
            row["verified_manifest_sha256"]=sha(path/"exports"/"manifest.json")
        except Exception:
            row["status"]="failed";write_json(path/"state.json",row);raise
        write_json(path/"state.json",row);return row

def withdraw(root,job,approval):
    root=private_root(root)
    with lock(root):
        path=job_path(root,job);row=load_state(path)
        if approval!=row["spec"]["approval"]:raise ValueError("Exact approval required")
        row["status"]="withdrawn";row["publication_authorized"]=False
        write_json(path/"state.json",row);return row

def status(root,job):
    root=private_root(root)
    with lock(root):
        path=job_path(root,job);row=load_state(path)
        if row["status"]=="verified":read_verified(path,row)
        return row

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument("spool")
    sub=p.add_subparsers(dest="command",required=True)
    s=sub.add_parser("submit");s.add_argument("source");s.add_argument("approval_spec_json")
    for cmd in ("run","withdraw","status"):
        c=sub.add_parser(cmd);c.add_argument("job")
        if cmd!="status":c.add_argument("--approval",required=True)
    a=p.parse_args()
    if a.command=="submit":result=submit(a.spool,a.source,json.loads(Path(a.approval_spec_json).read_text()))
    elif a.command=="run":result=run_job(a.spool,a.job,a.approval)
    elif a.command=="withdraw":result=withdraw(a.spool,a.job,a.approval)
    else:result=status(a.spool,a.job)
    print(json.dumps(result,indent=2))
if __name__=="__main__":main()
