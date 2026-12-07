<?php
require_once __DIR__ . "/../backend/includes/backup-crypto.php";
$dir = __DIR__ . "/.runtime/crypto-" . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
$input = $dir . "/input";
file_put_contents($input, str_repeat("Synthetic backup content.", 100000));
$key = random_bytes(32);
$encrypted = $dir . "/backup";
$output = $dir . "/restored";
de_encrypt_backup($input, $encrypted, $key);
de_decrypt_backup($encrypted, $output, $key);
if (hash_file("sha256", $input) !== hash_file("sha256", $output)) {
  throw new RuntimeException("Round trip failed");
}
echo "PASS: encrypted multi-chunk round trip\n";
de_encrypt_backup($input, $dir . "/second", $key);
if (hash_file("sha256", $encrypted) === hash_file("sha256", $dir . "/second")) {
  throw new RuntimeException("Encryption randomness failed");
}
echo "PASS: unique encryption salt and nonce\n";
$original = file_get_contents($encrypted);
$cases = [
  "truncated" => substr($original, 0, -1),
  "trailing" => $original . "x",
  "header" => substr_replace($original, chr(ord($original[10]) ^ 1), 10, 1),
  "ciphertext" => substr_replace($original, chr(ord($original[80]) ^ 1), 80, 1),
  "wrong_key" => $original,
];
foreach ($cases as $name => $bytes) {
  $bad = $dir . "/" . $name;
  file_put_contents($bad, $bytes);
  $denied = false;
  try {
    de_decrypt_backup($bad, $bad . ".clear", $name === "wrong_key" ? random_bytes(32) : $key);
  } catch (RuntimeException $e) {
    $denied = true;
  }
  if (!$denied) {
    throw new RuntimeException("Accepted " . $name);
  }
  echo "PASS: reject " . $name . PHP_EOL;
}
echo "PASS: 7 backup encryption assertions\n";
