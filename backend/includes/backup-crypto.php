<?php

declare(strict_types=1);
/** Chunk-authenticated encryption: each record and the final marker are authenticated. */
function de_backup_read($stream, int $length): string
{
  $data = "";
  while (strlen($data) < $length) {
    $part = fread($stream, $length - strlen($data));
    if ($part === false || $part === "") {
      throw new RuntimeException("Truncated backup");
    }
    $data .= $part;
  }
  return $data;
}
function de_encrypt_backup(string $input, string $output, string $master): void
{
  if (strlen($master) !== 32) {
    throw new InvalidArgumentException("A 32-byte backup key is required");
  }
  $in = fopen($input, "rb");
  $out = fopen($output, "xb");
  if (!$in || !$out) {
    throw new RuntimeException("Backup stream unavailable");
  }
  $salt = random_bytes(16);
  $prefix = random_bytes(8);
  $header = "DEBACKUP2" . $salt . $prefix;
  $key = hash_hkdf("sha256", $master, 32, "DriveEase backup v2", $salt);
  fwrite($out, $header);
  $index = 0;
  try {
    while (true) {
      $plain = fread($in, 1048576);
      if ($plain === false) {
        throw new RuntimeException("Backup read failed");
      }
      $last = $plain === "";
      $nonce = $prefix . pack("N", $index);
      $aad = $header . pack("N", $index) . ($last ? "final" : "data");
      $tag = "";
      $cipher = openssl_encrypt($plain, "aes-256-gcm", $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
      if ($cipher === false) {
        throw new RuntimeException("Backup encryption failed");
      }
      $record = pack("N", strlen($cipher)) . $tag . $cipher;
      if (fwrite($out, $record) !== strlen($record)) {
        throw new RuntimeException("Backup write failed");
      }
      if ($last) {
        break;
      }
      if (++$index >= 4294967295) {
        throw new RuntimeException("Backup exceeds encryption record limit");
      }
    }
  } finally {
    fclose($in);
    fclose($out);
  }
}
function de_decrypt_backup(string $input, string $output, string $master): void
{
  if (strlen($master) !== 32) {
    throw new InvalidArgumentException("A 32-byte backup key is required");
  }
  $in = fopen($input, "rb");
  $out = fopen($output, "xb");
  if (!$in || !$out) {
    throw new RuntimeException("Backup stream unavailable");
  }
  try {
    $header = de_backup_read($in, 33);
    if (substr($header, 0, 9) !== "DEBACKUP2") {
      throw new RuntimeException("Unknown backup format");
    }
    $salt = substr($header, 9, 16);
    $prefix = substr($header, 25, 8);
    $key = hash_hkdf("sha256", $master, 32, "DriveEase backup v2", $salt);
    $index = 0;
    while (true) {
      $length = unpack("N", de_backup_read($in, 4))[1];
      if ($length > 1048576) {
        throw new RuntimeException("Invalid backup record");
      }
      $tag = de_backup_read($in, 16);
      $cipher = $length ? de_backup_read($in, $length) : "";
      $last = $length === 0;
      $plain = openssl_decrypt(
        $cipher,
        "aes-256-gcm",
        $key,
        OPENSSL_RAW_DATA,
        $prefix . pack("N", $index),
        $tag,
        $header . pack("N", $index) . ($last ? "final" : "data"),
      );
      if ($plain === false) {
        throw new RuntimeException("Backup authentication failed");
      }
      if ($last) {
        if (fread($in, 1) !== "") {
          throw new RuntimeException("Trailing backup data");
        }
        break;
      }
      if (fwrite($out, $plain) !== strlen($plain)) {
        throw new RuntimeException("Restore write failed");
      }
      if (++$index >= 4294967295) {
        throw new RuntimeException("Backup record limit exceeded");
      }
    }
  } finally {
    fclose($in);
    fclose($out);
  }
}
