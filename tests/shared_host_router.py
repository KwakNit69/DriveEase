"""Verify shared-host public router boundaries with no live database access."""

from pathlib import Path
import subprocess, socket, time, urllib.request, urllib.error, json, hashlib

root = Path(__file__).resolve().parents[1]
package = root / "deployment/shared-host-dist"
subprocess.run(
    ["node", str(root / "deployment/prepare-shared-host.mjs")], cwd=root, check=True
)
with socket.socket() as sock:
    sock.bind(("127.0.0.1", 0))
    port = sock.getsockname()[1]
log = (root / "tests/.runtime/shared-router.log").open("w")
server = subprocess.Popen(
    [
        "C:/xampp/php/php.exe",
        "-S",
        f"127.0.0.1:{port}",
        "-t",
        str(package / "public"),
        str(package / "public/index.php"),
    ],
    stdout=log,
    stderr=log,
    cwd=package,
)


def get(path, status):
    try:
        r = urllib.request.urlopen(f"http://127.0.0.1:{port}" + path, timeout=5)
    except urllib.error.HTTPError as error:
        r = error
    body = r.read()
    assert r.status == status, (path, r.status, body[:200])
    assert b"PRIVATE_CONFIGURATION_SENTINEL" not in body
    return r, body


try:
    for _ in range(50):
        try:
            get("/", 503)
            break
        except OSError:
            time.sleep(0.1)
    else:
        raise AssertionError("Test server did not start")
    (package / "runtime.php").write_text(
        "<?php return ['DRIVEEASE_PUBLIC_ORIGIN'=>'http://frontend.example.test','DRIVEEASE_DB_NAME'=>'driveease_test_router','DRIVEEASE_DB_PASSWORD'=>'PRIVATE_CONFIGURATION_SENTINEL'];",
        encoding="utf-8",
    )
    for path in [
        "/runtime.php",
        "/data/photo-credits.json",
        "/database/schema.sql",
        "/backend/includes/connection.php",
        "/backend/cli/migrate.php",
        "/DriveEase/backend/api/../../runtime.php",
        "/DriveEase/frontend/uploads/vehicles/../private/secret.php",
        "/DriveEase/frontend/uploads/vehicles/demo.php",
        "/unknown",
    ]:
        _, body = get(path, 404)
        assert json.loads(body)["message"] == "Not found"
    _, body = get("/DriveEase/backend/api/session.php", 401)
    assert isinstance(json.loads(body), dict)
    for n in range(4, 11):
        name = f"demo-car-{n:03d}.jpg"
        response, body = get("/DriveEase/frontend/uploads/vehicles/" + name, 200)
        assert response.headers.get_content_type() == "image/jpeg"
        assert (
            hashlib.sha256(body).digest()
            == hashlib.sha256(
                (root / "deployment/demo-assets" / name).read_bytes()
            ).digest()
        )
    assert sorted(p.name for p in (package / "public").iterdir()) == [
        ".htaccess",
        "index.php",
    ]
    print(
        "PASS: missing configuration fails safely; private/traversal paths blocked; API routes protected; seven public photos intact; only router files in web root"
    )
finally:
    server.terminate()
    server.wait(timeout=10)
    log.close()
    (package / "runtime.php").unlink(missing_ok=True)
