"""Real Fetch-compatible HTTP paths, private uploads and session cookies; isolated DB only.
Run with DRIVEEASE_DB_NAME=driveease_test_* after importing the migrated empty schema.
Only synthetic test accounts/files are created. No real rental records are touched.
"""

from pathlib import Path
import base64, datetime as dt, http.cookiejar, json, os, socket, subprocess, time, urllib.request, urllib.error, uuid

ROOT = Path(__file__).resolve().parents[1]
assert os.environ.get("DRIVEEASE_DB_NAME", "").startswith("driveease_test_"), (
    "Isolated database required"
)
RUNTIME = ROOT / "tests/.runtime"
RUNTIME.mkdir(exist_ok=True)
os.environ["DRIVEEASE_STORAGE_ROOT"] = str(RUNTIME / "http-storage")
PHP = os.environ.get("DRIVEEASE_PHP", "C:/xampp/php/php.exe")


def fixture(*args):
    return subprocess.check_output(
        [PHP, str(ROOT / "tests/http_fixture.php"), *map(str, args)],
        env=os.environ,
        text=True,
    )


seed = json.loads(fixture("seed"))
with socket.socket() as sock:
    sock.bind(("127.0.0.1", 0))
    port = sock.getsockname()[1]
BASE = f"http://127.0.0.1:{port}/DriveEase/backend/api/"
log = (RUNTIME / "http-server.log").open("w")
server = subprocess.Popen(
    [
        PHP,
        "-d",
        f"session.save_path={RUNTIME}",
        "-S",
        f"127.0.0.1:{port}",
        str(ROOT / "tests/router.php"),
    ],
    cwd=ROOT,
    env=os.environ,
    stdout=log,
    stderr=log,
)
checks = 0


class Client:
    def __init__(self):
        self.cookies = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.cookies)
        )

    def call(self, path, data=None, fields=None, file=None, expected=200):
        global checks
        headers = {}
        body = None
        if data is not None:
            body = json.dumps(data).encode()
            headers["Content-Type"] = "application/json"
        if fields is not None:
            boundary = "test" + uuid.uuid4().hex
            parts = []
            for key, value in fields.items():
                parts.append(
                    f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode()
                )
            if file:
                key, name, content = file
                parts.extend(
                    [
                        f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"; filename="{name}"\r\nContent-Type: image/png\r\n\r\n'.encode(),
                        content,
                        b"\r\n",
                    ]
                )
            parts.append(f"--{boundary}--\r\n".encode())
            body = b"".join(parts)
            headers["Content-Type"] = "multipart/form-data; boundary=" + boundary
        request = urllib.request.Request(BASE + path, body, headers)
        try:
            response = self.opener.open(request, timeout=10)
        except urllib.error.HTTPError as e:
            response = e
        raw = response.read()
        assert response.code == expected, (
            path,
            response.code,
            expected,
            raw.decode(errors="replace"),
        )
        checks += 1
        print("PASS:", path, expected)
        if path.startswith("documents.php?action=file"):
            return raw
        return json.loads(raw)


