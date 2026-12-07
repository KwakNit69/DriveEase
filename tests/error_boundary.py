"""Verify safe API responses using an isolated loopback PHP server; no DB needed."""

from pathlib import Path
import json, os, socket, subprocess, time, urllib.request, urllib.error

root = Path(__file__).resolve().parents[1]
with socket.socket() as s:
    s.bind(("127.0.0.1", 0))
    port = s.getsockname()[1]
php = os.environ.get("DRIVEEASE_PHP", "C:/xampp/php/php.exe")
server = subprocess.Popen(
    [php, "-S", f"127.0.0.1:{port}", str(root / "tests/error_boundary.php")],
    stdout=subprocess.DEVNULL,
    stderr=subprocess.DEVNULL,
)
try:
    for attempt in range(40):
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                break
        except OSError:
            time.sleep(0.05)
    for kind in ["exception", "fatal"]:
        try:
            urllib.request.urlopen(f"http://127.0.0.1:{port}/?kind={kind}", timeout=3)
        except urllib.error.HTTPError as error:
            assert error.code == 500
            raw = error.read().decode()
            data = json.loads(raw)
            assert data["code"] == "internal_error"
            assert len(data["request_id"]) == 16
            assert error.headers["X-Request-ID"] == data["request_id"]
            assert "Private" not in raw and "Partial" not in raw
            print(f"PASS: {kind} returns safe JSON and matching request reference")
        else:
            raise AssertionError("Expected HTTP 500")
finally:
    server.terminate()
    server.wait(timeout=5)
