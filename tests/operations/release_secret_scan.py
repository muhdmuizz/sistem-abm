"""Bounded release scan: current tracked text + compiled public assets. Never prints matches."""
import collections
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parents[2]
# Known high-confidence token/key formats only. Not an entropy, history, binary,
# obfuscated-token or deployed-configuration scan.
PATTERNS = {
    "pem_private_key": re.compile(rb"-----BEGIN (?:RSA |EC |DSA |OPENSSH |ENCRYPTED )?PRIVATE KEY-----"),
    "github_token": re.compile(rb"(?<![A-Za-z0-9_])(?:gh[pousr]_[A-Za-z0-9]{36,255}|github_pat_[A-Za-z0-9_]{30,255})"),
    "google_api_key": re.compile(rb"AIza[0-9A-Za-z_-]{35}"),
    "google_oauth_secret": re.compile(rb"GOCSPX-[A-Za-z0-9_-]{20,}"),
    "aws_access_key": re.compile(rb"(?<![A-Z0-9])(?:AKIA|ASIA)[A-Z0-9]{16}(?![A-Z0-9])"),
    "stripe_live_key": re.compile(rb"(?<![A-Za-z0-9_])(?:sk|rk)_live_[A-Za-z0-9]{16,}"),
}
TEXT_SUFFIXES = {".php", ".js", ".mjs", ".cjs", ".ts", ".tsx", ".css", ".scss",
                 ".json", ".yml", ".yaml", ".md", ".txt", ".xml", ".html", ".svg",
                 ".env", ".ini", ".conf", ".sh", ".ps1", ".py", ".sql", ".lock",
                 ".map", ".gitignore", ".gitattributes", ".htaccess", ".csv"}
MAX_BYTES = 20 * 1024 * 1024


def scan(paths):
    counts = collections.Counter()
    findings = collections.Counter()
    for name in sorted(set(paths)):
        path = ROOT / name
        if path.is_symlink():
            counts["symlink_unscanned"] += 1
            continue
        if not path.is_file():
            counts["missing_unscanned"] += 1
            continue
        # Only example environment templates belong in the tracked tree.
        if path.name == ".env" or (path.name.startswith(".env.") and path.name != ".env.example"):
            findings["environment_file"] += 1
        if path.name.endswith((".key", ".p12", ".pfx", ".kdbx")):
            findings["potential_private_key_file"] += 1
        if path.suffix.lower() not in TEXT_SUFFIXES and path.name not in {".env.example", "artisan"}:
            counts["non_text_unscanned"] += 1
            continue
        if path.stat().st_size > MAX_BYTES:
            counts["oversize_unscanned"] += 1
            continue
        content = path.read_bytes()
        counts["text_scanned"] += 1
        for key, pattern in PATTERNS.items():
            if pattern.search(content):
                findings[key] += 1
    return counts, findings


def main():
    # Synthetic fixture sanity checks are assembled, not stored as detectable literal tokens.
    assert PATTERNS["pem_private_key"].search(b"-----BEGIN " + b"PRIVATE KEY-----")
    assert PATTERNS["github_token"].search(b"ghp_" + b"a" * 36)
    assert PATTERNS["google_oauth_secret"].search(b"GOCSPX-" + b"a" * 20)
    tracked = subprocess.check_output(["git", "ls-files", "-z"], cwd=ROOT).decode().split("\0")
    tracked = [name for name in tracked if name]
    build_dir = ROOT / "public" / "build"
    if not build_dir.is_dir():
        raise SystemExit("Missing compiled public/build; build scope was not tested.")
    build = [str(p.relative_to(ROOT)) for p in build_dir.rglob("*") if p.is_file()]
    if not build:
        raise SystemExit("Missing compiled assets; build scope was not tested.")
    counts, findings = scan(tracked + build)
    print(f"Tracked paths: {len(tracked)}; compiled public asset paths: {len(build)}")
    print("Scope counts:", dict(sorted(counts.items())))
    print("High-confidence finding categories:", dict(sorted(findings.items())))
    print("No secret values or matched paths reported. Excludes Git history, binaries, oversize text, symlink targets, "
          "unknown/obfuscated formats and untracked deployed secrets.")
    return 1 if findings or counts["oversize_unscanned"] or counts["missing_unscanned"] else 0


if __name__ == "__main__":
    sys.exit(main())