try:
    for _ in range(50):
        try:
            urllib.request.urlopen(BASE + "health.php", timeout=1)
            break
        except OSError:
            time.sleep(0.1)
    admin, staff, customer, anonymous = Client(), Client(), Client(), Client()
    for client, role in [(admin, "administrator"), (staff, "staff")]:
        client.call(
            "auth/login.php",
            {"email": seed[role]["email"], "password": seed["password"]},
        )
    email = "customer-" + uuid.uuid4().hex + "@example.invalid"
    password = "Workflow-password-987!"
    registration = {
        "first_name": "HTTP",
        "last_name": "Customer",
        "email": email,
        "password": password,
        "confirm_password": password,
    }
    customer.call("auth/register.php", registration)
    customer.call("auth/register.php", registration, expected=409)
    customer.call("auth/login.php", {"email": email, "password": password})
    session = customer.call("session.php")
    csrf = session["csrf_token"]
    customer.call("accounts.php", expected=403)
    anonymous.call("workspace.php", expected=401)
    customer.call("vehicles.php", expected=403)
    profile = customer.call("profile.php")
    identity = {
        "first_name": "HTTP",
        "last_name": "Customer",
        "phone": "",
        "address": "Test-only address",
        "date_of_birth": "1990-01-01",
        "driver_license_no": "HTTP-FIXTURE",
        "license_expiry": "2099-12-31",
        "emergency_contact": "Test contact",
        "csrf_token": profile["csrf_token"],
    }
    customer.call("profile.php", identity)
    docs = customer.call("documents.php")
    png = base64.b64decode(
        "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jZQAAAABJRU5ErkJggg=="
    )
    doc = customer.call(
        "documents.php",
        fields={
            "action": "upload",
            "document_type": "Driver License",
            "csrf_token": docs["csrf_token"],
        },
        file=("document", "test-only.png", png),
        expected=201,
    )
    customer.call("vehicles.php")
    now = dt.datetime.now(dt.timezone(dt.timedelta(hours=8))).replace(tzinfo=None)
    maintenance_token = staff.call("maintenance.php?action=csrf")["csrf_token"]
    maintenance = {
        "vehicle_id": seed["vehicle_id"],
        "service_type": "Synthetic duplicate check",
        "schedule_date": (now + dt.timedelta(days=20)).strftime("%Y-%m-%d"),
        "status": "Pending",
        "cost": "0.00",
        "csrf_token": maintenance_token,
    }
    saved_maintenance = staff.call("maintenance.php", maintenance)
    staff.call("maintenance.php", maintenance, expected=422)
    staff.call(
        "maintenance.php",
        dict(
            maintenance,
            maintenance_id=saved_maintenance["maintenance_id"],
            description="Edit existing hold",
        ),
    )
    staff.call(
        "maintenance.php",
        dict(
            maintenance,
            maintenance_id=saved_maintenance["maintenance_id"],
            status="Cancelled",
        ),
    )
    booking = {
        "vehicle_id": seed["vehicle_id"],
        "pickup_date": (now + dt.timedelta(hours=2)).strftime("%Y-%m-%dT%H:%M"),
        "dropoff_date": (now + dt.timedelta(hours=26)).strftime("%Y-%m-%dT%H:%M"),
        "pickup_location": "Test counter",
        "dropoff_location": "Test counter",
        "request_key": str(uuid.uuid4()),
    }
    query = urllib.parse.urlencode(booking)
    customer.call("booking-quote.php?" + query, expected=403)
    review = staff.call("documents.php")
    document = next(x for x in review["items"] if x["document_id"] == doc["id"])
    staff.call(
        "documents.php",
        fields={
            "action": "review",
            "document_id": doc["id"],
            "status": "Approved",
            "csrf_token": review["csrf_token"],
            "review_fingerprint": document["review_fingerprint"],
        },
    )
    assert customer.call("documents.php?action=file&id=" + str(doc["id"])) == png
    quote = customer.call("booking-quote.php?" + query)
    booking["expected_rate"] = quote["daily_rate"]
    booking["expected_policy"] = quote["policy_hash"]
    customer.call("reservations.php", booking, expected=403)
    booking["csrf_token"] = csrf
    rid = customer.call("reservations.php", booking)["reservation_id"]
    assert customer.call("reservations.php", booking)["reservation_id"] == rid
    transitions = staff.call("reservation-status.php")
    token = transitions["csrf_token"]

    def stage(status, expected=200):
        return staff.call(
            "reservation-status.php",
            {"reservation_id": rid, "status": status, "csrf_token": token},
            expected=expected,
        )

    stage("Completed", 422)
    stage("Confirmed")
    tools = customer.call("rental-tools.php?reservation_id=" + str(rid))
    tools_token = tools["csrf_token"]
    extension_end = (now + dt.timedelta(hours=50)).strftime("%Y-%m-%dT%H:%M")
    extension_quote = customer.call(
        "rental-tools.php?reservation_id="
        + str(rid)
        + "&requested_dropoff="
        + urllib.parse.quote(extension_end)
    )
    extension = {
        "reservation_id": rid,
        "action": "extension_request",
        "requested_dropoff": extension_end,
        "expected_total": extension_quote["extension_total"],
        "csrf_token": tools_token,
    }
    customer.call("rental-tools.php", extension)
    customer.call("rental-tools.php", extension, expected=422)
    staff_tools = staff.call("rental-tools.php?reservation_id=" + str(rid))
    staff_tools_token = staff_tools["csrf_token"]
    eid = staff_tools["extensions"][0]["extension_id"]
    customer.call(
        "rental-tools.php",
        {
            "reservation_id": rid,
            "action": "extension_approve",
            "extension_id": eid,
            "csrf_token": tools_token,
        },
        expected=422,
    )
    staff.call(
        "rental-tools.php",
        {
            "reservation_id": rid,
            "action": "extension_reject",
            "extension_id": eid,
            "note": "Synthetic review rejection",
            "csrf_token": staff_tools_token,
        },
    )
    deposit = {
        "reservation_id": rid,
        "action": "deposit_collect",
        "amount": "500.25",
        "reference": "HTTP-COUNTER-RECEIPT",
        "request_key": str(uuid.uuid4()),
        "csrf_token": staff_tools_token,
    }
    staff.call("rental-tools.php", deposit)
    staff.call("rental-tools.php", deposit)
    assert (
        customer.call("rental-tools.php?reservation_id=" + str(rid))["deposit"]["held"]
        == "500.25"
    )
    staff.call("owner-queue.php")
    customer.call("owner-queue.php", expected=403)

    staff.call(
        "reservation-status.php",
        {
            "reservation_id": rid,
            "action": "checkin",
            "customer_present": True,
            "agreement_reference": "HTTP-SIGNED-AGREEMENT",
            "csrf_token": token,
        },
    )
    fixture("advance", rid)
    stage("Active", 422)
    payments = staff.call("payment-manage.php")
    payment = {
        "reservation_id": rid,
        "payment_method": "Cash",
        "amount": "1000.00",
        "status": "Paid",
        "request_key": str(uuid.uuid4()),
        "csrf_token": payments["csrf_token"],
    }
    pid = staff.call("payment-manage.php", payment, expected=201)["payment_id"]
    assert staff.call("payment-manage.php", payment, expected=201)["payment_id"] == pid
    receipt = customer.call("receipt.php?payment_id=" + str(pid))
    assert (
        receipt["payment"]["reference_no"] and receipt["payment"]["amount"] == "1000.00"
    )
    inspection = staff.call("rental-inspections.php?reservation_id=" + str(rid))
    fields = {
        "reservation_id": rid,
        "inspection_type": "Checkout",
        "mileage_km": "100",
        "fuel_level": "Full",
        "condition_rating": "Good",
        "has_damage": "0",
        "csrf_token": inspection["csrf_token"],
    }
    staff.call(
        "rental-inspections.php",
        fields=fields,
        file=("photo", "checkout-test.png", png),
        expected=201,
    )
    stage("Active")
    stage("Completed", 422)
    stage("Returned")
    stage("Completed", 422)
    fields.update(inspection_type="Return", mileage_km="150")
    staff.call(
        "rental-inspections.php",
        fields=fields,
        file=("photo", "return-test.png", png),
        expected=201,
    )
    assessment = staff.call("return-assessment.php?reservation_id=" + str(rid))
    staff.call(
        "return-assessment.php",
        {
            "reservation_id": rid,
            "action": "propose",
            "mileage_amount": "0.00",
            "fuel_amount": "0.00",
            "damage_amount": "50.25",
            "notes": "Synthetic documented return charge",
            "csrf_token": assessment["csrf_token"],
        },
    )
    assessment = admin.call("return-assessment.php?reservation_id=" + str(rid))
    admin.call(
        "return-assessment.php",
        {
            "reservation_id": rid,
            "action": "approve",
            "csrf_token": assessment["csrf_token"],
        },
    )
    admin_tools = admin.call("rental-tools.php?reservation_id=" + str(rid))
    deduction = {
        "reservation_id": rid,
        "action": "deposit_apply",
        "amount": "50.25",
        "reference": "HTTP-APPROVED-ASSESSMENT",
        "reason": "Synthetic approved return charge",
        "request_key": str(uuid.uuid4()),
        "csrf_token": staff_tools_token,
    }
    staff.call("rental-tools.php", deduction, expected=422)
    deduction["csrf_token"] = admin_tools["csrf_token"]
    admin.call("rental-tools.php", dict(deduction, amount="50.26"), expected=422)
    admin.call("rental-tools.php", deduction)
    admin.call("rental-tools.php", deduction)
    summary = customer.call("billing.php?reservation_id=" + str(rid))["summary"]
    assert (
        summary["deposit_applied"] == "50.25"
        and summary["gross_paid"] == "1000.00"
        and summary["balance"] == "0.00"
    )
    stage("Completed", 422)
    staff.call(
        "rental-tools.php",
        {
            "reservation_id": rid,
            "action": "deposit_refund",
            "amount": "450.00",
            "reference": "HTTP-EXTERNAL-REFUND",
            "request_key": str(uuid.uuid4()),
            "csrf_token": staff_tools_token,
        },
    )
    stage("Completed")
    bill = customer.call("billing.php?reservation_id=" + str(rid))
    assert bill["summary"]["balance"] == "0.00"
    history = customer.call("reservation-details.php?id=" + str(rid))
    assert len(history["status_history"]) == 6
    notices = customer.call("notifications.php")
    assert any(x["title"] == "Reservation Completed" for x in notices["items"])
    identity["driver_license_no"] = "CHANGED-HTTP"
    customer.call("profile.php", identity)
    assert (
        next(
            x
            for x in customer.call("documents.php")["items"]
            if x["document_id"] == doc["id"]
        )["status"]
        == "Pending"
    )
    customer.call(
        "profile.php",
        identity
        | {
            "new_password": "Changed-password-987!",
            "confirm_password": "Changed-password-987!",
        },
        expected=422,
    )
    outsider = Client()
    outside_email = "outsider-" + uuid.uuid4().hex + "@example.invalid"
    outsider.call("auth/register.php", registration | {"email": outside_email})
    outsider.call("auth/login.php", {"email": outside_email, "password": password})
    for path in [
        "rental-tools.php?reservation_id=" + str(rid),
        "billing.php?reservation_id=" + str(rid),
        "reservation-details.php?id=" + str(rid),
        "rental-inspections.php?reservation_id=" + str(rid),
        "return-assessment.php?reservation_id=" + str(rid),
        "receipt.php?payment_id=" + str(pid),
        "documents.php?action=file&id=" + str(doc["id"]),
    ]:
        outsider.call(path, expected=404 if path.startswith("documents.php") else 403)
    stale = staff.call("documents.php")
    old_doc = next(x for x in review["items"] if x["document_id"] == doc["id"])
    staff.call(
        "documents.php",
        fields={
            "action": "review",
            "document_id": doc["id"],
            "status": "Approved",
            "csrf_token": stale["csrf_token"],
            "review_fingerprint": old_doc["review_fingerprint"],
        },
        expected=409,
    )
    current_doc = next(x for x in stale["items"] if x["document_id"] == doc["id"])
    staff.call(
        "documents.php",
        fields={
            "action": "review",
            "document_id": doc["id"],
            "status": "Rejected",
            "csrf_token": stale["csrf_token"],
            "review_fingerprint": current_doc["review_fingerprint"],
        },
        expected=422,
    )
    staff.call(
        "documents.php",
        fields={
            "action": "review",
            "document_id": doc["id"],
            "status": "Approved",
            "csrf_token": stale["csrf_token"],
            "review_fingerprint": current_doc["review_fingerprint"],
        },
    )
    another_session = Client()
    another_session.call("auth/login.php", {"email": email, "password": password})
    customer.call(
        "profile.php",
        identity
        | {
            "current_password": password,
            "new_password": "Changed-password-987!",
            "confirm_password": "Changed-password-987!",
        },
    )
    another_session.call("session.php", expected=401)
    customer.call("session.php")
    # Fresh reservations exercise terminal decisions and their required reasons.
    booking["request_key"] = str(uuid.uuid4())
    cancel_id = customer.call("reservations.php", booking)["reservation_id"]
    details = customer.call("reservation-details.php?id=" + str(cancel_id))
    customer.call(
        "reservation-details.php",
        {
            "action": "cancel",
            "reservation_id": cancel_id,
            "csrf_token": details["csrf_token"],
        },
        expected=422,
    )
    customer.call(
        "reservation-details.php",
        {
            "action": "cancel",
            "reservation_id": cancel_id,
            "csrf_token": details["csrf_token"],
            "reason": "Customer test cancellation",
        },
    )
    details = customer.call("reservation-details.php?id=" + str(cancel_id))
    assert (
        len(details["status_history"]) == 2
        and details["reservation"]["status"] == "Cancelled"
    )
    booking["request_key"] = str(uuid.uuid4())
    reject_id = customer.call("reservations.php", booking)["reservation_id"]
    staff.call(
        "reservation-status.php",
        {"reservation_id": reject_id, "status": "Rejected", "csrf_token": token},
        expected=422,
    )
    staff.call(
        "reservation-status.php",
        {
            "reservation_id": reject_id,
            "status": "Rejected",
            "csrf_token": token,
            "note": "Staff test rejection",
        },
    )
    booking["request_key"] = str(uuid.uuid4())
    noshow_id = customer.call("reservations.php", booking)["reservation_id"]
    staff.call(
        "reservation-status.php",
        {"reservation_id": noshow_id, "status": "Confirmed", "csrf_token": token},
    )
    staff.call(
        "reservation-status.php",
        {
            "reservation_id": noshow_id,
            "status": "No Show",
            "csrf_token": token,
            "note": "Customer did not arrive",
        },
        expected=422,
    )
    fixture("noshow", noshow_id)
    staff.call(
        "reservation-status.php",
        {
            "reservation_id": noshow_id,
            "status": "No Show",
            "csrf_token": token,
            "note": "Customer did not arrive",
        },
    )
    security = staff.call("security.php")
    staff.call(
        "security.php",
        {
            "current_password": seed["password"],
            "new_password": "Staff-new-password-987!",
            "confirm_password": "Staff-new-password-987!",
            "csrf_token": security["csrf_token"],
        },
    )
    staff.call("session.php")
    fixture("suspend", seed["staff"]["user_id"])
    staff.call("session.php", expected=401)
    customer.call("logout.php", {})
    customer.call("session.php", expected=401)
    print(
        f"PASS: {checks} HTTP assertions plus lifecycle/history/billing/notification checks"
    )
finally:
    server.terminate()
    server.wait(timeout=10)
    log.close()
