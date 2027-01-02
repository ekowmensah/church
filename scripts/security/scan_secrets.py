#!/usr/bin/env python3
"""Redacted secret checks for tracked files, staged content and Git history."""
import argparse
import re
import subprocess
import sys
from pathlib import Path

PATTERNS = [
    ("private-key", re.compile(rb"-----BEGIN (?:RSA |EC |DSA |OPENSSH |ENCRYPTED )?PRIVATE KEY-----")),
    ("provider-secret", re.compile(rb"\b(?:sk_(?:live|test)_[A-Za-z0-9]{16,}|sk-proj-[A-Za-z0-9_-]{30,}|gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}|(?:AKIA|ASIA)[A-Z0-9]{16}|xox[baprs]-[A-Za-z0-9-]{15,})\b")),
    ("literal-authorization", re.compile(rb"\b(?:Basic|Bearer)\s+[A-Za-z0-9_+/=.-]{16,}")),
    ("literal-credential", re.compile(rb'''(?i)\b(?:api[_-]?key|api[_-]?secret|client[_-]?secret|device_password|valid_password|secret_key|HIKVISION_API_KEY)\s*["']?\s*(?:=>|[:=])\s*["'](?P<value>[^"'\r\n]{8,})["']''')),
]
PLACEHOLDER = re.compile(rb"(?i)^(?:your|example|dummy|placeholder|replace|sample|test|mock|fixture|\[|\*|<|\$)")
EXCLUDED = ("AdminLTE/", "assets/vendor/", "assets/_backup/", "vendor/", "node_modules/")


def detect(data):
    if b"\0" in data[:4096]:
        return []
    findings = []
    for name, pattern in PATTERNS:
        for match in pattern.finditer(data):
            value = match.groupdict().get("value") or match[0]
            if PLACEHOLDER.match(value):
                continue
            if value.lower() in (b"api key", b"api secret", b"api_key", b"api_secret", b"password_hash"):
                continue
            if b" . $" in value or re.fullmatch(rb"[A-Z0-9_]+_(?:API_KEY|API_SECRET|PASSWORD|TOKEN)", value):
                continue  # PHP concatenation or an environment variable name.
            findings.append((name, data.count(b"\n", 0, match.start()) + 1))
    return findings


def git(*args):
    return subprocess.check_output(["git", *args], stderr=subprocess.DEVNULL)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--staged", action="store_true")
    parser.add_argument("--history", action="store_true")
    args = parser.parse_args()
    errors = set()
    count = 0

    def inspect(path, data, prefix=""):
        nonlocal count
        if path.startswith(EXCLUDED):
            return
        count += 1
        if path.lower().endswith(".sql") and "/" not in path:
            errors.add((prefix + path, 1, "root-database-export"))
        for rule, line in detect(data):
            errors.add((prefix + path, line, rule))
        if Path(path).name == ".env":
            errors.add((prefix + path, 1, "tracked-environment-secrets"))

    if args.history:
        process = subprocess.Popen(["git", "cat-file", "--batch"], stdin=subprocess.PIPE, stdout=subprocess.PIPE)
        try:
            for entry in git("rev-list", "--objects", "--all").decode(errors="replace").splitlines():
                parts = entry.split(" ", 1)
                if len(parts) != 2 or parts[1].startswith(EXCLUDED):
                    continue
                oid, path = parts
                process.stdin.write((oid + "\n").encode()); process.stdin.flush()
                header = process.stdout.readline().split()
                if len(header) < 3:
                    continue
                data = process.stdout.read(int(header[2])); process.stdout.read(1)
                if header[1] == b"blob":
                    inspect(path, data, oid[:12] + ":")
            inspect("commit-messages", git("log", "--all", "--format=%B"), "history:")
        finally:
            process.stdin.close(); process.wait()
    else:
        names = git("diff", "--cached", "--name-only", "--diff-filter=ACMR", "-z") if args.staged else git("ls-files", "-z")
        for path in names.decode(errors="replace").split("\0"):
            if not path:
                continue
            try:
                data = git("show", ":" + path) if args.staged else Path(path).read_bytes()
            except (OSError, subprocess.CalledProcessError):
                continue
            inspect(path, data)
    for path, line, rule in sorted(errors):
        print(f"{path}:{line}: {rule} [VALUE REDACTED]")
    print(f"Scanned {count} file versions; {len(errors)} finding(s).")
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main())
