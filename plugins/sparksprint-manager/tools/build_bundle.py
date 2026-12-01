#!/usr/bin/env python3
"""Build a deterministic reviewed-source manager ZIP with guarded checked nested ZIPs.

Run from any directory, passing --php when PHP is not already on PATH.
No network, no account data, no automatic publication or installation.
"""
import argparse
import base64
import hashlib
import io
import json
import re
import shutil
import stat
import subprocess
import zipfile
from pathlib import Path

HERE = Path(__file__).resolve().parents[1]
PLUGINS = HERE.parent
GUARD = b"<?php exit; ?>\n"
MODULES = (
    "analytics", "audit", "backup", "booking", "campaigns", "commerce",
    "content", "customers", "leads", "mail", "notifications", "partners", "portal",
    "projects", "proposals", "reporting", "sales", "seo", "services",
    "subscriptions", "support", "team", "voip", "workflows",
    "kanban", "email-automation", "messaging", "meta-leads",
)
MATERIAL = {".php", ".css", ".js"}
MAX_ARCHIVE = 2 * 1024 * 1024

# Explicit, non-executable email design assets. No generic JSON extension allowance.
EMAIL_TEMPLATE_NAMES = frozenset({
    "approved-offer.json", "audit-progress.json", "audit-report.json",
    "audit-welcome.json", "checkout-recovery.json", "consultation-recap.json",
    "education.json", "monthly-report.json", "onboarding.json",
    "proposal-follow-up.json", "renewal.json", "win-back.json",
})
EMAIL_CATALOG_PATH = "assets/campaign-blueprints.json"
EMAIL_ASSET_PATHS = frozenset({EMAIL_CATALOG_PATH} | {
    "assets/email-templates/" + name for name in EMAIL_TEMPLATE_NAMES
})

# Only the exact reviewed static PNG derivatives; reject arbitrary image uploads.
EMAIL_IMAGE_HASHES = {
    "assets/templates/media/planning.png": "755fda080491cbf6b2e1457d3817e4b0d345726549500278d2af73c162884a80",
    "assets/templates/media/spark-logo.png": "51e2a98b220d9ea3414116b7013b3f6a5e473f9fbf7169840ff3fea40babfc53",
    "assets/templates/media/web-review.png": "071e91ba34c28a9aeed62e9d8c3a83da7d64c1c4bc597780f00b0e3237c8cb11",
    "assets/templates/media/workspace.png": "2f38094e9191bd2ce45f727d63f555aa749cb11f5eea75fb32399b68fef503b4",
}

def validate_email_image(slug, rel, data):
    if (slug != "sparksprint-email-automation" or rel not in EMAIL_IMAGE_HASHES or
        not 24 <= len(data) <= 65536 or data[:8] != b"\x89PNG\r\n\x1a\n" or
        hashlib.sha256(data).hexdigest() != EMAIL_IMAGE_HASHES[rel]):
        raise RuntimeError("Unexpected or altered email image")

def strict_json(data):
    def reject_constant(value):
        raise ValueError("Non-standard JSON constant")
    def unique_pairs(pairs):
        result = {}
        for key, value in pairs:
            if key in result:
                raise ValueError("Duplicate JSON object key")
            result[key] = value
        return result
    return json.loads(data.decode("utf-8"), object_pairs_hook=unique_pairs, parse_constant=reject_constant)

def validate_email_asset(slug, rel, data):
    if slug != "sparksprint-email-automation" or rel not in EMAIL_ASSET_PATHS:
        raise RuntimeError("Unknown email design asset")
    limit = 65536 if rel == EMAIL_CATALOG_PATH else 16384
    if not 2 <= len(data) <= limit:
        raise RuntimeError("Invalid email design asset size")
    try:
        asset = strict_json(data)
        if not isinstance(asset, dict):
            raise ValueError("Expected a JSON object")
        if rel == EMAIL_CATALOG_PATH:
            if set(asset) != {"schema_version", "status", "blueprints"} or not isinstance(asset.get("blueprints"), list):
                raise ValueError("Invalid campaign catalog shape")
        elif (set(asset) - {"design"} != {"title", "subject", "preheader", "brand", "sender", "unsubscribe_url", "blocks"} or not isinstance(asset.get("blocks"), list) or ("design" in asset and asset["design"] not in ("minimal", "executive", "hero", "editorial", "offer", "newsletter"))):
            raise ValueError("Invalid declarative template shape")
    except (ValueError, UnicodeDecodeError) as e:
        raise RuntimeError("Invalid email design JSON") from e


