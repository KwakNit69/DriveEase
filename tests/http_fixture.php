<?php
if (
  PHP_SAPI !== "cli" ||
  !preg_match('/^driveease_test_[a-zA-Z0-9_]+$/', (string) getenv("DRIVEEASE_DB_NAME"))
) {
  exit(1);
}
require_once __DIR__ . "/../backend/includes/connection.php";
$pdo = de_db();
$mode = $argv[1] ?? "seed";
if ($mode === "advance") {
  $q = $pdo->prepare(
    "UPDATE reservations SET pickup_date=DATE_SUB(NOW(),INTERVAL 10 MINUTE),dropoff_date=DATE_ADD(NOW(),INTERVAL 23 HOUR) WHERE reservation_id=?",
  );
  $q->execute([(int) $argv[2]]);
  exit();
}
if ($mode === "noshow") {
  $pdo
    ->prepare(
      "UPDATE reservations SET pickup_date=DATE_SUB(NOW(),INTERVAL 2 HOUR) WHERE reservation_id=?",
    )
    ->execute([(int) $argv[2]]);
  exit();
}
if ($mode === "suspend") {
  $pdo->prepare("UPDATE users SET status='Suspended' WHERE user_id=?")->execute([(int) $argv[2]]);
  exit();
}
if ($mode === "seed") {
  $suffix = bin2hex(random_bytes(6));
  $password = "Http-test-" . bin2hex(random_bytes(12));
  $result = ["password" => $password];
  foreach (["Administrator", "Staff"] as $role) {
    $pdo
      ->prepare(
        "INSERT INTO roles(role_name) VALUES(?) ON DUPLICATE KEY UPDATE role_name=VALUES(role_name)",
      )
      ->execute([$role]);
    $q = $pdo->prepare("SELECT role_id FROM roles WHERE role_name=?");
    $q->execute([$role]);
    $email = strtolower($role) . "-" . $suffix . "@example.invalid";
    $pdo
      ->prepare(
        "INSERT INTO users(role_id,first_name,last_name,email,password,status) VALUES(?,'HTTP','Fixture',?,?,'Active')",
      )
      ->execute([$q->fetchColumn(), $email, password_hash($password, PASSWORD_DEFAULT)]);
    $result[strtolower($role)] = ["email" => $email, "user_id" => (int) $pdo->lastInsertId()];
  }
  $pdo->exec("INSERT IGNORE INTO roles(role_name) VALUES('Customer')");
  $pdo->exec("INSERT IGNORE INTO vehicle_categories(category_name) VALUES('HTTP test category')");
  $category = $pdo
    ->query("SELECT category_id FROM vehicle_categories WHERE category_name='HTTP test category'")
    ->fetchColumn();
  $pdo
    ->prepare(
      "INSERT INTO vehicles(category_id,plate_number,vehicle_name,transmission,fuel_type,daily_rate,status) VALUES(?,?,'HTTP Test Car','Automatic','Gasoline','1000.00','Available')",
    )
    ->execute([$category, "HTTP-" . $suffix]);
  $result["vehicle_id"] = (int) $pdo->lastInsertId();
  echo json_encode($result);
}
