<?php

declare(strict_types=1);
/** Explicit public origin; never trust arbitrary forwarded-host headers. */
function de_public_origin(): string
{
  $configured = getenv("DRIVEEASE_PUBLIC_ORIGIN");
  if ($configured) {
    $configured = rtrim($configured, "/");
    $parts = parse_url($configured);
    if (
      !$parts ||
      !in_array($parts["scheme"] ?? "", ["https", "http"], true) ||
      empty($parts["host"]) ||
      isset($parts["user"]) ||
      isset($parts["pass"]) ||
      isset($parts["query"]) ||
      isset($parts["fragment"]) ||
      !empty($parts["path"])
    ) {
      throw new RuntimeException("Invalid public origin configuration");
    }
    return $configured;
  }
  return (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off" ? "https://" : "http://") .
    ($_SERVER["HTTP_HOST"] ?? "");
}
function de_secure_cookie(): bool
{
  return str_starts_with(de_public_origin(), "https://");
}
