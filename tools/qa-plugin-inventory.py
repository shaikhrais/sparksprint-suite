#!/usr/bin/env python3
"""Read-only release/test inventory. Does not run test fixtures or connect to WordPress."""
from __future__ import annotations

import argparse
import ast
import hashlib
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
EXCLUDED_SOURCE_ONLY = {"clarity-consent"}
# Explicitly reviewed native/browser journey membership, not inferred from an admin link.
# A listed browser is an available source test, not a recorded pass.
BROWSER = {
    "booking": ["tools/public-funnel-browser.cjs"],
    "content": ["tools/monthly-artwork-browser.cjs", "tools/creative-delivery-browser.cjs", "tools/creative-studio-browser.cjs"],
    "contracts": ["tools/contract-workflow-browser.cjs", "tools/contract-application-browser.cjs",
                  "tools/contract-simple-application-browser.cjs", "tools/contract-training-registration-browser.cjs"],
    "customers": ["tools/dashboard-screenshots.cjs", "tools/customer-onboarding-browser.cjs", "tools/customer-handover-browser.cjs"],
    "email-automation": ["tools/dashboard-screenshots.cjs"],
    "erp-master": ["plugins/sparksprint-portal/tests/backend-menu-browser.cjs"],
    "integrations": ["tools/monthly-artwork-browser.cjs"],
    "leads": ["tools/public-funnel-browser.cjs"],
    "mail": ["tools/contract-workflow-browser.cjs"],  # contract mail preview only
    "portal": ["tools/dashboard-screenshots.cjs", "plugins/sparksprint-portal/tests/partial-nav-browser.cjs",
               "plugins/sparksprint-portal/tests/admin-partial-nav-browser.cjs",
               "plugins/sparksprint-portal/tests/backend-menu-browser.cjs", "tools/portal-feedback-browser.cjs"],
    "projects": ["tools/project-acceptance-browser.cjs", "tools/dashboard-screenshots.cjs"],
    "reporting": ["tools/customer-monthly-report-browser.cjs", "tools/project-acceptance-browser.cjs", "tools/dashboard-screenshots.cjs"],
    "role-dashboards": ["tools/dashboard-screenshots.cjs", "plugins/sparksprint-portal/tests/backend-menu-browser.cjs"],
    "sales": ["tools/dashboard-screenshots.cjs"],
    "support": ["tools/customer-conversations-browser.cjs", "tools/portal-feedback-browser.cjs"],
    "website-manager": ["tools/website-performance-browser.cjs", "plugins/sparksprint-website-manager/tests/screenshot-browser.cjs"],
}
ADDITIONAL = {
    "backup": ["tools/backup-recovery-fixture.php", "tools/backup-recovery-restore.php", "tools/backup-recovery-boot.php"],
    "commerce": ["plugins/sparksprint-commerce/tools/woo-runtime.php", "plugins/sparksprint-commerce/tools/woo-bootstrap.php"],
    "contracts": ["tools/contract-canonical-verify.py", "tools/contract-application-verify.py",
                  "tools/contract-simple-application-verify.py", "tools/contract-training-registration-verify.py"],
}


def relative(p: Path) -> str:
    return p.relative_to(ROOT).as_posix()


def package_names(path: Path) -> list[str]:
    for n in ast.parse(path.read_text()).body:
        if isinstance(n, ast.Assign) and any(isinstance(t, ast.Name) and t.id == "expected" for t in n.targets):
            value = ast.literal_eval(n.value)
            if isinstance(value, list) and all(isinstance(v, str) for v in value):
                return value
    raise ValueError("Cannot determine package.py literal expected module list")


def runtime_names(path: Path) -> list[str]:
    match = re.search(r"\$expected\s*=\s*array\(([^)]*)\)", path.read_text())
    if not match:
        raise ValueError("Cannot determine wp-synthetic.php expected module list")
    return re.findall(r"'([^']+)'", match.group(1))


def manager_names(path: Path) -> list[str] | None:
    content = path.read_text()
    if "static function catalog()" not in content or "static function classify" not in content:
        return None
    section = content.split("static function catalog()", 1)[1].split("static function classify", 1)[0]
    names = re.findall(r"^\s*'([^']+)'=>array\(", section, re.M)
    return names or None


def version(entry: Path) -> str | None:
    if not entry.is_file():
        return None
    m = re.search(r"(?m)^\s*\*?\s*Version:\s+([0-9.]+)", entry.read_text())
    return m.group(1) if m else None


