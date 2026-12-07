<?php
/** Local HTTP test server: reproduce Apache's public/private boundary. */
$root = dirname(__DIR__);
$path = rawurldecode(parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH));
if (str_contains($path, "..") || str_contains($path, "\0")) {
  http_response_code(404);
  exit();
}
if (preg_match('~^/DriveEase/backend/api/(?:auth/)?[a-z-]+\.php$~D', $path)) {
  $file = $root . substr($path, strlen("/DriveEase"));
  if (is_file($file)) {
    require $file;
    return;
  }
}
if (str_starts_with($path, "/DriveEase/frontend/") && !str_contains($path, "uploads/documents/")) {
  $file = realpath($root . substr($path, strlen("/DriveEase")));
  $base = realpath($root . "/frontend");
  $types = [
    "html" => "text/html",
    "css" => "text/css",
    "js" => "application/javascript",
    "png" => "image/png",
    "jpg" => "image/jpeg",
    "jpeg" => "image/jpeg",
    "webp" => "image/webp",
    "svg" => "image/svg+xml",
    "wasm" => "application/wasm",
    "gz" => "application/octet-stream",
  ];
  $ext = $file ? strtolower(pathinfo($file, PATHINFO_EXTENSION)) : "";
  if (
    $file &&
    str_starts_with($file, $base . DIRECTORY_SEPARATOR) &&
    is_file($file) &&
    isset($types[$ext])
  ) {
    header("Content-Type: " . $types[$ext]);
    readfile($file);
    return;
  }
}
http_response_code(404);
header("Content-Type: application/json");
echo json_encode(["message" => "Not found"]);
