<?php

/** DriveEase account management; JSON only, administrator role required. */

header("Content-Type: application/json; charset=utf-8");

header("Cache-Control: no-store");

header("X-Content-Type-Options: nosniff");

require_once __DIR__ . "/../includes/auth.php";

function accountsReply(int $status, array $payload): void
{
  http_response_code($status);
  echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}

if (!isLoggedIn()) {
  accountsReply(401, ["message" => "Sign in required"]);
}

if (strcasecmp(currentUserRole(), "Administrator") !== 0) {
  accountsReply(403, ["message" => "Administrator access required"]);
}

$method = $_SERVER["REQUEST_METHOD"] ?? "GET";

if (!in_array($method, ["GET", "POST"], true)) {
  header("Allow: GET, POST");
  accountsReply(405, ["message" => "Method not allowed"]);
}

require_once __DIR__ . "/../config/database.php";

require_once __DIR__ . "/../includes/audit-events.php";

try {
  if ($method === "GET") {
    if (empty($_SESSION["account_manage_csrf"])) {
      $_SESSION["account_manage_csrf"] = bin2hex(random_bytes(32));
    }

    $roles = $pdo
      ->query("SELECT role_id, role_name FROM roles ORDER BY role_name")
      ->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query(
      "SELECT u.user_id,u.role_id,r.role_name,u.first_name,u.last_name,u.email,u.phone,u.status,s.employee_id,s.position,s.department FROM users u INNER JOIN roles r ON r.role_id=u.role_id LEFT JOIN staff s ON s.user_id=u.user_id ORDER BY u.user_id DESC LIMIT 300",
    );

    accountsReply(200, [
      "items" => $stmt->fetchAll(PDO::FETCH_ASSOC),
      "roles" => $roles,
      "csrf_token" => $_SESSION["account_manage_csrf"],
      "self_user_id" => (int) $_SESSION["user_id"],
    ]);
  }

  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";

  $expected = de_public_origin();

  if ($origin !== "" && $origin !== $expected) {
    accountsReply(403, ["message" => "Invalid origin"]);
  }

  $body = json_decode(file_get_contents("php://input"), true);

  if (!is_array($body)) {
    accountsReply(400, ["message" => "Expected JSON request"]);
  }

  if (
    empty($_SESSION["account_manage_csrf"]) ||
    !hash_equals($_SESSION["account_manage_csrf"], (string) ($body["csrf_token"] ?? ""))
  ) {
    accountsReply(403, ["message" => "Invalid form token"]);
  }

  $id = filter_var($body["user_id"] ?? 0, FILTER_VALIDATE_INT) ?: 0;

  $roleId = filter_var($body["role_id"] ?? 0, FILTER_VALIDATE_INT) ?: 0;

  $first = trim((string) ($body["first_name"] ?? ""));
  $last = trim((string) ($body["last_name"] ?? ""));

  $email = trim((string) ($body["email"] ?? ""));
  $phone = trim((string) ($body["phone"] ?? ""));

  $status = (string) ($body["status"] ?? "Active");
  $password = (string) ($body["password"] ?? "");

  $employee = trim((string) ($body["employee_id"] ?? ""));
  $position = trim((string) ($body["position"] ?? ""));
  $department = trim((string) ($body["department"] ?? ""));

  if (
    $first === "" ||
    $last === "" ||
    mb_strlen($first) > 100 ||
    mb_strlen($last) > 100 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 150 ||
    strlen($phone) > 30 ||
    !in_array($status, ["Active", "Inactive", "Suspended"], true) ||
    ($password !== "" && (strlen($password) < 8 || strlen($password) > 72))
  ) {
    accountsReply(422, [
      "message" => "Check name, email, phone, password (8+ characters), and status",
    ]);
  }

  if ($id === 0 && $password === "") {
    accountsReply(422, ["message" => "Password is required for a new account"]);
  }

  if ($id === (int) $_SESSION["user_id"]) {
    accountsReply(403, ["message" => "Edit your own account through a dedicated profile workflow"]);
  }

  $s = $pdo->prepare("SELECT role_name FROM roles WHERE role_id=?");
  $s->execute([$roleId]);
  $role = $s->fetchColumn();

  if ($role === false) {
    accountsReply(422, ["message" => "Select a valid role"]);
  }

  if ($role === "Staff" && ($employee === "" || $position === "" || $department === "")) {
    accountsReply(422, [
      "message" => "Staff accounts require employee ID, position, and department",
    ]);
  }

  if (mb_strlen($employee) > 50 || mb_strlen($position) > 100 || mb_strlen($department) > 100) {
    accountsReply(422, ["message" => "Staff fields too long"]);
  }

  $s = $pdo->prepare("SELECT user_id FROM users WHERE email=? AND user_id<>? LIMIT 1");
  $s->execute([$email, $id]);
  if ($s->fetchColumn()) {
    accountsReply(409, ["message" => "Email already in use"]);
  }

  if ($role === "Staff") {
    $s = $pdo->prepare("SELECT user_id FROM staff WHERE employee_id=? AND user_id<>? LIMIT 1");
    $s->execute([$employee, $id]);
    if ($s->fetchColumn()) {
      accountsReply(409, ["message" => "Employee ID already assigned"]);
    }
  }

  $pdo->beginTransaction();

  if ($id > 0) {
    $s = $pdo->prepare("SELECT user_id FROM users WHERE user_id=? FOR UPDATE");
    $s->execute([$id]);
    if (!$s->fetchColumn()) {
      $pdo->rollBack();
      accountsReply(404, ["message" => "User not found"]);
    }

    require_once __DIR__ . "/../includes/verification.php";

    $q = $pdo->prepare(
      "SELECT c.*,u.first_name,u.last_name FROM customers c JOIN users u ON u.user_id=c.user_id WHERE c.user_id=? FOR UPDATE",
    );
    $q->execute([$id]);
    $before = $q->fetch();

    if ($before) {
      $after = $before;
      $after["first_name"] = $first;
      $after["last_name"] = $last;
      de_invalidate_identity(
        $pdo,
        $before,
        $after,
        (int) $before["customer_id"],
        (int) $_SESSION["user_id"],
      );
    }

    $sql = "UPDATE users SET role_id=?,first_name=?,last_name=?,email=?,phone=?,status=?";

    $params = [$roleId, $first, $last, $email, $phone ?: null, $status];

    if ($password !== "") {
      $sql .= ",password=?";
      $params[] = password_hash($password, PASSWORD_DEFAULT);
    }

    $sql .= " WHERE user_id=?";
    $params[] = $id;
    $pdo->prepare($sql)->execute($params);
  } else {
    $pdo
      ->prepare(
        "INSERT INTO users(role_id,first_name,last_name,email,phone,status,password,created_at) VALUES(?,?,?,?,?,?,?,CURRENT_TIMESTAMP)",
      )
      ->execute([
        $roleId,
        $first,
        $last,
        $email,
        $phone ?: null,
        $status,
        password_hash($password, PASSWORD_DEFAULT),
      ]);

    $id = (int) $pdo->lastInsertId();
  }

  if ($role === "Staff") {
    $s = $pdo->prepare("SELECT staff_id FROM staff WHERE user_id=?");
    $s->execute([$id]);

    if ($s->fetchColumn()) {
      $pdo
        ->prepare("UPDATE staff SET employee_id=?,position=?,department=?,status=? WHERE user_id=?")
        ->execute([
          $employee,
          $position,
          $department,
          $status === "Active" ? "Active" : "Inactive",
          $id,
        ]);
    } else {
      $pdo
        ->prepare(
          "INSERT INTO staff(user_id,employee_id,position,department,status) VALUES(?,?,?,?,?)",
        )
        ->execute([
          $id,
          $employee,
          $position,
          $department,
          $status === "Active" ? "Active" : "Inactive",
        ]);
    }
  } elseif ($role === "Customer") {
    $s = $pdo->prepare("SELECT customer_id FROM customers WHERE user_id=?");
    $s->execute([$id]);

    if (!$s->fetchColumn()) {
      $pdo
        ->prepare("INSERT INTO customers(user_id,status) VALUES(?,?)")
        ->execute([$id, $status === "Active" ? "Active" : "Inactive"]);
    }
  }

  driveease_audit(
    $pdo,
    (int) $_SESSION["user_id"],
    "account.saved",
    "user",
    (int) $id,
    "Administrator saved account role/status and profile fields",
  );

  $pdo->commit();
  accountsReply(200, ["ok" => true, "user_id" => $id, "message" => "Account saved"]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  error_log("DriveEase accounts API: " . $e->getMessage());
  accountsReply(500, [
    "message" => "Account operation failed. Check the PHP error log and database schema.",
  ]);
}
