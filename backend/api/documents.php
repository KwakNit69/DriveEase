<?php

/** DriveEase documents JSON API. No markup; all UI is in frontend/. */

require_once __DIR__ . "/../includes/auth.php";

require_once __DIR__ . "/../config/database.php";

require_once __DIR__ . "/../includes/driveease-enhancements.php";

require_once __DIR__ . "/../includes/audit-events.php";

require_once __DIR__ . "/../includes/verification.php";

require_once __DIR__ . "/../includes/storage.php";

require_once __DIR__ . "/../includes/bounded-process.php";

if (!isLoggedIn()) {
  http_response_code(401);
  header("Content-Type: application/json");
  exit(json_encode(["message" => "Sign in required"]));
}

header("X-Content-Type-Options: nosniff");

header("Cache-Control: no-store, private");

$role = strtolower(currentUserRole());

$admin = in_array($role, ["administrator", "staff"], true);

$uid = (int) ($_SESSION["user_id"] ?? 0);

function docJson(int $code, array $data): never
{
  header("Content-Type: application/json; charset=utf-8");
  http_response_code($code);
  echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
  exit();
}

function docCustomer(PDO $pdo, int $uid): int
{
  $s = $pdo->prepare("SELECT customer_id FROM customers WHERE user_id=?");
  $s->execute([$uid]);
  return (int) $s->fetchColumn();
}

function docCols(PDO $pdo): array
{
  return $pdo->query("SHOW COLUMNS FROM documents")->fetchAll(PDO::FETCH_COLUMN);
}

function docOrigin(): void
{
  $origin = $_SERVER["HTTP_ORIGIN"] ?? "";
  $scheme = !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off" ? "https" : "http";
  if ($origin !== "" && !hash_equals(de_public_origin(), $origin)) {
    docJson(403, ["message" => "Invalid origin"]);
  }
}

function docToken(): string
{
  if (empty($_SESSION["documents_csrf"])) {
    $_SESSION["documents_csrf"] = bin2hex(random_bytes(32));
  }
  return $_SESSION["documents_csrf"];
}

function docCheckToken(): void
{
  $token = (string) ($_POST["csrf_token"] ?? "");
  if ($token === "" || !hash_equals(docToken(), $token)) {
    docJson(403, ["message" => "Invalid form token"]);
  }
}

function docFileLocation(string $path): ?string
{
  $root = dirname(__DIR__, 2);

  $path = str_replace("\\", "/", $path);

  if (str_contains($path, "\0") || preg_match("~(^/|^[A-Za-z]:|\.\.)~", $path)) {
    return null;
  }

  $path = preg_replace("~^DriveEase/~i", "", $path);

  $dirs = [de_storage_root() . "/documents"];

  if (str_starts_with($path, "uploads/documents/")) {
    $path = substr($path, strlen("uploads/documents/"));
  } elseif (str_starts_with($path, "documents/")) {
    $path = substr($path, strlen("documents/"));
  } else {
    return null;
  }

  foreach ($dirs as $dir) {
    $base = realpath($dir);
    if (!$base) {
      continue;
    }
    $file = realpath($base . "/" . $path);
    if ($file && str_starts_with($file, $base . DIRECTORY_SEPARATOR) && is_file($file)) {
      return $file;
    }
  }

  return null;
}