def main() -> int:
    args = argparse.ArgumentParser(description=__doc__)
    args.add_argument("--json", action="store_true", help="emit full file-level JSON to stdout")
    args.add_argument("--strict", action="store_true", help="fail if release inventory or listed test paths are inconsistent")
    opts = args.parse_args()

    package, runtime = ROOT/"tools/package.py", ROOT/"tools/wp-synthetic.php"
    workflow = ROOT/".github/workflows/ci.yml"
    names, activated = package_names(package), runtime_names(runtime)
    expected, tested = set(names), set(activated)
    source = {p.name.removeprefix("sparksprint-") for p in (ROOT/"plugins").glob("sparksprint-*") if p.is_dir()}
    errors: list[str] = []
    if len(names) != len(expected): errors.append("Duplicate package module")
    if len(activated) != len(tested): errors.append("Duplicate runtime module")
    if expected != tested: errors.append(f"Package/runtime mismatch: package-only={sorted(expected-tested)}, runtime-only={sorted(tested-expected)}")
    if expected-source: errors.append(f"Expected missing source: {sorted(expected-source)}")
    if (source-expected)-EXCLUDED_SOURCE_ONLY: errors.append(f"Unclassified source-only directory: {sorted((source-expected)-EXCLUDED_SOURCE_ONLY)}")

    ci = workflow.read_text()
    ci_browser = sorted(set(re.findall(r"(?:^|\s)node\s+([a-zA-Z0-9_./-]+\.cjs)\b", ci, re.M)))
    records = []
    for module in names:
        folder = ROOT/"plugins"/f"sparksprint-{module}"
        entry = folder/f"sparksprint-{module}.php"
        wp_smoke = folder/"tests/wp-smoke.php"
        v = version(entry)
        if not v: errors.append(f"{module}: missing entry/version")
        if not wp_smoke.is_file(): errors.append(f"{module}: missing wp-smoke.php")
        paths = sorted(relative(x) for x in (folder/"tests").rglob("*")
                       if x.is_file() and x.suffix in {".php", ".py", ".cjs", ".js"}
                       and "__pycache__" not in x.parts)
        browser = BROWSER.get(module, [])
        additional = ADDITIONAL.get(module, [])
        for ref in browser + additional:
            if not (ROOT/ref).is_file(): errors.append(f"{module}: missing listed test {ref}")
            if ref not in ci and ref not in ci_browser: errors.append(f"{module}: listed test not wired in current ci.yml: {ref}")
        records.append({
            "module": module, "version": v, "entry": relative(entry), "wp_smoke": relative(wp_smoke) if wp_smoke.is_file() else None,
            "tests": paths, "native_browser_scripts": browser, "additional_runtime_or_verifiers": additional,
        })

    catalog = manager_names(ROOT/"plugins/sparksprint-manager/sparksprint-manager.php")
    warnings = []
    if catalog is None:
        warnings.append("Plugin Manager named catalogue not parseable; inspect manually.")
    elif expected-set(catalog):
        warnings.append("Plugin Manager named catalogue does not include all release modules: "+", ".join(sorted(expected-set(catalog))))
    result = {
        "claim": "Source inventory only: does not execute tests, verify CI results, activate plugins or connect to a live site.",
        "registry_sha256": {relative(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in (package, runtime, workflow)},
        "release_modules": len(names), "runtime_modules": len(activated),
        "source_plugin_directories": len(source), "source_only": sorted(source-expected),
        "root_wp_smokes": sum(r["wp_smoke"] is not None for r in records),
        "modules_with_mapped_browser_sources": sum(bool(r["native_browser_scripts"]) for r in records),
        "manager_catalogue_count": len(catalog) if catalog else None,
        "ci_browser_scripts": ci_browser, "modules": records, "warnings": warnings, "errors": errors,
    }
    if opts.json:
        print(json.dumps(result, indent=2))
    else:
        print(result["claim"])
        print(f"Release package / disposable-runtime lists: {len(names)} / {len(activated)}")
        print(f"Plugin directories / release-only wp-smoke files: {len(source)} / {result['root_wp_smokes']}")
        print("Source-only: "+(", ".join(result["source_only"]) or "(none)"))
        print(f"Mapped native/browser journey coverage: {result['modules_with_mapped_browser_sources']}/{len(names)} modules (source coverage, not passes)")
        for r in records:
            print(f"{r['module']:22} {r['version'] or '?':8} {'WP' if r['wp_smoke'] else 'MISSING':7} {len(r['tests']):3} module test files  {len(r['native_browser_scripts']):2} mapped browser scripts")
        for w in warnings: print("WARNING: "+w)
        for e in errors: print("ERROR: "+e)
        print("Inventory consistency: "+("FAIL" if errors else "PASS"))
    return 1 if opts.strict and errors else 0


if __name__ == "__main__":
    raise SystemExit(main())
