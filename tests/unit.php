<?php
require_once __DIR__ . "/../backend/includes/reservation-functions.php";
$checks = 0;
function check(bool $condition, string $name): void
{
  global $checks;
  if (!$condition) {
    throw new RuntimeException("FAIL: " . $name);
  }
  $checks++;
  echo "PASS: " . $name . PHP_EOL;
}
check(de_cents("0.10") + de_cents("0.20") === de_cents("0.30"), "Exact money addition");
check(de_decimal(123456) === "1234.56", "Decimal formatting");
check(de_decimal(-1) === "-0.01", "Signed adjustment formatting");
foreach (["-1", "1.001", "1e3", "NaN", "99999999999"] as $bad) {
  try {
    de_cents($bad);
    throw new RuntimeException("Accepted invalid money");
  } catch (InvalidArgumentException $e) {
    check(true, "Reject invalid money " . $bad);
  }
}
check(driveease_parse_datetime_local("2026-11-10T09:30") !== null, "HTML datetime accepted");
check(driveease_parse_datetime_local("2026-11-10 09:30:00") !== null, "SQL datetime accepted");
foreach (["2026-02-30T09:30", "tomorrow", "2026-11-10T25:00", "2026-13-01T09:30"] as $bad) {
  check(driveease_parse_datetime_local($bad) === null, "Reject invalid date " . $bad);
}
check(
  driveease_rental_days(
    new DateTimeImmutable("2026-11-10 09:00"),
    new DateTimeImmutable("2026-11-11 09:01"),
  ) === 2,
  "Round 24-hour rental periods up",
);
$transitions = de_reservation_transitions();
check($transitions["Active"] === ["Returned"], "Active rentals require physical return");
check($transitions["Returned"] === ["Completed"], "Only returned rentals may complete");
check($transitions["Completed"] === [], "Completed is terminal");
echo "PASS: $checks unit assertions\n";