try {
  $action = (string) ($_GET["action"] ?? "");
  $method = $_SERVER["REQUEST_METHOD"] ?? "GET";

  // OCR is opt-in and never changes customer data or approval status.

  if ($method === "POST" && $action === "ocr") {
    docOrigin();
    docCheckToken();

    $id = filter_var($_POST["document_id"] ?? 0, FILTER_VALIDATE_INT);

    if (!$id) {
      docJson(422, ["message" => "Choose an uploaded document"]);
    }

    $q = $pdo->prepare(
      "SELECT document_id,customer_id,file_path FROM documents WHERE document_id=?",
    );

    $q->execute([$id]);
    $d = $q->fetch(PDO::FETCH_ASSOC);

    if (!$d || (!$admin && (int) $d["customer_id"] !== docCustomer($pdo, $uid))) {
      docJson(404, ["message" => "Document not found"]);
    }

    $file = docFileLocation((string) $d["file_path"]);

    if (!$file) {
      docJson(404, ["message" => "Document file is unavailable"]);
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);

    if (!in_array($mime, ["image/jpeg", "image/png", "image/webp"], true)) {
      docJson(415, [
        "message" => "OCR currently supports JPG, PNG and WEBP. Review PDFs manually.",
      ]);
    }

    if (filesize($file) > 5 * 1024 * 1024) {
      docJson(413, ["message" => "Image exceeds the 5 MB OCR limit"]);
    }

    $dimensions = @getimagesize($file);

    if (!$dimensions || !de_document_image_dimensions((int) $dimensions[0], (int) $dimensions[1])) {
      docJson(413, [
        "message" => "OCR images must be at most 20 megapixels and 10,000 pixels per side",
      ]);
    }

    // Browser mode uses exactly the same ownership, CSRF, MIME and size checks.
    // Never return a filesystem path or send document contents to an OCR service.
    if (($_POST["engine"] ?? "") === "browser") {
      docJson(200, [
        "engine" => "browser",
        "document_id" => (int) $id,
        "file_url" => "/DriveEase/backend/api/documents.php?action=file&id=" . (int) $id,
      ]);
    }

    if (!function_exists("proc_open")) {
      docJson(503, [
        "code" => "ocr_unavailable",
        "message" => "Server OCR is unavailable. Use Read text in the current workspace.",
      ]);
    }

    $configured = trim((string) getenv("DRIVEEASE_TESSERACT"));

    $candidates = array_filter([
      $configured,
      "C:/Program Files/Tesseract-OCR/tesseract.exe",
      "C:/Program Files (x86)/Tesseract-OCR/tesseract.exe",
      "/usr/bin/tesseract",
    ]);

    $binary = null;

    foreach ($candidates as $candidate) {
      if (is_file($candidate) && is_executable($candidate)) {
        $binary = $candidate;
        break;
      }
    }

    if (!$binary) {
      docJson(503, [
        "code" => "ocr_unavailable",
        "message" =>
          "Local OCR is optional. Install Tesseract OCR or set DRIVEEASE_TESSERACT to the executable path.",
      ]);
    }

    $result = de_bounded_process([$binary, $file, "stdout", "-l", "eng"]);

    if ($result["reason"] !== null) {
      docJson(422, [
        "message" => "OCR exceeded its processing limit. Review the original document manually.",
      ]);
    }

    if ($result["exit_code"] !== 0) {
      error_log("DriveEase OCR process failed with exit " . $result["exit_code"]);
      docJson(422, ["message" => "OCR could not read this image. Review it manually."]);
    }

    $text = $result["stdout"];

    $text = trim((string) $text);

    if ($text === "") {
      docJson(200, [
        "text" => "",
        "message" => "No readable text was detected. Review the original image manually.",
      ]);
    }

    docJson(200, [
      "text" => mb_substr($text, 0, 12000),
      "message" =>
        "Suggested text only. Check it against the original ID before taking any action.",
    ]);
  }

  if ($method === "GET" && $action === "file") {
    $id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
    if (!$id) {
      http_response_code(404);
      exit();
    }

    $s = $pdo->prepare(
      "SELECT document_id,customer_id,document_name,file_path FROM documents WHERE document_id=?",
    );
    $s->execute([$id]);
    $d = $s->fetch(PDO::FETCH_ASSOC);

    if (!$d || (!$admin && (int) $d["customer_id"] !== docCustomer($pdo, $uid))) {
      http_response_code(404);
      exit();
    }

    $file = docFileLocation((string) $d["file_path"]);
    if (!$file) {
      http_response_code(404);
      exit();
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);

    if (!in_array($mime, ["application/pdf", "image/jpeg", "image/png", "image/webp"], true)) {
      http_response_code(415);
      exit();
    }

    header("Content-Type: " . $mime);
    header('Content-Disposition: inline; filename="document"');
    header("Content-Length: " . filesize($file));
    header("X-Content-Type-Options: nosniff");
    readfile($file);
    exit();
  }

  if ($method === "GET") {
    $customerId = $admin ? 0 : docCustomer($pdo, $uid);

    $sql =
      'SELECT d.document_id,d.customer_id,d.document_type,d.document_name,d.status,d.created_at,d.reservation_id, CONCAT(u.first_name," ",u.last_name) customer_name FROM documents d JOIN customers c ON c.customer_id=d.customer_id JOIN users u ON u.user_id=c.user_id';

    $params = [];
    if (!$admin) {
      $sql .= " WHERE d.customer_id=?";
      $params[] = $customerId;
    }
    $sql .= " ORDER BY d.created_at DESC,d.document_id DESC LIMIT 300";

    $q = $pdo->prepare($sql);
    $q->execute($params);

    $items = $q->fetchAll(PDO::FETCH_ASSOC);

    foreach ($items as &$item) {
      $profile = $pdo->prepare(
        "SELECT u.first_name,u.last_name,c.date_of_birth,c.driver_license_no,c.license_expiry FROM customers c JOIN users u ON u.user_id=c.user_id WHERE c.customer_id=?",
      );
      $profile->execute([$item["customer_id"]]);
      $item["review_fingerprint"] = de_identity_fingerprint($profile->fetch());
    }
    unset($item);

    docJson(200, ["items" => $items, "csrf_token" => docToken(), "can_review" => $admin]);
  }

  if ($method !== "POST") {
    header("Allow: GET, POST");
    docJson(405, ["message" => "Method not allowed"]);
  }

  docOrigin();
  docCheckToken();
  $action = (string) ($_POST["action"] ?? "");

  if ($action === "review") {
    if (!$admin) {
      docJson(403, ["message" => "Not authorized"]);
    }

    $id = filter_var($_POST["document_id"] ?? 0, FILTER_VALIDATE_INT);
    $status = (string) ($_POST["status"] ?? "");

    if (!$id || !in_array($status, ["Approved", "Rejected"], true)) {
      docJson(422, ["message" => "Invalid document or review status"]);
    }

    $reason = trim((string) ($_POST["reason"] ?? ""));
    if (strlen($reason) > 1000 || ($status === "Rejected" && strlen($reason) < 5)) {
      docJson(422, ["message" => "Provide a rejection reason of 5–1000 characters"]);
    }

    $pdo->beginTransaction();

    $s = $pdo->prepare(
      "SELECT d.status,d.document_type,c.user_id,u.first_name,u.last_name,c.date_of_birth,c.driver_license_no,c.license_expiry FROM documents d JOIN customers c ON c.customer_id=d.customer_id JOIN users u ON u.user_id=c.user_id WHERE d.document_id=? FOR UPDATE",
    );
    $s->execute([$id]);
    $item = $s->fetch(PDO::FETCH_ASSOC);
    if (!$item) {
      $pdo->rollBack();
      docJson(404, ["message" => "Document not found"]);
    }

    if (
      !hash_equals(de_identity_fingerprint($item), (string) ($_POST["review_fingerprint"] ?? ""))
    ) {
      $pdo->rollBack();
      docJson(409, [
        "message" =>
          "Identity information changed. Reload and review the current profile before deciding.",
      ]);
    }

    if (
      $status === "Approved" &&
      $item["document_type"] === "Driver License" &&
      (empty($item["driver_license_no"]) ||
        empty($item["date_of_birth"]) ||
        empty($item["license_expiry"]) ||
        $item["license_expiry"] < date("Y-m-d"))
    ) {
      $pdo->rollBack();
      docJson(422, [
        "message" =>
          "Record a license number, birth date and valid expiration date before approval",
      ]);
    }

    $cols = docCols($pdo);
    $sets = ["status=?"];
    $args = [$status];

    if (in_array("verified_by", $cols, true)) {
      $sets[] = "verified_by=?";
      $args[] = $uid;
    }

    if (in_array("verified_at", $cols, true)) {
      $sets[] = "verified_at=NOW()";
    }

    if (in_array("updated_at", $cols, true)) {
      $sets[] = "updated_at=NOW()";
    }

    if (in_array("remarks", $cols, true)) {
      $sets[] = "remarks=?";
      $args[] = $reason ?: null;
    }

    $args[] = $id;
    $pdo
      ->prepare("UPDATE documents SET " . implode(",", $sets) . " WHERE document_id=?")
      ->execute($args);

    driveease_audit(
      $pdo,
      $uid,
      "document." . strtolower($status),
      "document",
      (int) $id,
      "Identification document reviewed: " . $status,
    );

    if ($item["status"] !== $status) {
      de_notify(
        $pdo,
        (int) $item["user_id"],
        "Document " . $status,
        "Your " .
          $item["document_type"] .
          " was " .
          $status .
          "." .
          ($reason !== "" ? " Reason: " . $reason : ""),
        "Document",
        (int) $id,
      );
    }

    $pdo->commit();

    docJson(200, ["message" => "Document " . $status]);
  }

  if ($action === "upload") {
    if ($admin) {
      docJson(403, ["message" => "Only customers upload from this form"]);
    }

    $cid = docCustomer($pdo, $uid);
    if (!$cid) {
      docJson(403, ["message" => "Customer profile not found"]);
    }

    $type = (string) ($_POST["document_type"] ?? "");

    if (
      !in_array(
        $type,
        [
          "Driver License",
          "Valid ID",
          "Rental Agreement",
          "Insurance",
          "Proof of Payment",
          "Other",
        ],
        true,
      )
    ) {
      docJson(422, ["message" => "Invalid document type"]);
    }

    $rid = filter_var($_POST["reservation_id"] ?? 0, FILTER_VALIDATE_INT) ?: 0;

    if ($rid) {
      $s = $pdo->prepare("SELECT 1 FROM reservations WHERE reservation_id=? AND customer_id=?");
      $s->execute([$rid, $cid]);
      if (!$s->fetchColumn()) {
        docJson(422, ["message" => "Invalid reservation"]);
      }
    }

    $file = $_FILES["document"] ?? null;
    if (!$file || $file["error"] !== UPLOAD_ERR_OK || !is_uploaded_file($file["tmp_name"])) {
      docJson(422, ["message" => "Select a valid file"]);
    }

    if ($file["size"] <= 0 || $file["size"] > 5 * 1024 * 1024) {
      docJson(422, ["message" => "Maximum upload size: 5 MB"]);
    }

    $types = [
      "application/pdf" => "pdf",
      "image/jpeg" => "jpg",
      "image/png" => "png",
      "image/webp" => "webp",
    ];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file["tmp_name"]);

    if (!isset($types[$mime])) {
      docJson(422, ["message" => "Only PDF, JPEG, PNG or WEBP files are allowed"]);
    }

    if ($mime !== "application/pdf") {
      $dimensions = @getimagesize($file["tmp_name"]);

      if (
        !$dimensions ||
        !de_document_image_dimensions((int) $dimensions[0], (int) $dimensions[1])
      ) {
        docJson(422, [
          "message" => "Images must be at most 20 megapixels and 10,000 pixels per side",
        ]);
      }
    }

    $dir = de_storage_root() . "/documents/customer_" . $cid;

    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
      throw new RuntimeException("Storage directory unavailable");
    }

    $stored = "doc_" . bin2hex(random_bytes(16)) . "." . $types[$mime];
    $target = $dir . "/" . $stored;

    if (!move_uploaded_file($file["tmp_name"], $target)) {
      throw new RuntimeException("Unable to save upload");
    }

    $relative = "uploads/documents/customer_" . $cid . "/" . $stored;

    $pdo->beginTransaction();

    try {
      $cols = docCols($pdo);
      $fields = [
        "customer_id" => $cid,
        "document_type" => $type,
        "document_name" => mb_substr(basename($file["name"]), 0, 200),
        "file_name" => mb_substr(basename($file["name"]), 0, 200),
        "file_path" => $relative,
        "file_type" => $mime,
        "file_size" => (int) $file["size"],
        "status" => "Pending",
        "uploaded_by" => $uid,
        "upload_date" => date("Y-m-d H:i:s"),
      ];

      if ($rid) {
        $fields["reservation_id"] = $rid;
      } elseif (in_array("reservation_id", $cols, true)) {
        $fields["reservation_id"] = null;
      }

      $fields = array_intersect_key($fields, array_flip($cols));

      $q = $pdo->prepare(
        "INSERT INTO documents (" .
          implode(",", array_keys($fields)) .
          ") VALUES (" .
          implode(",", array_fill(0, count($fields), "?")) .
          ")",
      );
      $q->execute(array_values($fields));
      $id = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
      @unlink($target);
      throw $e;
    }

    de_notify_admin_documents(
      $pdo,
      "New Customer Document",
      "New " . $type . " document uploaded for review.",
      $id,
    );

    driveease_audit(
      $pdo,
      $uid,
      "document.uploaded",
      "document",
      $id,
      "Customer uploaded a document for review",
    );

    $pdo->commit();

    docJson(201, ["message" => "Document uploaded for review", "id" => $id]);
  }

  docJson(400, ["message" => "Unknown action"]);
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  if (isset($target) && is_file($target)) {
    @unlink($target);
  }
  error_log("DriveEase documents: " . $e->getMessage());
  docJson(500, ["message" => "Document operation failed; check your local PHP error log"]);
}
