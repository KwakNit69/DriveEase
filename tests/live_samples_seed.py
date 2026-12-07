from pathlib import Path
import subprocess, uuid, os, json

name = "driveease_test_samples_" + uuid.uuid4().hex[:12]
mysql = ["C:/xampp/mysql/bin/mysql.exe", "-h", "127.0.0.1", "-u", "root", "-N", "-B"]
env = os.environ.copy()
env["DRIVEEASE_DB_NAME"] = name
created = False


def sql(s, db=True):
    return (
        subprocess.check_output(
            mysql + ([name] if db else []), input=s.encode(), env=env
        )
        .decode()
        .strip()
    )


try:
    sql("CREATE DATABASE `" + name + "`", False)
    created = True
    sql(
        Path("database/schema.sql").read_text()
        + "\n"
        + Path("database/roles.sql").read_text()
    )
    subprocess.check_output(
        ["C:/xampp/php/php.exe", "tests/http_fixture.php", "seed"], env=env
    )
    before = sql("SELECT COUNT(*) FROM users")
    for i in range(2):
        sql(
            Path(
                "backend/storage/backups/deployment/infinity-sample-vehicles.sql"
            ).read_text()
        )
        sql(
            Path(
                "backend/storage/backups/deployment/infinity-sample-accounts.sql"
            ).read_text()
        )
        assert (
            sql("SELECT COUNT(*) FROM vehicles WHERE plate_number LIKE 'SAMPLE-%'")
            == "10"
        )
        assert (
            sql(
                "SELECT COUNT(*) FROM users WHERE email LIKE 'sample.%@driveease.example'"
            )
            == "7"
        )
        assert (
            sql(
                "SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id=u.role_id WHERE email LIKE 'sample.%@driveease.example' AND role_name='Staff'"
            )
            == "2"
        )
        assert (
            sql(
                "SELECT COUNT(*) FROM customers c JOIN users u ON u.user_id=c.user_id WHERE email LIKE 'sample.%@driveease.example'"
            )
            == "5"
        )
        assert (
            sql(
                "SELECT COUNT(*) FROM vehicle_images i JOIN vehicles v ON v.vehicle_id=i.vehicle_id WHERE plate_number LIKE 'SAMPLE-%'"
            )
            == "10"
        )
    assert sql("SELECT COUNT(*) FROM users") == str(int(before) + 7)
    subprocess.run(
        [
            "C:/xampp/php/php.exe",
            "-r",
            "require 'backend/includes/connection.php';$p=de_db();foreach(json_decode(file_get_contents('backend/storage/backups/deployment/sample-accounts-20261031.json'),true) as $a){$q=$p->prepare('SELECT password FROM users WHERE email=?');$q->execute([$a['email']]);if(!password_verify($a['password'],$q->fetchColumn()))exit(1);}echo 'Seven unique credentials verified.\\n';",
        ],
        env=env,
        check=True,
    )
    print(
        "PASS: two imports keep exactly 10 sample cars/photos, 5 customers and 2 staff; existing fixtures unchanged"
    )
finally:
    if created:
        sql("DROP DATABASE `" + name + "`", False)
