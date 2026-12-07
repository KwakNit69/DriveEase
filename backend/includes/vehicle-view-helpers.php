<?php

/** Resolve legacy vehicle image paths to safe frontend URLs. */
if (!function_exists("vehicleImageUrl")) {
  function vehicleImageUrl($imagePath): string
  {
    $path = str_replace("\\", "/", trim((string) ($imagePath ?? "")));
    $path = ltrim($path, "/");

    if (!preg_match("~^(?:uploads/vehicles/|assets/uploads/vehicles/)[a-zA-Z0-9_.-]+$~D", $path)) {
      return "";
    }

    return "/DriveEase/frontend/" . $path;
  }
}

if (!function_exists("getStatusClass")) {
  function getStatusClass(string $status): string
  {
    return "status-" . strtolower(preg_replace("/[^a-z0-9]+/i", "-", trim($status)));
  }
}

if (!function_exists("getVehicleStatusClass")) {
  function getVehicleStatusClass(string $status): string
  {
    return getStatusClass($status);
  }
}
