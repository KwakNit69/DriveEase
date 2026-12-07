<?php

declare(strict_types=1);

/**
 * Creates the first local administrator for a fresh DriveEase database.
 *
 * Run only from the command line:
 *   php backend/cli/create-local-admin.php admin@example.com "a-strong-password" "First name" "Last name"
 */
if (PHP_SAPI !== "cli") {
  http_response_code(403);
  exit("This command is available only from the command line.");
}

[$script, $email, $password, $firstName, $lastName] = array_pad($argv, 5, "");
$email = filter_var(trim($email), FILTER_VALIDATE_EMAIL) ?: "";
$firstName = trim($firstName);
$lastName = trim($lastName);

if ($email === "" || strlen($password) < 8 || $firstName === "" || $lastName === "") {
  fwrite(
    STDERR,
    "Usage: php backend/cli/create-local-admin.php <email> <password-min-8-chars> <first-name> <last-name>\n",
  );
  exit(1);
}

require_once __DIR__ . "/../config/database.php";

$role = $pdo->prepare("SELECT role_id FROM roles WHERE role_name = 'Administrator' LIMIT 1");
$role->execute();
$roleId = $role->fetchColumn();
if (!$roleId) {
  throw new RuntimeException("Administrator role is missing. Import database/roles.sql first.");
}

$existing = $pdo->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
$existing->execute([$email]);
if ($existing->fetchColumn()) {
  throw new RuntimeException("That email address is already in use.");
}

$add = $pdo->prepare(
  "INSERT INTO users (role_id, first_name, last_name, email, password, status)
     VALUES (?, ?, ?, ?, ?, 'Active')",
);
$add->execute([
  (int) $roleId,
  $firstName,
  $lastName,
  $email,
  password_hash($password, PASSWORD_DEFAULT),
]);

fwrite(
  STDOUT,
  "Administrator created. Sign in at http://localhost/DriveEase/frontend/login.html\n",
);
