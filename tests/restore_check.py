"""Restore the pre-change backup into a different, private database. Never overwrite the source."""

from pathlib import Path
import os, re, subprocess

root = Path(__file__).resolve().parents[1]
backup = root / "backend/storage/backups/before-workflow-20261030.sql"
target = "driveease_test_restore_20261030"
sql = backup.read_text(encoding="utf-8")
sql, count = re.subn(
    r"(?m)^(CREATE DATABASE[^\n]*?|USE )`driveease_db`",
    lambda m: m[1] + "`" + target + "`",
    sql,
)
assert count == 2, "Unexpected backup database directives; restore cancelled"
assert not re.search(r"(?m)^(?:CREATE DATABASE|USE )[^\n]*`driveease_db`", sql)
mysql = "C:/xampp/mysql/bin/mysql.exe"
env = os.environ.copy()
if env.get("DRIVEEASE_DB_PASSWORD"):
    env["MYSQL_PWD"] = env["DRIVEEASE_DB_PASSWORD"]
command = [
    mysql,
    "-u",
    env.get("DRIVEEASE_DB_USER", "root"),
    "-h",
    env.get("DRIVEEASE_DB_HOST", "127.0.0.1"),
    "-P",
    env.get("DRIVEEASE_DB_PORT", "3306"),
]
# Refuse to overwrite even a previous restore-test run containing records.
exists = subprocess.check_output(
    command
    + [
        "-N",
        "-e",
        f"SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='{target}'",
    ],
    env=env,
    text=True,
).strip()
assert exists == "0", (
    "Restore-test database already exists; inspect it instead of overwriting it"
)
subprocess.run(command, input=sql, text=True, env=env, check=True, capture_output=True)
counts = subprocess.check_output(
    command
    + [
        "-N",
        "-e",
        f"SELECT (SELECT COUNT(*) FROM {target}.users),(SELECT COUNT(*) FROM {target}.reservations),(SELECT COUNT(*) FROM {target}.payments)",
    ],
    env=env,
    text=True,
).strip()
assert counts.split() == ["3", "2", "1"], f"Unexpected snapshot counts: {counts}"
print(
    "PASS: Private backup restored to",
    target,
    "with 3 accounts, 2 reservations, and 1 payment. Original database was not targeted.",
)
