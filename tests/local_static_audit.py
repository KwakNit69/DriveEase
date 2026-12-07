#!/usr/bin/env python3
"""Run offline syntax, route, and migration checks. No MySQL access is required."""

from pathlib import Path
import re, subprocess, sys

ROOT = Path(__file__).resolve().parents[1]
checks = []
for ext, tool, args in [("php", "php", ["-l"]), ("js", "node", ["--check"])]:
    for f in (ROOT / "backend" if ext == "php" else ROOT / "frontend").rglob(
        "*." + ext
    ):
        result = subprocess.run([tool, *args, str(f)], capture_output=True, text=True)
        if result.returncode:
            checks.append((str(f.relative_to(ROOT)), result.stderr or result.stdout))
js_files = list((ROOT / "frontend").rglob("*.js"))
api_dir = ROOT / "backend/api"
missing = []
for f in js_files:
    s = f.read_text(errors="replace")
    for route in re.findall(r"/DriveEase/backend/api/([\w-]+\.php)", s):
        if not (api_dir / route).exists():
            missing.append((str(f.relative_to(ROOT)), route))
required = [
    "20261017_payment_refunds.sql",
    "20261017_rental_inspections.sql",
    "20261017_rental_return_assessments.sql",
    "20261017_reservation_replacements.sql",
    "20261017_reservation_status_history.sql",
]
missing_migrations = [
    x for x in required if not (ROOT / "database/migrations" / x).exists()
]
print(
    f"Checked {len(list((ROOT / 'backend').rglob('*.php')))} PHP files and {len(js_files)} JS files"
)
print("Missing API route files:", missing)
print("Missing required migration files:", missing_migrations)
print("Syntax failures:", len(checks))
for item in checks[:15]:
    print("ERROR:", item)
if checks or missing or missing_migrations:
    sys.exit(1)
print("PASS: Offline syntax and route checks")
