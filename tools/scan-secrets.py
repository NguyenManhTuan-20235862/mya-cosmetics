"""Scan tracked files without printing secret values. Standard-library only."""
import pathlib
import re
import subprocess
import sys

patterns = [
    re.compile(r"-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----"),
    re.compile(r"\b(?:AKIA|ASIA)[A-Z0-9]{16}\b"),
    re.compile(r"\b(?:ghp_|github_pat_)[A-Za-z0-9_]{30,}\b"),
    re.compile(r"^\s*APP_KEY\s*=\s*base64:[A-Za-z0-9+/]{40,}={0,2}", re.M),
    re.compile(r"^[ \t]*(?:DB_PASSWORD|REDIS_PASSWORD|MINIO_ROOT_PASSWORD|AWS_SECRET_ACCESS_KEY|ADMIN_PASSWORD)[ \t]*=[ \t]*[\"']?[^\s\"'#][^\r\n]{7,}", re.M),
]
files = subprocess.check_output(["git", "ls-files", "-z"]).decode().split("\0")
failed = False
for name in filter(None, files):
    path = pathlib.Path(name)
    if path.name in {".env", ".env.local"}:
        print(f"FAIL: environment file tracked: {name}")
        failed = True
    if not path.is_file() or path.stat().st_size > 2_000_000:
        continue
    content = path.read_bytes().decode("utf-8", errors="ignore")
    for pattern in patterns:
        for match in pattern.finditer(content):
            line = content[:match.start()].count("\n") + 1
            print(f"FAIL: possible secret at {name}:{line} (value hidden)")
            failed = True
print("Secret scan failed." if failed else "PASS: tracked-file secret scan.")
sys.exit(1 if failed else 0)
