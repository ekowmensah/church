#!/usr/bin/env python3
"""Prepare a sanitized LOCAL mirror, preserving the working repository and remotes."""
import argparse
import json
import os
import re
import shutil
import subprocess
import sys
from pathlib import Path
from scan_secrets import detect

NEW_FILES = [
    ".github/workflows/secret-scan.yml", "helpers/environment.php",
    "helpers/private_storage.php", "helpers/sensitive_data.php", "helpers/sms_configuration.php",
    "scripts/security/scan_secrets.py", "scripts/security/prepare_clean_history.py",
    "tests/security_secret_storage_smoke.php", "tests/security_secret_scanner_test.py",
    "docs/CREDENTIAL_SECURITY.md", "logs/.htaccess", "tests/.htaccess", "scripts/security/.htaccess",
]
REMOVE_PATHS = [
    ".env", ".env.local", ".env.production", "application.env", "logs/", "logs.bak/",
    "CURRENT_myfreemangit.sql", "fmckgmib_portal.sql", "fmckgmib_portal (1).sql",
    "fmckgmib_portal_2026_09.sql", "myfreemangit_2026_09.sql",
    "api_hikvision_attendance.php", "api/hikvision/push-logs.php", "check_hikvision_device.php",
    "debug_hikvision.php", "hikvision_sync_agent.php", "manual_sync_test.php",
    "sync_hikvision_users.php", "test_attendance_sync.php", "test_hikvision_setup.php",
    "api/device_status.php", "api/sync_attendance.php", "api/test_connection.php",
]


def command(*args, cwd=None, data=None):
    result = subprocess.run(args, cwd=cwd, input=data, capture_output=True)
    if result.returncode:
        # Tool stderr may contain sensitive diff context. Never echo it.
        raise RuntimeError("Local history preparation failed in " + Path(args[0]).name)
    return result.stdout


