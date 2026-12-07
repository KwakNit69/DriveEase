<?php

declare(strict_types=1);
if (PHP_SAPI !== "cli") {
  exit(1);
}
require_once __DIR__ . "/../includes/storage.php";
require_once __DIR__ . "/../includes/backup-crypto.php";
$bundleRoot = de_storage_root() . "/backups/automated";
$bundleLock = fopen($bundleRoot . "/backup.lock", "c");
if (!$bundleLock || !flock($bundleLock, LOCK_EX | LOCK_NB)) {
  throw new RuntimeException("Backup already running");
}
$plainFile = null;
$verifyFile = null;
try {
  $metadata = json_decode((string) file_get_contents($bundleRoot . "/latest.json"), true);
  if (
    !$metadata ||
    empty($metadata["restore_verified"]) ||
    basename($metadata["file"]) !== $metadata["file"]
  ) {
    throw new RuntimeException("A verified SQL backup is required first");
  }
  $sql = $bundleRoot . "/" . $metadata["file"];
  if (!hash_equals($metadata["sha256"], hash_file("sha256", $sql))) {
    throw new RuntimeException("SQL backup checksum failed");
  }
  $keyDir = de_storage_root() . "/keys";
  if (!is_dir($keyDir)) {
    mkdir($keyDir, 0700, true);
  }
  $keyFile = $keyDir . "/backup.key";
  if (!is_file($keyFile)) {
    file_put_contents($keyFile, base64_encode(random_bytes(32)), LOCK_EX);
    chmod($keyFile, 0600);
  }
  $master = base64_decode(trim((string) file_get_contents($keyFile)), true);
  if ($master === false || strlen($master) !== 32) {
    throw new RuntimeException("Invalid recovery key");
  }
  $base = $bundleRoot . "/bundle-" . date("Ymd-His") . "-" . bin2hex(random_bytes(4));
  $plainFile = $base . ".tar";
  $verifyFile = $base . ".verified.tar";
  $encrypted = $base . ".debackup";
  $tar = new PharData($plainFile);
  $tar->addFile($sql, "database.sql");
  $files = [];
  $sources = [
    "documents" => de_storage_root() . "/documents",
    "inspection-photos" => de_storage_root() . "/inspection-photos",
    "vehicle-photos" => de_vehicle_storage_root(),
  ];
  foreach ($sources as $label => $source) {
    if (!is_dir($source)) {
      continue;
    }
    $canonical = realpath($source);
    foreach (
      new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
      )
      as $item
    ) {
      if ($item->isLink() || !$item->isFile()) {
        continue;
      }
      $real = $item->getRealPath();
      if (!$real || !str_starts_with($real, $canonical . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException("Unsafe backup path");
      }
      $relative = $label . "/" . str_replace("\\", "/", substr($real, strlen($canonical) + 1));
      $before = hash_file("sha256", $real);
      $tar->addFile($real, $relative);
      $files[$relative] = ["bytes" => $item->getSize(), "sha256" => $before];
    }
  }
  $tar->addFromString(
    "manifest.json",
    json_encode(
      [
        "format" => 2,
        "created_at" => date(DATE_ATOM),
        "database_sha256" => $metadata["sha256"],
        "files" => $files,
      ],
      JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
    ),
  );
  unset($tar);
  de_encrypt_backup($plainFile, $encrypted, $master);
  de_decrypt_backup($encrypted, $verifyFile, $master);
  if (!hash_equals(hash_file("sha256", $plainFile), hash_file("sha256", $verifyFile))) {
    throw new RuntimeException("Bundle round-trip verification failed");
  }
  $archive = new PharData($verifyFile);
  foreach ($files as $relative => $expected) {
    if (
      !isset($archive[$relative]) ||
      !hash_equals($expected["sha256"], hash("sha256", $archive[$relative]->getContent()))
    ) {
      throw new RuntimeException("Archived file failed checksum verification");
    }
  }
  unset($archive);
  $metadata["bundle_file"] = basename($encrypted);
  $metadata["bundle_sha256"] = hash_file("sha256", $encrypted);
  $metadata["bundle_verified"] = true;
  $metadata["uploaded_file_count"] = count($files);
  $configFile = de_storage_root() . "/backup-config.json";
  $config = is_file($configFile) ? json_decode((string) file_get_contents($configFile), true) : [];
  $destination = getenv("DRIVEEASE_BACKUP_DESTINATION") ?: $config["destination"] ?? "";
  if ($destination !== "") {
    $destination = realpath($destination);
    if (!$destination || !is_dir($destination)) {
      throw new RuntimeException("Configured backup destination unavailable");
    }
    $copy = $destination . DIRECTORY_SEPARATOR . basename($encrypted);
    if (
      is_file($copy) ||
      !copy($encrypted, $copy) ||
      !hash_equals($metadata["bundle_sha256"], hash_file("sha256", $copy))
    ) {
      throw new RuntimeException("Encrypted backup copy failed");
    }
    $metadata["external_copy_at"] = date(DATE_ATOM);
    $metadata["copy_destination"] = $destination;
  }
  file_put_contents(
    $encrypted . ".json",
    json_encode(
      [
        "format" => 2,
        "sha256" => $metadata["bundle_sha256"],
        "verified" => true,
        "created_at" => date(DATE_ATOM),
      ],
      JSON_PRETTY_PRINT,
    ),
    LOCK_EX,
  );
  file_put_contents(
    $bundleRoot . "/latest.json",
    json_encode($metadata, JSON_PRETTY_PRINT),
    LOCK_EX,
  );
  echo "Encrypted SQL + uploaded-file bundle verified; " .
    count($files) .
    " files. " .
    ($destination ? "Destination copy verified." : "Destination not configured.") .
    PHP_EOL;
} finally {
  foreach ([$plainFile, $verifyFile] as $temporary) {
    if ($temporary && is_file($temporary)) {
      unlink($temporary);
    }
  }
  flock($bundleLock, LOCK_UN);
  fclose($bundleLock);
}
