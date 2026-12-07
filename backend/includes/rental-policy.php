<?php
require_once __DIR__ . "/money.php";
function de_policy_defaults(): array
{
  return [
    "security_deposit" => "0.00",
    "included_mileage" => "Confirm mileage allowance with the counter before approval.",
    "fuel_policy" => "Confirm the fuel return requirement with the counter before approval.",
    "cancellation_policy" =>
      "Contact the counter to review cancellation and refund terms before approval.",
  ];
}
function de_rental_policy(PDO $pdo): array
{
  $policy = de_policy_defaults();
  $q = $pdo->prepare(
    "SELECT setting_key,setting_value FROM system_settings WHERE setting_key IN (?,?,?,?)",
  );
  $q->execute(array_keys($policy));
  foreach ($q->fetchAll() as $row) {
    $policy[$row["setting_key"]] = $row["setting_value"];
  }
  $policy["security_deposit"] = de_decimal(de_cents($policy["security_deposit"]));
  return $policy;
}
function de_policy_hash(array $policy): string
{
  return hash("sha256", json_encode($policy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
