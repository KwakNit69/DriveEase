"""Real multipart/photo-gallery integration in a disposable database and storage."""

from pathlib import Path
import base64, http.cookiejar, json, os, socket, subprocess, time, urllib.request, urllib.error, uuid, shutil

root = Path(__file__).resolve().parents[1]
tag = uuid.uuid4().hex[:12]
db = "driveease_test_ocr_" + tag
runtime = root / "tests/.runtime" / ("ocr-access-" + tag)
runtime.mkdir(parents=True)
env = os.environ.copy()
env.update(
    DRIVEEASE_DB_NAME=db,
    DRIVEEASE_VEHICLE_STORAGE_ROOT=str(runtime / "vehicles"),
    DRIVEEASE_STORAGE_ROOT=str(runtime / "private"),
)
mysql = ["C:/xampp/mysql/bin/mysql.exe", "-h", "127.0.0.1", "-u", "root", "-N", "-B"]
php = "C:/xampp/php/php.exe"


def sql(s):
    return (
        subprocess.check_output(mysql + [db], input=s.encode(), env=env)
        .decode()
        .strip()
    )


subprocess.run(mysql, input=("CREATE DATABASE `" + db + "`").encode(), check=True)
server = None
try:
    sql(
        (root / "database/schema.sql").read_text()
        + "\n"
        + (root / "database/roles.sql").read_text()
    )
    seed = json.loads(
        subprocess.check_output(
            [php, str(root / "tests/http_fixture.php"), "seed"], env=env
        )
    )
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    log = (runtime / "server.log").open("w")
    server = subprocess.Popen(
        [
            php,
            "-d",
            f"session.save_path={runtime}",
            "-S",
            f"127.0.0.1:{port}",
            str(root / "tests/router.php"),
        ],
        env=env,
        stdout=log,
        stderr=log,
    )
    base = f"http://127.0.0.1:{port}/DriveEase/backend/api/"
    jar = http.cookiejar.CookieJar()
    client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))

    def call(path, data=None, fields=None, files=(), expected=200):
        body = None
        headers = {}
        if data is not None:
            body = json.dumps(data).encode()
            headers["Content-Type"] = "application/json"
        if fields is not None:
            boundary = "photo" + uuid.uuid4().hex
            parts = []
            for k, v in fields.items():
                parts.append(
                    f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
                )
            for k, content in files:
                parts.extend(
                    [
                        f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"; filename="view.png"\r\nContent-Type: image/png\r\n\r\n'.encode(),
                        content,
                        b"\r\n",
                    ]
                )
            parts.append(f"--{boundary}--\r\n".encode())
            body = b"".join(parts)
            headers["Content-Type"] = "multipart/form-data; boundary=" + boundary
        try:
            r = client.open(
                urllib.request.Request(base + path, body, headers), timeout=10
            )
        except urllib.error.HTTPError as e:
            r = e
        raw = r.read()
        assert r.code == expected, (path, r.code, raw[:300])
        return json.loads(raw)

    for _ in range(50):
        try:
            call("health.php")
            break
        except OSError:
            time.sleep(0.1)

    png = base64.b64decode(
        "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jZQAAAABJRU5ErkJggg=="
    )

    def customer(n):
        email = f"ocr-{n}-{tag}@example.invalid"
        password = "OCR-test-only-123!"
        call(
            "auth/register.php",
            {
                "first_name": "OCR",
                "last_name": "Fixture",
                "email": email,
                "password": password,
                "confirm_password": password,
            },
        )
        call("auth/login.php", {"email": email, "password": password})
        return call("documents.php")["csrf_token"]

    token = customer(1)
    doc = call(
        "documents.php",
        fields={
            "action": "upload",
            "document_type": "Driver License",
            "csrf_token": token,
        },
        files=[("document", png)],
        expected=201,
    )["id"]
    before = sql('SELECT CONCAT(COUNT(*),SUM(status="Approved")) FROM documents')
    payload = {
        "action": "ocr",
        "engine": "browser",
        "document_id": doc,
        "csrf_token": token,
    }
    result = call("documents.php?action=ocr", fields=payload)
    assert result == {
        "engine": "browser",
        "document_id": doc,
        "file_url": "/DriveEase/backend/api/documents.php?action=file&id=" + str(doc),
    }
    call(
        "documents.php?action=ocr",
        fields=dict(payload, csrf_token="wrong"),
        expected=403,
    )
    other = customer(2)
    call(
        "documents.php?action=ocr", fields=dict(payload, csrf_token=other), expected=404
    )
    call(
        "auth/login.php",
        {"email": seed["administrator"]["email"], "password": seed["password"]},
    )
    admin = call("documents.php")["csrf_token"]
    call("documents.php?action=ocr", fields=dict(payload, csrf_token=admin))
    assert (
        sql('SELECT CONCAT(COUNT(*),SUM(status="Approved")) FROM documents') == before
    )
    assert (
        sql("SELECT COUNT(*) FROM customers WHERE driver_license_no IS NOT NULL") == "0"
    )
    print(
        "PASS: browser OCR preflight ownership, staff access, CSRF, private URL only, no automatic approval/profile changes"
    )

finally:
    if server:
        server.terminate()
        server.wait(timeout=10)
        log.close()
    subprocess.run(mysql, input=("DROP DATABASE `" + db + "`").encode(), check=True)
    shutil.rmtree(runtime)
