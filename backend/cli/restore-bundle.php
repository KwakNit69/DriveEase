<?php

declare(strict_types=1);
if (PHP_SAPI !== "cli") {
  exit(1);
}
require_once __DIR__ . "/../includes/storage.php";
require_once __DIR__ . "/../includes/backup-crypto.php";
$file = $argv[1] ?? "";
if (!is_file($file)) {
  throw new RuntimeException("Provide the encrypted .debackup file");
}
$keyFile = $argv[2] ?? de_storage_root() . "/keys/backup.key";
$key = base64_decode(trim((string) file_get_contents($keyFile)), true);
if ($key === false) {
  throw new RuntimeException("Recovery key unavailable");
}
$restore =
  de_storage_root() . "/restores/restore-" . date("Ymd-His") . "-" . bin2hex(random_bytes(4));
if (!mkdir($restore, 0700, true)) {
  throw new RuntimeException("Restore staging unavailable");
}
$tar = $restore . "/decrypted.tar";
try {
  de_decrypt_backup($file, $tar, $key);
  $archive = new PharData($tar);
  $manifest = json_decode($archive["manifest.json"]->getContent(), true, 512, JSON_THROW_ON_ERROR);
  if (($manifest["format"] ?? 0) !== 2 || !is_array($manifest["files"] ?? null)) {
    throw new RuntimeException("Invalid bundle manifest");
  }
  $paths = ["database.sql" => $manifest["database_sha256"]];
  foreach ($manifest["files"] as $path => $entry) {
    $paths[$path] = $entry["sha256"];
  }
  foreach ($paths as $path => $sha) {
    if (
      !is_string($path) ||
      str_contains($path, "\\") ||
      str_contains($path, "\0") ||
      str_starts_with($path, "/") ||
      str_contains($path, ":") ||
      preg_match('~(^|/)\.\.(/|$)~', $path) ||
      !isset($archive[$path])
    ) {
      throw new RuntimeException("Unsafe or missing bundle member");
    }
    $source = "phar://" . $tar . "/" . $path;
    if (!hash_equals((string) $sha, hash_file("sha256", $source))) {
      throw new RuntimeException("Bundle member checksum failed");
    }
    $target = $restore . "/" . $path;
    $dir = dirname($target);
    if (!is_dir($dir)) {
      mkdir($dir, 0700, true);
    }
    if (!copy($source, $target)) {
      throw new RuntimeException("Unable to restore member");
    }
  }
  unset($archive);
  file_put_contents(
    $restore . "/RESTORE-READY.txt",
    "Verified SQL and uploaded files. No live database import or live file overwrite was performed. Import database.sql into a fresh database and map document/photo directories using the recovery guide.\n",
  );
  echo "Verified restore staged privately at " . $restore . PHP_EOL;
} finally {
  if (is_file($tar)) {
    unlink($tar);
  }
}
