<?php
declare(strict_types=1);
/** Last-resort API boundary; domain validation stays with each endpoint. */
if (
  PHP_SAPI !== "cli" &&
  preg_match("~/backend/api/~", str_replace("\\", "/", $_SERVER["SCRIPT_NAME"] ?? ""))
) {
  ini_set("display_errors", "0");
  ini_set("log_errors", "1");
  $deRequestId = bin2hex(random_bytes(8));
  header("X-Request-ID: " . $deRequestId);
  header("Cache-Control: no-store");
  $deOutputLevel = ob_get_level();
  ob_start();
  $deErrorSent = false;
  $deFail = static function (Throwable $error) use (
    $deRequestId,
    $deOutputLevel,
    &$deErrorSent,
  ): void {
    if ($deErrorSent) {
      return;
    }
    $deErrorSent = true;
    if (
      isset($GLOBALS["pdo"]) &&
      $GLOBALS["pdo"] instanceof PDO &&
      $GLOBALS["pdo"]->inTransaction()
    ) {
      try {
        $GLOBALS["pdo"]->rollBack();
      } catch (Throwable $ignored) {
      }
    }
    error_log(
      "DriveEase request " .
        $deRequestId .
        " " .
        get_class($error) .
        " at " .
        $error->getFile() .
        ":" .
        $error->getLine(),
    );
    while (ob_get_level() > $deOutputLevel) {
      ob_end_clean();
    }
    if (!headers_sent()) {
      http_response_code(500);
      header("Content-Type: application/json; charset=utf-8");
    }
    echo json_encode([
      "ok" => false,
      "code" => "internal_error",
      "message" => "The request could not be completed. Please try again shortly.",
      "request_id" => $deRequestId,
    ]);
  };
  set_exception_handler($deFail);
  register_shutdown_function(static function () use ($deFail): void {
    $last = error_get_last();
    if (
      $last &&
      in_array($last["type"], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)
    ) {
      $deFail(
        new ErrorException("Fatal API failure", 0, $last["type"], $last["file"], $last["line"]),
      );
    }
  });
}
