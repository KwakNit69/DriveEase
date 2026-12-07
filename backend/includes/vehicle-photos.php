<?php
require_once __DIR__ . "/storage.php";
/** Validate the entire batch before the caller opens its transaction. */
function de_vehicle_photo_uploads(array $files): array
{
  $uploads = [];
  foreach (
    [
      "photo_front" => "Front",
      "photo_side" => "Side",
      "photo_interior" => "Interior",
      "vehicle_image" => "Other",
    ]
    as $field => $view
  ) {
    if (!isset($files[$field])) {
      continue;
    }
    $f = $files[$field];
    if (!is_array($f) || !isset($f["error"]) || is_array($f["error"])) {
      throw new DomainException("Choose one photo for each view");
    }
    if ($f["error"] === UPLOAD_ERR_NO_FILE) {
      continue;
    }
    if ($f["error"] !== UPLOAD_ERR_OK) {
      throw new DomainException(
        $view . " photo could not upload. Choose a smaller image and try again.",
      );
    }
    $mb = $view === "Other" ? 5 : 2;
    if (($f["size"] ?? 0) <= 0 || $f["size"] > $mb * 1024 * 1024) {
      throw new DomainException($view . " photo must be " . $mb . " MB or less");
    }
    if (!is_string($f["tmp_name"] ?? null) || !is_uploaded_file($f["tmp_name"])) {
      throw new DomainException("Invalid uploaded photo");
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f["tmp_name"]);
    $extensions = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
    $size = @getimagesize($f["tmp_name"]);
    if (!isset($extensions[$mime]) || !$size || $size[0] * $size[1] > 40000000) {
      throw new DomainException(
        $view . " photo must be a valid JPG, PNG or WEBP image (up to 40 megapixels)",
      );
    }
    $uploads[] = ["view" => $view, "tmp" => $f["tmp_name"], "extension" => $extensions[$mime]];
  }
  return $uploads;
}
function de_vehicle_photo_cleanup(array $paths): void
{
  foreach ($paths as $p) {
    if (is_file($p)) {
      @unlink($p);
    }
  }
}
/** Caller holds transaction; lock the car to serialize cover-photo changes. */
function de_vehicle_photo_store(PDO $pdo, int $id, array $uploads, array &$stored): void
{
  if (!$uploads) {
    return;
  }
  $dir = de_vehicle_storage_root();
  if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
    throw new RuntimeException("Photo storage unavailable");
  }
  $q = $pdo->prepare("SELECT image_path FROM vehicles WHERE vehicle_id=? FOR UPDATE");
  $q->execute([$id]);
  $cover = $q->fetchColumn();
  if ($cover === false) {
    throw new DomainException("Vehicle not found");
  }
  foreach ($uploads as $u) {
    $filename = "vehicle_" . $id . "_" . bin2hex(random_bytes(12)) . "." . $u["extension"];
    $dest = $dir . "/" . $filename;
    if (!move_uploaded_file($u["tmp"], $dest)) {
      throw new RuntimeException("Unable to store vehicle photo");
    }
    $stored[] = $dest;
    $path = "uploads/vehicles/" . $filename;
    $primary = $u["view"] === "Front" || !$cover || $u["view"] === "Other";
    if ($primary) {
      $pdo->prepare("UPDATE vehicle_images SET is_primary=0 WHERE vehicle_id=?")->execute([$id]);
      $pdo->prepare("UPDATE vehicles SET image_path=? WHERE vehicle_id=?")->execute([$path, $id]);
      $cover = $path;
    }
    $pdo
      ->prepare(
        "INSERT INTO vehicle_images(vehicle_id,image_path,is_primary,photo_view) VALUES(?,?,?,?)",
      )
      ->execute([$id, $path, $primary ? 1 : 0, $u["view"]]);
  }
}
/** Latest photo of each view for the catalog; retain prior uploads as history. */
function de_vehicle_photo_catalog(PDO $pdo, array $vehicles): array
{
  if (!$vehicles) {
    return [];
  }
  $ids = array_map(fn($v) => (int) $v["vehicle_id"], $vehicles);
  $q = $pdo->prepare(
    "SELECT vehicle_id,image_id,image_path,photo_view,is_primary FROM vehicle_images WHERE vehicle_id IN (" .
      implode(",", array_fill(0, count($ids), "?")) .
      ") ORDER BY image_id DESC",
  );
  $q->execute($ids);
  $photos = [];
  foreach ($q as $r) {
    if (preg_match('~^uploads/vehicles/[a-zA-Z0-9_.-]+$~D', $r["image_path"])) {
      $photos[$r["vehicle_id"]][$r["photo_view"]] ??= $r;
    }
  }
  foreach ($vehicles as &$v) {
    $v["photos"] = [];
    foreach (["Front", "Side", "Interior", "Other"] as $view) {
      if (isset($photos[$v["vehicle_id"]][$view])) {
        $v["photos"][] = $photos[$v["vehicle_id"]][$view];
      }
    }
  }
  return $vehicles;
}
