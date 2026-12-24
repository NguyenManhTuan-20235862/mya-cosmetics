"""Scan tracked files or reachable Git history without printing secret values."""
import argparse
import pathlib
import re
import subprocess
import sys

LIMIT = 2_000_000
patterns = {
    "private-key": re.compile(r"-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----"),
    "aws-key-id": re.compile(r"\b(?:AKIA|ASIA)[A-Z0-9]{16}\b"),
    "github-token": re.compile(r"\b(?:ghp_|github_pat_)[A-Za-z0-9_]{30,}\b"),
    "api-token": re.compile(r"\b(?:sk-(?:proj|svcacct)-[A-Za-z0-9_-]{30,}|xox[baprs]-[A-Za-z0-9-]{20,})\b"),
    "app-key": re.compile(r"^\s*APP_KEY\s*=\s*base64:[A-Za-z0-9+/]{40,}={0,2}", re.M),
    "credential-assignment": re.compile(r"^[ \t]*(?:DB_PASSWORD|REDIS_PASSWORD|MINIO_ROOT_PASSWORD|AWS_SECRET_ACCESS_KEY|ADMIN_PASSWORD)[ \t]*=[ \t]*[\"']?[^\s\"'#][^\r\n]{7,}", re.M),
}


def scan(content: bytes, label: str) -> int:
    decoded = content.decode("utf-8", errors="ignore")
    findings = 0
    for kind, pattern in patterns.items():
        for match in pattern.finditer(decoded):
            line = decoded[:match.start()].count("\n") + 1
            print(f"FAIL: possible {kind} at {label}:{line} (value hidden)")
            findings += 1
    return findings


def tracked() -> int:
    files = subprocess.check_output(["git", "ls-files", "-z"]).decode().split("\0")
    findings = 0
    for name in filter(None, files):
        path = pathlib.Path(name)
        if path.name in {".env", ".env.local"}:
            print(f"FAIL: environment file tracked: {name}")
            findings += 1
        if path.is_file() and path.stat().st_size <= LIMIT:
            findings += scan(path.read_bytes(), name)
    print("Secret scan failed." if findings else "PASS: tracked-file secret scan.")
    return int(findings > 0)


def history() -> int:
    # Unique reachable object IDs avoid rescanning identical blobs at every commit.
    # Use git object plumbing, not checkout/reset, and never put blob contents on stdout.
    paths = {}
    for line in subprocess.check_output(["git", "rev-list", "--objects", "--all"]).splitlines():
        oid, _, name = line.partition(b" ")
        paths[oid.decode("ascii")] = name.decode("utf-8", errors="replace")
    ids = "\n".join(paths).encode("ascii") + b"\n"
    metadata = subprocess.run(
        ["git", "cat-file", "--batch-check"], input=ids,
        stdout=subprocess.PIPE, check=True,
    ).stdout.splitlines()
    count = skipped = findings = 0
    with subprocess.Popen(
        ["git", "cat-file", "--batch"], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
    ) as cat:
        assert cat.stdin is not None and cat.stdout is not None
        for line in metadata:
            oid_bytes, kind, size_bytes = line.split()
            if kind != b"blob":
                continue
            oid = oid_bytes.decode("ascii")
            label = f"blob {oid[:12]} {paths[oid]}"
            if pathlib.PurePosixPath(paths[oid]).name in {".env", ".env.local"}:
                print(f"FAIL: environment file in history: {label} (contents hidden)")
                findings += 1
            size = int(size_bytes)
            if size > LIMIT:
                skipped += 1
                continue
            cat.stdin.write(oid_bytes + b"\n")
            cat.stdin.flush()
            header = cat.stdout.readline().split()
            if header != [oid_bytes, b"blob", size_bytes]:
                raise RuntimeError("Unexpected object response")
            content = cat.stdout.read(size)
            if len(content) != size or cat.stdout.read(1) != b"\n":
                raise RuntimeError("Incomplete object response")
            if b"\0" in content:
                skipped += 1
                continue
            count += 1
            findings += scan(content, label)
        cat.stdin.close()
        cat.stdout.close()
        if cat.wait():
            raise RuntimeError("Git object scan did not complete")
    print(f"History scan: {count} unique text blobs, {skipped} binary or over {LIMIT} bytes skipped, {findings} possible findings.")
    return int(findings > 0)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--history", action="store_true", help="scan reachable local refs instead of the current tracked files")
    args = parser.parse_args()
    sys.exit(history() if args.history else tracked())
