<?php
declare(strict_types=1);
require_once __DIR__ . "/../backend/includes/bounded-process.php";
$checks = 0;
function verify(bool $ok, string $name): void
{
  global $checks;
  if (!$ok) {
    throw new RuntimeException($name);
  }
  ++$checks;
  echo "PASS: $name\n";
}
$r = de_bounded_process([
  PHP_BINARY,
  "-r",
  'fwrite(STDOUT,"recognized"); fwrite(STDERR,"warning");',
]);
verify(
  $r["exit_code"] === 0 &&
    $r["reason"] === null &&
    $r["stdout"] === "recognized" &&
    $r["stderr"] === "warning",
  "Capture both output streams",
);
$r = de_bounded_process([PHP_BINARY, "-r", "exit(7);"]);
verify($r["exit_code"] === 7, "Preserve process failure");
$start = microtime(true);
$r = de_bounded_process([PHP_BINARY, "-r", "sleep(10);"], 0.2);
verify($r["reason"] === "timeout" && microtime(true) - $start < 3, "Terminate a stalled process");
$r = de_bounded_process(
  [PHP_BINARY, "-r", 'while(true){fwrite(STDERR,str_repeat("x",4096));usleep(1000);}'],
  2,
  8192,
);
verify(
  $r["reason"] === "output_limit" && strlen($r["stderr"]) <= 8192,
  "Terminate excessive stderr without pipe deadlock",
);
verify(de_document_image_dimensions(5000, 4000), "Accept boundary image size");
verify(!de_document_image_dimensions(5000, 4001), "Reject oversized pixel count");
verify(!de_document_image_dimensions(10001, 1), "Reject excessive side length");
verify(!de_document_image_dimensions(0, 1), "Reject invalid dimensions");
echo "PASS: $checks process/image assertions\n";
