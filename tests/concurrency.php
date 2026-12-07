<?php
if (
  PHP_SAPI !== "cli" ||
  !str_starts_with((string) getenv("DRIVEEASE_DB_NAME"), "driveease_test_")
) {
  exit(1);
}
require_once __DIR__ . "/../backend/includes/connection.php";
$pdo = de_db();
function customerFixture(PDO $pdo): array
{
  $role = $pdo->query("SELECT role_id FROM roles WHERE role_name='Customer'")->fetchColumn();
  $pdo
    ->prepare(
      "INSERT INTO users(role_id,first_name,last_name,email,password,status) VALUES(?,'Concurrent','Fixture',?,?,'Active')",
    )
    ->execute([
      $role,
      "race-" . bin2hex(random_bytes(8)) . "@example.invalid",
      password_hash("Isolated-race-test-987!", PASSWORD_DEFAULT),
    ]);
  $uid = (int) $pdo->lastInsertId();
  $pdo
    ->prepare(
      "INSERT INTO customers(user_id,address,date_of_birth,driver_license_no,license_expiry,emergency_contact,status) VALUES(?,'Test','1990-01-01','TEST','2099-01-01','Test','Active')",
    )
    ->execute([$uid]);
  $cid = (int) $pdo->lastInsertId();
  $pdo
    ->prepare(
      "INSERT INTO documents(customer_id,document_type,document_name,file_path,status) VALUES(?,'Driver License','Concurrency test fixture','test-fixture','Approved')",
    )
    ->execute([$cid]);
  return [$uid, $cid];
}
function vehicleFixture(PDO $pdo): int
{
  $category = $pdo->query("SELECT category_id FROM vehicle_categories LIMIT 1")->fetchColumn();
  $pdo
    ->prepare(
      "INSERT INTO vehicles(category_id,plate_number,vehicle_name,daily_rate,status) VALUES(?,?,'Concurrent test vehicle','100.25','Available')",
    )
    ->execute([$category, "RACE-" . bin2hex(random_bytes(6))]);
  return (int) $pdo->lastInsertId();
}
function race(array $jobs, int $expected, string $label): void
{
  global $pdo;
  $processes = [];
  $gate = microtime(true) + 0.5;
  foreach ($jobs as $job) {
    $job += [
      "pickup" => date("Y-m-d H:i:s", time() + 86400),
      "dropoff" => date("Y-m-d H:i:s", time() + 172800),
      "request_key" => "race-" . bin2hex(random_bytes(12)),
      "gate" => $gate,
    ];
    $pipes = [];
    $process = proc_open(
      [PHP_BINARY, __DIR__ . "/booking_worker.php", json_encode($job)],
      [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]],
      $pipes,
    );
    fclose($pipes[0]);
    $processes[] = [$process, $pipes];
  }
  $results = [];
  foreach ($processes as [$process, $pipes]) {
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    if ($code !== 0 || $error !== "") {
      throw new RuntimeException("Worker failed: " . $error);
    }
    $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    $results[] = $result;
  }
  $success = count(array_filter($results, fn($r) => $r["ok"]));
  if ($success !== $expected) {
    throw new RuntimeException($label . ": " . json_encode($results));
  }
  echo "PASS: " . $label . " (" . $success . " accepted)" . PHP_EOL;
}
$v1 = vehicleFixture($pdo);
$v2 = vehicleFixture($pdo);
[$u1, $c1] = customerFixture($pdo);
[$u2, $c2] = customerFixture($pdo);
race(
  [
    ["actor_id" => $u1, "customer_id" => $c1, "vehicle_id" => $v1],
    ["actor_id" => $u2, "customer_id" => $c2, "vehicle_id" => $v1],
  ],
  1,
  "Simultaneous same-vehicle overlap admits exactly one booking",
);
[$u3, $c3] = customerFixture($pdo);
race(
  [
    [
      "actor_id" => $u3,
      "customer_id" => $c3,
      "vehicle_id" => $v1,
      "pickup" => date("Y-m-d H:i:s", time() + 259200),
      "dropoff" => date("Y-m-d H:i:s", time() + 345600),
    ],
    ["actor_id" => $u3, "customer_id" => $c3, "vehicle_id" => $v2],
  ],
  1,
  "Simultaneous same-customer different-vehicle requests admit one booking",
);
[$u4, $c4] = customerFixture($pdo);
[$u5, $c5] = customerFixture($pdo);
$v3 = vehicleFixture($pdo);
race(
  [
    ["actor_id" => $u4, "customer_id" => $c4, "vehicle_id" => $v3],
    [
      "actor_id" => $u5,
      "customer_id" => $c5,
      "vehicle_id" => $v3,
      "pickup" => date("Y-m-d H:i:s", time() + 259200),
      "dropoff" => date("Y-m-d H:i:s", time() + 345600),
    ],
  ],
  2,
  "Simultaneous non-overlapping dates both succeed",
);

