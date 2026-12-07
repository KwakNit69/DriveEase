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
os.environ["DRIVEEASE_STORAGE_ROOT"] = str(RUNTIME / "system-audit-storage")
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
log = (RUNTIME / "system-audit-http.log").open("w")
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

    def call(
        self,
        path,
        data=None,
        fields=None,
        file=None,
        expected=200,
        request_headers=None,
    ):
        global checks
        headers = (
            {"Origin": os.environ["DRIVEEASE_PUBLIC_ORIGIN"]}
            if os.environ.get("DRIVEEASE_PUBLIC_ORIGIN")
            else {}
        )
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
        headers.update(request_headers or {})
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
    throttle_email = "audit-throttle-" + uuid.uuid4().hex + "@example.invalid"
    for attempt in range(5):
        anonymous.call(
            "auth/login.php",
            {"email": throttle_email, "password": "Wrong-audit-password"},
            expected=401,
        )
    anonymous.call(
        "auth/login.php",
        {"email": throttle_email, "password": "Wrong-audit-password"},
        expected=429,
    )
    # Every active API must reject anonymous access (except health and auth forms).
    for path in sorted((ROOT / "backend/api").glob("*.php")):
        anonymous.call(
            path.name,
            expected=200
            if path.name == "health.php"
            else (405 if path.name == "logout.php" else 401),
        )
    for path in ["settings.php", "accounts.php", "reports.php", "audit-events.php"]:
        staff.call(path, expected=403)
    for module in [
        "summary",
        "operations",
        "reservations",
        "vehicles",
        "customers",
        "payments",
    ]:
        admin.call("workspace.php?type=" + module)
    admin.call("maintenance.php")
    staff.call("operational-insights.php?type=fleet")
    for report in [
        "overview",
        "revenue",
        "reservations",
        "fleet",
        "maintenance",
        "customers",
    ]:
        admin.call("reports.php?report=" + report + "&from=2026-01-01&to=2026-12-31")
    admin.call("reports.php?report=unknown", expected=422)
    admin.call("reports.php?from=2026-02-30", expected=422)
    admin.call("audit-events.php")
    admin.call("audit-events.php?limit=0", expected=422)
    for year in ["2026", "2025", "2024", "2023", "2022"]:
        admin.call("dashboard-analytics.php?year=" + year)
    settings = admin.call("settings.php")
    posted = settings["settings"] | {
        "company_name": "Audit rental company",
        "security_deposit": "0.00",
        "included_mileage": "100 km/day, audit fixture",
        "fuel_policy": "Return full, audit fixture",
        "cancellation_policy": "Contact counter, audit fixture",
    }
    admin.call(
        "settings.php", {"csrf_token": settings["csrf_token"], "settings": posted}
    )
    assert (
        admin.call("settings.php")["settings"]["company_name"] == "Audit rental company"
    )
    admin.call(
        "settings.php",
        {"csrf_token": settings["csrf_token"], "settings": posted},
        expected=403,
        request_headers={"Origin": "http://untrusted.example.invalid"},
    )
    admin.call("settings.php", "invalid-object", expected=400)
    admin.call(
        "settings.php", {"csrf_token": "invalid", "settings": posted}, expected=403
    )
    admin.call(
        "settings.php",
        {
            "csrf_token": settings["csrf_token"],
            "settings": posted | {"security_deposit": "-1"},
        },
        expected=422,
    )
    admin.call(
        "settings.php",
        {"csrf_token": settings["csrf_token"], "settings": settings["settings"]},
    )
    accounts = admin.call("accounts.php")
    roles = {x["role_name"]: x["role_id"] for x in accounts["roles"]}
    staff_account = {
        "csrf_token": accounts["csrf_token"],
        "role_id": roles["Staff"],
        "first_name": "Account",
        "last_name": "Fixture",
        "email": "account-" + uuid.uuid4().hex + "@example.invalid",
        "phone": "09170000000",
        "status": "Active",
        "password": "Account-only-password-987!",
        "employee_id": "AUDIT-" + uuid.uuid4().hex[:8],
        "position": "Counter",
        "department": "Operations",
    }
    new_staff = admin.call("accounts.php", staff_account)["user_id"]
    admin.call("accounts.php", staff_account, expected=409)
    admin.call(
        "accounts.php",
        staff_account | {"user_id": new_staff, "password": "", "status": "Inactive"},
    )
    suspended = Client()
    suspended.call(
        "auth/login.php",
        {"email": staff_account["email"], "password": staff_account["password"]},
        expected=401,
    )
    # Create a second car, edit pricing/details, reject duplicate plate and upload image.
    fleet = staff.call("vehicle-manage.php")
    category = fleet["categories"][0]["category_id"]
    vehicle = {
        "csrf_token": fleet["csrf_token"],
        "category_id": category,
        "plate_number": "AUDIT-" + uuid.uuid4().hex[:8],
        "vehicle_name": "Audit second car",
        "brand": "Synthetic",
        "model": "Test",
        "year": 2026,
        "seats": 5,
        "daily_rate": "1250.25",
        "transmission": "Automatic",
        "fuel_type": "Gasoline",
        "status": "Available",
        "description": "Synthetic audit vehicle",
    }
    saved = staff.call("vehicle-manage.php", vehicle)
    vid = saved["vehicle_id"]
    staff.call("vehicle-manage.php", vehicle, expected=409)
    staff.call(
        "vehicle-manage.php",
        vehicle | {"vehicle_id": vid, "description": "Updated via real API"},
    )
    image = staff.call("vehicle-images.php?vehicle_id=" + str(vid))
    png = (ROOT / "tests/.runtime/audit-document.png").read_bytes()
    staff.call(
        "vehicle-images.php",
        fields={"vehicle_id": vid, "csrf_token": image["csrf_token"]},
        file=("vehicle_image", "audit-photo.png", png),
        expected=201,
    )
    assert len(staff.call("vehicle-images.php?vehicle_id=" + str(vid))["images"]) == 1
    staff.call(
        "vehicle-images.php",
        fields={"vehicle_id": vid, "csrf_token": image["csrf_token"]},
        file=("vehicle_image", "invalid.png", b"not an image"),
        expected=422,
    )
    # Maintenance range save/update/cancel and invalid completion.
    mt = staff.call("maintenance.php?action=csrf")["csrf_token"]
    day = (dt.datetime.now() + dt.timedelta(days=10)).date().isoformat()
    end = (dt.datetime.now() + dt.timedelta(days=12)).date().isoformat()
    service = {
        "vehicle_id": vid,
        "service_type": "Audit service",
        "schedule_date": day,
        "planned_end_date": end,
        "status": "Pending",
        "cost": "100.25",
        "csrf_token": mt,
    }
    mid = staff.call("maintenance.php", service)["maintenance_id"]
    staff.call("maintenance.php", service, expected=422)
    staff.call(
        "maintenance.php",
        service | {"schedule_date": end, "planned_end_date": day},
        expected=422,
    )
    staff.call(
        "maintenance.php",
        service | {"maintenance_id": mid, "status": "Completed", "completed_date": end},
        expected=422,
    )
    staff.call(
        "maintenance.php", service | {"maintenance_id": mid, "status": "Cancelled"}
    )
    today = dt.datetime.now().date().isoformat()
    active_service = service | {
        "schedule_date": today,
        "planned_end_date": today,
        "status": "In Progress",
    }
    active_mid = staff.call("maintenance.php", active_service)["maintenance_id"]
    staff.call("vehicle-manage.php", vehicle | {"vehicle_id": vid}, expected=422)
    staff.call(
        "maintenance.php",
        active_service
        | {
            "maintenance_id": active_mid,
            "status": "Completed",
            "completed_date": today,
        },
    )
    staff.call(
        "vehicle-manage.php", vehicle | {"vehicle_id": vid, "status": "Unavailable"}
    )
    staff.call(
        "vehicle-manage.php",
        vehicle | {"vehicle_id": vid, "status": "Available"},
        expected=422,
    )
    clearance = vehicle | {
        "vehicle_id": vid,
        "status": "Available",
        "clearance_maintenance_id": active_mid,
        "clearance_note": "Reviewed completed synthetic repair; roadworthy fixture",
        "clearance_confirmed": True,
        "csrf_token": admin.call("vehicle-manage.php")["csrf_token"],
    }
    admin.call(
        "vehicle-manage.php", clearance | {"clearance_confirmed": False}, expected=422
    )
    admin.call("vehicle-manage.php", clearance)
    assert (
        next(
            x
            for x in staff.call("vehicle-manage.php")["items"]
            if x["vehicle_id"] == vid
        )["status"]
        == "Available"
    )
    # Administrator customer create/edit through accounts + customer management.
    caccount = staff_account | {
        "role_id": roles["Customer"],
        "email": "managed-" + uuid.uuid4().hex + "@example.invalid",
    }
    cuid = admin.call("accounts.php", caccount)["user_id"]
    clients = admin.call("workspace.php?type=customers")["items"]
    cid = next(x["customer_id"] for x in clients if x["email"] == caccount["email"])
    details = admin.call("customer-management.php?customer_id=" + str(cid))
    profile = details["customer"]
    patch = profile | {
        "csrf_token": details["csrf_token"],
        "customer_id": cid,
        "address": "Audit address",
        "date_of_birth": "1990-01-01",
        "driver_license_no": "AUDIT-MANAGED",
        "license_expiry": "2028-01-01",
        "emergency_contact": "Synthetic contact",
        "customer_status": "Active",
        "user_status": "Active",
    }
    admin.call("customer-management.php", patch)
    staff.call("customer-management.php", patch, expected=403)
    staff.call("operational-insights.php?type=customer&customer_id=" + str(cid))
    customer.call(
        "auth/login.php", {"email": caccount["email"], "password": caccount["password"]}
    )
    for path in [
        "accounts.php",
        "settings.php",
        "reports.php",
        "audit-events.php",
        "maintenance.php",
        "refunds.php",
        "owner-queue.php",
        "vehicle-manage.php",
        "vehicle-images.php?vehicle_id=" + str(vid),
        "operational-insights.php?type=fleet",
    ]:
        customer.call(path, expected=403)
    # Replacement offer rejection, re-offer and acceptance at current agreed rate.
    profile = customer.call("profile.php")
    document = customer.call("documents.php")
    uploaded = customer.call(
        "documents.php",
        fields={
            "action": "upload",
            "document_type": "Driver License",
            "csrf_token": document["csrf_token"],
        },
        file=("document", "synthetic-managed-license.png", png),
        expected=201,
    )
    review = staff.call("documents.php")
    item = next(x for x in review["items"] if x["document_id"] == uploaded["id"])
    staff.call(
        "documents.php",
        fields={
            "action": "review",
            "document_id": uploaded["id"],
            "status": "Approved",
            "review_fingerprint": item["review_fingerprint"],
            "csrf_token": review["csrf_token"],
        },
    )
    session = customer.call("session.php")
    pick = (dt.datetime.now() + dt.timedelta(days=2)).strftime("%Y-%m-%dT%H:%M")
    drop = (dt.datetime.now() + dt.timedelta(days=3)).strftime("%Y-%m-%dT%H:%M")
    query = urllib.parse.urlencode(
        {"vehicle_id": vid, "pickup_date": pick, "dropoff_date": drop}
    )
    quote = customer.call("booking-quote.php?" + query)
    booking = {
        "vehicle_id": vid,
        "pickup_date": pick,
        "dropoff_date": drop,
        "request_key": str(uuid.uuid4()),
        "expected_rate": quote["daily_rate"],
        "expected_policy": quote["policy_hash"],
        "csrf_token": session["csrf_token"],
    }
    rid = customer.call("reservations.php", booking)["reservation_id"]
    detail = admin.call("reservation-details.php?id=" + str(rid))
    dtok = detail["csrf_token"]
    offer = {
        "reservation_id": rid,
        "action": "propose",
        "vehicle_id": seed["vehicle_id"],
        "reason": "Synthetic replacement test",
        "csrf_token": dtok,
    }
    admin.call("reservation-details.php", offer)
    own = customer.call("reservation-details.php?id=" + str(rid))
    ctok = own["csrf_token"]
    customer.call(
        "reservation-details.php",
        {
            "reservation_id": rid,
            "action": "respond",
            "decision": "Rejected",
            "csrf_token": ctok,
        },
    )
    admin.call("reservation-details.php", offer)
    own = customer.call("reservation-details.php?id=" + str(rid))
    offered = next(x for x in own["replacements"] if x["status"] == "Proposed")
    customer.call(
        "reservation-details.php",
        {
            "reservation_id": rid,
            "action": "respond",
            "decision": "Accepted",
            "expected_rate": "0.01",
            "csrf_token": ctok,
        },
        expected=422,
    )
    customer.call(
        "reservation-details.php",
        {
            "reservation_id": rid,
            "action": "respond",
            "decision": "Accepted",
            "expected_rate": offered["daily_rate"],
            "csrf_token": ctok,
        },
    )
    changed = customer.call("reservation-details.php?id=" + str(rid))
    assert (
        changed["reservation"]["vehicle_id"] == seed["vehicle_id"]
        and changed["reservation"]["daily_rate_snapshot"] == offered["daily_rate"]
    )
    customer.call(
        "reservation-details.php",
        {
            "reservation_id": rid,
            "action": "cancel",
            "reason": "Synthetic test finished",
            "csrf_token": ctok,
        },
    )
    # Ledger fixture is isolated; all refund creation/decisions use real API endpoints.
    financial = json.loads(
        subprocess.check_output(
            [
                PHP,
                str(ROOT / "tests/financial_fixture.php"),
                str(cuid),
                str(vid),
                str(seed["staff"]["user_id"]),
            ],
            env=os.environ,
            text=True,
        )
    )
    refunds = staff.call("refunds.php")
    rt = refunds["csrf_token"]
    at = admin.call("refunds.php")["csrf_token"]
    request = {
        "payment_id": financial["payment_id"],
        "amount": "100.25",
        "reason": "Synthetic external refund verification",
        "csrf_token": rt,
    }
    staff.call("refunds.php", request)
    refund_id = next(
        x["refund_id"]
        for x in staff.call("refunds.php")["refunds"]
        if x["payment_id"] == financial["payment_id"]
    )
    staff.call(
        "refunds.php",
        {
            "action": "complete",
            "refund_id": refund_id,
            "reference_no": "AUDIT-EXTERNAL-REFUND",
            "csrf_token": rt,
        },
        expected=403,
    )
    admin.call(
        "refunds.php",
        {
            "action": "complete",
            "refund_id": refund_id,
            "reference_no": "",
            "csrf_token": at,
        },
        expected=422,
    )
    admin.call(
        "refunds.php",
        {
            "action": "complete",
            "refund_id": refund_id,
            "reference_no": "AUDIT-EXTERNAL-REFUND",
            "csrf_token": at,
        },
    )
    admin.call(
        "refunds.php",
        {
            "action": "complete",
            "refund_id": refund_id,
            "reference_no": "AUDIT-EXTERNAL-REFUND",
            "csrf_token": at,
        },
        expected=422,
    )
    staff.call("refunds.php", request | {"amount": "900.00"}, expected=422)
    staff.call("refunds.php", request | {"amount": "50.00"})
    pending_id = next(
        x["refund_id"]
        for x in staff.call("refunds.php")["refunds"]
        if x["payment_id"] == financial["payment_id"] and x["status"] == "Pending"
    )
    staff.call(
        "refunds.php", {"action": "cancel", "refund_id": pending_id, "csrf_token": rt}
    )
    cash = admin.call("reports.php?report=revenue&from=2026-01-01&to=2026-12-31")
    assert (
        abs(
            float(cash["summary"]["refunds_completed"])
            - sum(float(x["refunds_completed"]) for x in cash["items"])
        )
        < 0.001
    )
    assert (
        abs(
            float(cash["summary"]["net_cash_flow"])
            - (
                float(cash["summary"]["gross_paid"])
                - float(cash["summary"]["refunds_completed"])
            )
        )
        < 0.001
    )
    for client in [admin, staff, customer]:
        notifications = client.call("notifications.php")
        client.call(
            "notifications.php",
            {"action": "read_all", "csrf_token": notifications["csrf_token"]},
        )
        client.call(
            "notifications.php",
            {"action": "bad-action", "csrf_token": notifications["csrf_token"]},
            expected=422,
        )
    for entity in ["vehicle", "maintenance", "user", "settings"]:
        events = admin.call("audit-events.php?entity_type=" + entity)["items"]
        assert events and all(x["entity_type"] == entity for x in events)
    # Paginated rows must not change full-filter financial totals.
    page = admin.call(
        "reports.php?report=reservations&from=2026-01-01&to=2026-12-31&page_size=1"
    )
    whole = admin.call(
        "reports.php?report=reservations&from=2026-01-01&to=2026-12-31&page_size=500"
    )
    assert (
        len(page["items"]) <= 1
        and page["summary"] == whole["summary"]
        and page["total_rows"] == whole["total_rows"]
    )
    if page["total_rows"] > 1:
        second = admin.call(
            "reports.php?report=reservations&from=2026-01-01&to=2026-12-31&page_size=1&page=2"
        )
        assert (
            second["items"][0]["reservation_id"] != page["items"][0]["reservation_id"]
        )
    admin.call("reports.php?page_size=501", expected=422)
    admin.call("reports.php?from=2020-01-01&to=2026-12-31", expected=422)
    admin.call("owner-queue.php")
    print(f"PASS: {checks} extended system HTTP assertions")
finally:
    server.terminate()
    server.wait(timeout=10)
    log.close()
