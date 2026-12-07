<?php

declare(strict_types=1);

/** File-backed output avoids Windows pipe deadlocks; never invokes a shell. */
function de_bounded_process(
  array $command,
  float $timeout = 15.0,
  int $limit = 65536,
  ?string $inputFile = null,
): array {
  if ($timeout <= 0 || $limit < 1) {
    throw new InvalidArgumentException("Invalid process limits");
  }
  $out = tempnam(sys_get_temp_dir(), "de_out_");
  $err = tempnam(sys_get_temp_dir(), "de_err_");
  $process = null;
  try {
    if ($out === false || $err === false) {
      throw new RuntimeException("Temporary storage unavailable");
    }
    $process = @proc_open(
      $command,
      [
        0 => $inputFile === null ? ["pipe", "r"] : ["file", $inputFile, "r"],
        1 => ["file", $out, "w"],
        2 => ["file", $err, "w"],
      ],
      $pipes,
      null,
      null,
      ["bypass_shell" => true],
    );
    if (!is_resource($process)) {
      throw new RuntimeException("Process could not start");
    }
    if (isset($pipes[0]) && is_resource($pipes[0])) {
      fclose($pipes[0]);
    }
    $start = hrtime(true);
    $reason = null;
    do {
      $state = proc_get_status($process);
      clearstatcache(true, $out);
      clearstatcache(true, $err);
      if (filesize($out) > $limit || filesize($err) > $limit) {
        $reason = "output_limit";
      } elseif ((hrtime(true) - $start) / 1e9 >= $timeout) {
        $reason = "timeout";
      }
      if ($reason !== null || !$state["running"]) {
        break;
      }
      usleep(20000);
    } while (true);
    if ($state["running"]) {
      proc_terminate($process, 9);
    }
    $closed = proc_close($process);
    $process = null;
    return [
      "exit_code" => $state["exitcode"] >= 0 ? $state["exitcode"] : $closed,
      "reason" => $reason,
      "stdout" => (string) file_get_contents($out, false, null, 0, $limit),
      "stderr" => (string) file_get_contents($err, false, null, 0, $limit),
    ];
  } finally {
    if (is_resource($process)) {
      proc_terminate($process, 9);
      proc_close($process);
    }
    foreach ([$out, $err] as $file) {
      if (is_string($file) && is_file($file)) {
        unlink($file);
      }
    }
  }
}

function de_document_image_dimensions(int $width, int $height): bool
{
  return $width > 0 &&
    $height > 0 &&
    $width <= 10000 &&
    $height <= 10000 &&
    $width * $height <= 20000000;
}
