"""Exercise demo fixture twice in a fresh disposable database; never import live records."""

from pathlib import Path
import os, subprocess, uuid, sys

root = Path(__file__).resolve().parents[1]
mysql = os.environ.get("DRIVEEASE_MYSQL", "C:/xampp/mysql/bin/mysql.exe")
name = "driveease_test_demo_" + uuid.uuid4().hex[:12]
env = os.environ.copy()
env["MYSQL_PWD"] = env.get("DRIVEEASE_DB_PASSWORD", "")
command = [
    mysql,
    "-h",
    env.get("DRIVEEASE_DB_HOST", "127.0.0.1"),
    "-P",
    env.get("DRIVEEASE_DB_PORT", "3306"),
    "-u",
    env.get("DRIVEEASE_DB_USER", "root"),
    "-N",
    "-B",
]


def sql(query, database=None):
    return (
        subprocess.check_output(
            command + ([database] if database else []), input=query.encode(), env=env
        )
        .decode()
        .strip()
    )


created = False
try:
    assert name.startswith("driveease_test_demo_") and name.replace("_", "").isalnum()
    sql("CREATE DATABASE `" + name + "` CHARACTER SET utf8mb4;")
    created = True
    sql(
        (root / "database/schema.sql").read_text(encoding="utf-8")
        + "\n"
        + (root / "database/roles.sql").read_text(encoding="utf-8"),
        name,
    )
    env.update(
        DRIVEEASE_DEMO="1",
        DRIVEEASE_DB_NAME=name,
        DRIVEEASE_STORAGE_ROOT=str(root / "tests/.runtime/demo-seed-private"),
        DRIVEEASE_VEHICLE_STORAGE_ROOT=str(root / "tests/.runtime/demo-seed-vehicles"),
    )
    for _ in range(2):
        subprocess.run(
            ["C:/xampp/php/php.exe", str(root / "deployment/demo-seed.php")],
            env=env,
            check=True,
        )
    assert sql("SELECT COUNT(*) FROM users;", name) == "8"
    assert sql("SELECT COUNT(*) FROM vehicles;", name) == "10"
    assert sql("SELECT COUNT(*) FROM vehicle_images;", name) == "7"
    assert (
        sql(
            "SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name='Staff';",
            name,
        )
        == "3"
    )
    assert (
        sql(
            "SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.role_name='Customer';",
            name,
        )
        == "4"
    )
    assert (
        sql("SELECT COUNT(*) FROM customers;", name) == "4"
        and sql("SELECT COUNT(*) FROM staff;", name) == "3"
    )
    assert sql("SELECT COUNT(DISTINCT plate_number) FROM vehicles;", name) == "10"
    assert (
        sql(
            "SELECT COUNT(*) FROM vehicles WHERE image_path IS NOT NULL AND description LIKE '%Source: https://commons.wikimedia.org/%';",
            name,
        )
        == "7"
    )
    for file in (root / "deployment/demo-assets").glob("*.jpg"):
        assert (
            file.read_bytes()
            == (root / "tests/.runtime/demo-seed-vehicles" / file.name).read_bytes()
        )
    if "--export" in sys.argv:
        dump = os.environ.get("DRIVEEASE_MYSQLDUMP", "C:/xampp/mysql/bin/mysqldump.exe")
        output = root / "deployment/shared-host-dist/database/demo-install.sql"
        assert output.parent.is_dir(), "Prepare the shared-host package first"
        result = subprocess.check_output(
            [
                dump,
                "-h",
                env.get("DRIVEEASE_DB_HOST", "127.0.0.1"),
                "-P",
                env.get("DRIVEEASE_DB_PORT", "3306"),
                "-u",
                env.get("DRIVEEASE_DB_USER", "root"),
                "--single-transaction",
                "--skip-comments",
                "--skip-add-drop-table",
                name,
            ],
            env=env,
        )
        output.write_bytes(
            b"-- Fresh synthetic demo installation only. Never import over an existing business database.\n"
            + result
        )
        print("Synthetic install SQL exported privately to", output)
    print(
        "PASS: demo fixture repeats without duplicates; 10 cars, 8 users, correct roles/profiles, 7 credited photos copied intact"
    )
finally:
    if created:
        sql("DROP DATABASE `" + name + "`;")