def preserve_reviewed_head(source, mirror, destination):
    """Keep reviewed current code intact even when historical patterns overlap it."""
    changed = command("git", "diff", "--name-only", "--diff-filter=ACMR", "HEAD", cwd=source).decode().splitlines()
    expected = {}
    for name in sorted(set(changed + NEW_FILES)):
        path = source / name
        if name.startswith("logs/") or Path(name).name == ".env" or (name.lower().endswith(".sql") and "/" not in name) or not path.is_file():
            continue
        if path.is_symlink() or not path.resolve().is_relative_to(source):
            raise RuntimeError("Reviewed file is outside the source tree.")
        content = path.read_bytes().replace(b"\r\n", b"\n")
        if detect(content):
            raise RuntimeError("A reviewed file still contains a credential: " + name)
        expected[name] = content
    restore = {}
    for name, content in expected.items():
        existing = subprocess.run(["git", "show", "HEAD:" + name], cwd=mirror, capture_output=True)
        if existing.returncode or existing.stdout.replace(b"\r\n", b"\n") != content:
            restore[name] = content
    if restore:
        worktree = destination / "reviewed-head"
        if worktree.exists():
            raise RuntimeError("The reviewed-head directory already exists; choose a fresh destination.")
        previous = command("git", "rev-parse", "HEAD", cwd=mirror).decode().strip()
        branch = command("git", "symbolic-ref", "HEAD", cwd=mirror).decode().strip()
        command("git", "worktree", "add", "--detach", str(worktree), previous, cwd=mirror)
        for name, content in restore.items():
            path = worktree / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(content)
            command("git", "add", "-f", "--", name, cwd=worktree)
        author = command("git", "config", "user.name", cwd=source).decode().strip()
        email = command("git", "config", "user.email", cwd=source).decode().strip()
        command("git", "-c", "user.name=" + author, "-c", "user.email=" + email,
                "commit", "-m", "Preserve reviewed security code after historical credential redaction", cwd=worktree)
        current = command("git", "rev-parse", "HEAD", cwd=worktree).decode().strip()
        command("git", "update-ref", branch, current, previous, cwd=mirror)
    for name, content in expected.items():
        if command("git", "show", "HEAD:" + name, cwd=mirror).replace(b"\r\n", b"\n") != content:
            raise RuntimeError("Reviewed implementation verification failed: " + name)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--destination", required=True, type=Path)
    parser.add_argument("--filter-repo-module", required=True, type=Path)
    parser.add_argument("--resume", action="store_true", help="Finalize an already-filtered private copy after a verification failure.")
    parser.add_argument("--replacement-file", type=Path, help="Optional private exact-match expressions from the credential audit.")
    args = parser.parse_args()
    source = Path(command("git", "rev-parse", "--show-toplevel").decode().strip()).resolve()
    destination = args.destination.resolve()
    if not destination.is_absolute() or destination == source or destination.is_relative_to(source):
        raise RuntimeError("The destination must be outside the working repository.")
    for parent in [destination, *destination.parents]:
        if parent.name.lower() in ("htdocs", "public_html", "wwwroot", "www"):
            raise RuntimeError("The history copy must be outside the web root.")
    if destination.exists() and not args.resume:
        raise RuntimeError("Choose a new, empty destination; nothing will be overwritten.")
    module = args.filter_repo_module.resolve(strict=True)
    destination.mkdir(parents=True, mode=0o700, exist_ok=args.resume)
    snapshot = destination / "snapshot"
    mirror = destination / "clean.git"
    source_head = command("git", "rev-parse", "HEAD", cwd=source).decode().strip()
    if args.resume:
        if not (mirror / "HEAD").is_file() or not (mirror / "filter-repo" / "already_ran").is_file():
            raise RuntimeError("Resume requires a previously filtered private mirror.")
        preserve_reviewed_head(source, mirror, destination)
        for remote in command("git", "remote", cwd=mirror).decode().splitlines():
            command("git", "remote", "remove", remote, cwd=mirror)
        report = {"source_head": source_head, "source_preserved": True, "sanitized_mirror": str(mirror),
                  "network_push_performed": False, "includes_working_security_fixes": True}
        (destination / "preparation-report.json").write_text(json.dumps(report, indent=2), encoding="utf-8")
        print(json.dumps(report))
        return
    command("git", "clone", "--no-hardlinks", "--no-checkout", str(source), str(snapshot))
    command("git", "checkout", "--force", cwd=snapshot)
    patch = command("git", "diff", "--binary", "--no-ext-diff", "--no-textconv", "HEAD", cwd=source)
    if patch:
        command("git", "apply", "--index", "-", cwd=snapshot, data=patch)
    for name in NEW_FILES:
        current = source / name
        if not current.is_file():
            continue
        if current.is_symlink() or not current.resolve().is_relative_to(source):
            raise RuntimeError("Refusing a file outside the source tree.")
        target = snapshot / name
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(current, target)
        command("git", "add", "-f", "--", name, cwd=snapshot)
    if command("git", "diff", "--cached", "--name-only", cwd=snapshot).strip():
        name = command("git", "config", "user.name", cwd=source).decode().strip()
        email = command("git", "config", "user.email", cwd=source).decode().strip()
        command("git", "-c", "user.name=" + name, "-c", "user.email=" + email,
                "commit", "-m", "Protect private credentials and block web-accessible archives", cwd=snapshot)
    command("git", "clone", "--mirror", "--no-hardlinks", str(snapshot), str(mirror))
    # Patterns contain no actual secret values. Old configuration, logs and
    # exports are removed; literal credentials in retained code are replaced.
    expressions = destination / "replacement-patterns.txt"
    expressions.write_text(
        r"regex:\bsk_(?:live|test)_[A-Za-z0-9]{16,}==>[REMOVED_CREDENTIAL]" + "\n" +
        r"regex:\bsk-proj-[A-Za-z0-9_-]{30,}==>[REMOVED_CREDENTIAL]" + "\n" +
        r"regex:(?i)(Basic|Bearer)\s+[A-Za-z0-9_+/=.-]{16,}==>\1 [REMOVED_CREDENTIAL]" + "\n" +
        r'''regex:(?i)((?:api[_-]?key|api[_-]?secret|clientsecret|device_password|valid_password|secret_key|HIKVISION_API_KEY)\s*["']?\s*(?:=>|[:=])\s*["'])(?![A-Z0-9_]+_(?:API_KEY|API_SECRET|PASSWORD|TOKEN)["'])(?!(?:API key|API secret|password_hash)["'])[^"'\r\n]{8,}(["'])==>\1[REMOVED_CREDENTIAL]\2''' + "\n",
        encoding="utf-8")
    if args.replacement_file:
        extra = args.replacement_file.resolve(strict=True)
        if extra.is_relative_to(source):
            raise RuntimeError("Exact credential expressions must be kept outside the repository.")
        with expressions.open("ab") as handle:
            handle.write(b"\n" + extra.read_bytes())
    options = [sys.executable, str(module), "--force", "--sensitive-data-removal", "--no-fetch",
               "--replace-text", str(expressions), "--replace-message", str(expressions),
               "--invert-paths", "--path-glob", "*.log"]
    historical_paths = [entry.split(" ", 1)[1] for entry in command("git", "rev-list", "--objects", "--all", cwd=snapshot).decode(errors="replace").splitlines() if " " in entry]
    root_exports = {name for name in historical_paths if "/" not in name and name.lower().endswith(".sql")}
    for name in sorted(set(REMOVE_PATHS) | root_exports):
        options.extend(["--path", name])
    command(*options, cwd=mirror)
    preserve_reviewed_head(source, mirror, destination)
    for remote in command("git", "remote", cwd=mirror).decode().splitlines():
        command("git", "remote", "remove", remote, cwd=mirror)
    report = {"source_head": source_head, "source_preserved": True,
              "sanitized_mirror": str(mirror), "network_push_performed": False,
              "includes_working_security_fixes": True}
    (destination / "preparation-report.json").write_text(json.dumps(report, indent=2), encoding="utf-8")
    print(json.dumps(report))


if __name__ == "__main__":
    main()