$v4 = vehicleFixture($pdo);
race(
  [["kind" => "maintenance", "vehicle_id" => $v4], ["kind" => "maintenance", "vehicle_id" => $v4]],
  1,
  "Simultaneous maintenance for same car/date admits one hold",
);
$v5 = vehicleFixture($pdo);
[$u6, $c6] = customerFixture($pdo);
race(
  [
    ["kind" => "maintenance", "vehicle_id" => $v5],
    ["actor_id" => $u6, "customer_id" => $c6, "vehicle_id" => $v5],
  ],
  1,
  "Simultaneous booking and maintenance admit only one operation",
);

$staffRole = $pdo->query("SELECT role_id FROM roles WHERE role_name='Staff'")->fetchColumn();
$pdo
  ->prepare(
    "INSERT INTO users(role_id,first_name,last_name,email,password,status) VALUES(?,'Concurrency','Staff',?,?,'Active')",
  )
  ->execute([
    $staffRole,
    "race-staff-" . bin2hex(random_bytes(8)) . "@example.invalid",
    password_hash("Isolated-race-test-987!", PASSWORD_DEFAULT),
  ]);
$staffId = (int) $pdo->lastInsertId();
$v6 = vehicleFixture($pdo);
[$u7, $c7] = customerFixture($pdo);
[$u8, $c8] = customerFixture($pdo);
$start = date("Y-m-d H:i:s", time() + 86400);
$originalEnd = date("Y-m-d H:i:s", time() + 172800);
$extendedEnd = date("Y-m-d H:i:s", time() + 345600);
$pdo
  ->prepare(
    "INSERT INTO reservations(customer_id,vehicle_id,pickup_date,dropoff_date,total_amount,daily_rate_snapshot,status) VALUES(?,?,?,?,'100.25','100.25','Confirmed')",
  )
  ->execute([$c7, $v6, $start, $originalEnd]);
$extensionRid = (int) $pdo->lastInsertId();
$pdo
  ->prepare(
    "INSERT INTO rental_extensions(reservation_id,original_dropoff,requested_dropoff,quoted_total,requested_by) VALUES(?,?,?,'300.75',?)",
  )
  ->execute([$extensionRid, $originalEnd, $extendedEnd, $u7]);
$extensionId = (int) $pdo->lastInsertId();
race(
  [
    [
      "kind" => "extension_approve",
      "actor_id" => $staffId,
      "reservation_id" => $extensionRid,
      "extension_id" => $extensionId,
    ],
    [
      "actor_id" => $u8,
      "customer_id" => $c8,
      "vehicle_id" => $v6,
      "pickup" => date("Y-m-d H:i:s", time() + 259200),
      "dropoff" => $extendedEnd,
    ],
  ],
  1,
  "Simultaneous extension approval and conflicting new booking admit one operation",
);
$pdo
  ->prepare("UPDATE reservations SET status='Returned' WHERE reservation_id=?")
  ->execute([$extensionRid]);
$pdo
  ->prepare(
    "INSERT INTO security_deposit_entries(reservation_id,entry_type,amount,reference,request_key,recorded_by) VALUES(?,'Collected','500.00','TEST',?,?)",
  )
  ->execute([$extensionRid, "race-deposit-" . bin2hex(random_bytes(10)), $staffId]);
race(
  [
    [
      "kind" => "deposit_refund",
      "actor_id" => $staffId,
      "reservation_id" => $extensionRid,
      "amount" => "500.00",
      "reference" => "TEST-RETURN-ONE",
    ],
    [
      "kind" => "deposit_refund",
      "actor_id" => $staffId,
      "reservation_id" => $extensionRid,
      "amount" => "500.00",
      "reference" => "TEST-RETURN-TWO",
    ],
  ],
  1,
  "Simultaneous deposit refunds cannot return more than held",
);