def sha(data):
    return hashlib.sha256(data).hexdigest()

def header(data, name):
    text = data.decode("utf-8")
    match = re.search(r"^\s*\*?\s*" + re.escape(name) + r":\s*([^\r\n]+)$", text, re.M)
    if not match:
        raise RuntimeError(f"Missing {name}")
    return match.group(1).strip()

def item(name, content):
    info = zipfile.ZipInfo(name, (2026, 1, 1, 0, 0, 0))
    info.compress_type = zipfile.ZIP_DEFLATED
    info.external_attr = (stat.S_IFREG | 0o644) << 16
    return info, content

def module_archive(folder, php):
    slug = folder.name
    if folder.is_symlink() or not folder.is_dir():
        raise RuntimeError(f"Invalid module folder {slug}")
    members = []
    for p in sorted(folder.rglob("*")):
        rel = p.relative_to(folder)
        if any(s.startswith(".") or s in {"tests", "tools", "__pycache__"} for s in rel.parts):
            continue
        if p.is_symlink():
            raise RuntimeError(f"Unexpected symbolic link: {p}")
        if not p.is_file() or p.suffix in {".md", ".py", ".cjs"}:
            continue
        if p.suffix not in MATERIAL:
            # The service landing page ships only its named original WebP design boards.
            approved_social_images = {"01-healthcare-concept.webp", "02-restaurant-concept.webp", "03-real-estate-concept.webp", "04-retail-concept.webp", "05-professional-concept.webp", "hero-social.webp"}
            if slug == "sparksprint-email-automation" and rel.as_posix() in EMAIL_ASSET_PATHS:
                max_bytes = 65536 if rel.as_posix() == EMAIL_CATALOG_PATH else 16384
                if p.stat().st_size > max_bytes:
                    raise RuntimeError(f"Oversize email design asset: {p}")
                validate_email_asset(slug, rel.as_posix(), p.read_bytes())
            elif slug == "sparksprint-email-automation" and rel.as_posix() in EMAIL_IMAGE_HASHES:
                if p.stat().st_size > 65536:
                    raise RuntimeError(f"Oversize email image: {p}")
                validate_email_image(slug, rel.as_posix(), p.read_bytes())
            elif slug == "sparksprint-services" and rel.parent.as_posix() == "assets/social" and rel.name in approved_social_images and 16 <= p.stat().st_size <= 250000:
                image_header = p.read_bytes()[:16]
                if image_header[:4] != b"RIFF" or image_header[8:12] != b"WEBP":
                    raise RuntimeError(f"Invalid WebP material: {p}")
            else:
                raise RuntimeError(f"Unknown installable file: {p}")
        if not all(re.fullmatch(r"[A-Za-z0-9_.-]+", s) and s not in {".", ".."} for s in rel.parts):
            raise RuntimeError(f"Invalid archive member path: {p}")
        data = p.read_bytes()
        if p.suffix == ".php":
            subprocess.run([php, "-n", "-l", str(p)], check=True, stdout=subprocess.DEVNULL)
        members.append((slug + "/" + rel.as_posix(), data))
    if slug == "sparksprint-email-automation":
        actual = {name[len(slug)+1:] for name, _ in members if name.endswith(".json")}
        images = {name[len(slug)+1:] for name, _ in members if name.endswith(".png")}
        if images != set(EMAIL_IMAGE_HASHES):
            raise RuntimeError("Email image set incomplete")
        if actual != EMAIL_ASSET_PATHS:
            raise RuntimeError("Email design asset set incomplete")
    entry_name = slug + "/" + slug + ".php"
    entry = dict(members).get(entry_name)
    if entry is None:
        raise RuntimeError(f"Missing module entry {entry_name}")
    header(entry, "Plugin Name")
    version = header(entry, "Version")
    req_wp = header(entry, "Requires at least")
    req_php = header(entry, "Requires PHP")
    if not re.fullmatch(r"\d+\.\d+\.\d+", version) or not all(re.fullmatch(r"\d+\.\d+(?:\.\d+)?", v) for v in [req_wp, req_php]):
        raise RuntimeError(f"Invalid plugin header: {slug}")
    out = io.BytesIO()
    with zipfile.ZipFile(out, "w") as z:
        for name, content in members:
            z.writestr(*item(name, content))
    raw = out.getvalue()
    if not raw or len(raw) > MAX_ARCHIVE:
        raise RuntimeError(f"Oversize package {slug}")
    with zipfile.ZipFile(io.BytesIO(raw)) as z:
        if z.testzip() is not None or sorted(z.namelist()) != sorted(dict(members)):
            raise RuntimeError(f"Package verification failed {slug}")
    return raw, {"version": version, "requires_wp": req_wp, "requires_php": req_php,
                 "bytes": len(raw), "sha256": sha(raw)}

