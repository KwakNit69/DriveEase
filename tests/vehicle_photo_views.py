"""Real multipart/photo-gallery integration in a disposable database and storage."""

from pathlib import Path
import base64, http.cookiejar, json, os, socket, subprocess, time, urllib.request, urllib.error, uuid, shutil

root = Path(__file__).resolve().parents[1]
tag = uuid.uuid4().hex[:12]
db = "driveease_test_photos_" + tag
runtime = root / "tests/.runtime" / ("photos-" + tag)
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
    call(
        "auth/login.php",
        {"email": seed["administrator"]["email"], "password": seed["password"]},
    )
    config = call("vehicle-manage.php")
    fields = {
        "csrf_token": config["csrf_token"],
        "category_id": config["categories"][0]["category_id"],
        "plate_number": "PHOTO-" + tag,
        "vehicle_name": "Photo view test",
        "daily_rate": "1800",
        "status": "Available",
    }
    png = base64.b64decode(
        "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jZQAAAABJRU5ErkJggg=="
    )
    files = [("photo_" + v, png) for v in ["front", "side", "interior"]]
    result = call("vehicle-manage.php", fields=fields, files=files)
    vid = result["vehicle_id"]
    photos = call("vehicle-images.php?vehicle_id=" + str(vid))
    assert len(photos["images"]) == 3
    assert sorted(p["photo_view"] for p in photos["images"]) == [
        "Front",
        "Interior",
        "Side",
    ]
    cover = next(p for p in photos["images"] if p["is_primary"])
    assert cover["photo_view"] == "Front"
    catalog = call("workspace.php?type=vehicles")["items"]
    car = next(v for v in catalog if v["vehicle_id"] == vid)
    assert len(car["photos"]) == 3 and car["image_path"] == cover["image_path"]
    count = sql("SELECT COUNT(*) FROM vehicles")
    bad = dict(fields, plate_number="BAD-" + tag)
    call(
        "vehicle-manage.php",
        fields=bad,
        files=[("photo_front", png), ("photo_side", b"not an image")],
        expected=422,
    )
    assert (
        sql("SELECT COUNT(*) FROM vehicles") == count
        and len(list((runtime / "vehicles").glob("*"))) == 3
    )
    call(
        "vehicle-images.php",
        fields={"vehicle_id": vid, "csrf_token": "bad"},
        files=files,
        expected=403,
    )
    call(
        "vehicle-images.php",
        fields={"vehicle_id": vid, "csrf_token": photos["csrf_token"]},
        files=[("photo_side", png)],
        expected=201,
    )
    assert sql(f"SELECT COUNT(*) FROM vehicle_images WHERE vehicle_id={vid}") == "4"
    car = next(
        v
        for v in call("workspace.php?type=vehicles")["items"]
        if v["vehicle_id"] == vid
    )
    assert len(car["photos"]) == 3 and car["image_path"] == cover["image_path"]
    call(
        "vehicle-manage.php",
        dict(fields, plate_number="JSON-" + tag, csrf_token=config["csrf_token"]),
    )
    print(
        "PASS: atomic three-view vehicle creation, front cover, gallery latest views, invalid batch rollback, CSRF, replacement history and JSON compatibility"
    )
finally:
    if server:
        server.terminate()
        server.wait(timeout=10)
        log.close()
    subprocess.run(mysql, input=("DROP DATABASE `" + db + "`").encode(), check=True)
    shutil.rmtree(runtime)
