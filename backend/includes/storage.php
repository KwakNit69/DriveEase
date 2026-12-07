<?php
function de_storage_root(): string
{
  return rtrim(getenv("DRIVEEASE_STORAGE_ROOT") ?: dirname(__DIR__) . "/storage", "/\\");
}

/** Set to a persistent public-image directory when the frontend is hosted separately. */
function de_vehicle_storage_root(): string
{
  return rtrim(
    getenv("DRIVEEASE_VEHICLE_STORAGE_ROOT") ?: dirname(__DIR__, 2) . "/frontend/uploads/vehicles",
    "/\\",
  );
}