def emit(php, destination, companions):
    # Construct all packages in memory before modifying output.
    payloads = {}
    independent = {}
    index = {}
    for key in MODULES:
        raw, index[key] = module_archive(PLUGINS / ("sparksprint-" + key), php)
        payloads["sparksprint-" + key + ".zip.php"] = GUARD + base64.b64encode(raw) + b"\n"
        independent["sparksprint-" + key + "-" + index[key]["version"] + ".zip"] = raw
    manifest = json.dumps({"schema": 1, "modules": index}, sort_keys=True, indent=2).encode() + b"\n"
    payloads["manifest.json.php"] = GUARD + base64.b64encode(manifest) + b"\n"
    bundles = HERE / "bundles"
    bundles.mkdir(exist_ok=True)
    if bundles.is_symlink():
        raise RuntimeError("Bundle directory must not be a symbolic link.")
    expected = set(payloads)
    unexpected = set(p.name for p in bundles.iterdir()) - expected
    if unexpected:
        raise RuntimeError(f"Unexpected bundle files: {sorted(unexpected)}")
    for name, data in payloads.items():
        dest = bundles / name
        if dest.is_symlink():
            raise RuntimeError("Unexpected output symlink")
        dest.write_bytes(data)
    anchor = HERE / "bundle-sha.php"
    if anchor.is_symlink():
        raise RuntimeError("Unexpected index symlink")
    anchor.write_text("<?php\ndefined('ABSPATH') || exit;\nreturn '" + sha(manifest) + "';\n")
    data, meta = module_archive(HERE, php)
    # wrapper files are PHP but direct execution exits before rendering encoded content
    destination.parent.mkdir(parents=True, exist_ok=True)
    destination.write_bytes(data)
    if companions is not None:
        companions.mkdir(parents=True, exist_ok=True)
        if companions.is_symlink():
            raise RuntimeError("Companion output directory cannot be a symlink")
        for name, content in {**independent, "manifest.json": manifest}.items():
            path = companions / name
            if path.is_symlink() or (path.exists() and path.read_bytes() != content):
                raise RuntimeError(f"Existing different companion output: {path}; use a fresh directory")
            if not path.exists():
                path.write_bytes(content)
        print(f"Exported {len(independent)} exact companion archives to {companions}")
    print(f"Manager version {meta['version']}; {len(index)} bundled independent plugin ZIPs, {len(data)} bytes.")
    print(f"Manifest SHA256 {sha(manifest)}")
    print(f"Manager ZIP SHA256 {sha(data)}")
    print(destination)

if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--php", default=shutil.which("php"))
    ap.add_argument("--output", type=Path, required=True)
    ap.add_argument("--companions-output", type=Path, help="Optional separate directory for the exact nested plugin ZIPs and manifest")
    args = ap.parse_args()
    if not args.php:
        raise SystemExit("PHP CLI required to lint bundled module sources.")
    emit(args.php, args.output.resolve(), args.companions_output.resolve() if args.companions_output else None)
