<?php

declare(strict_types=1);
/** Money enters as decimal text; arithmetic uses integer centavos. */
function de_cents(string|int $value): int
{
  if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', (string) $value, $m)) {
    throw new InvalidArgumentException("Invalid monetary amount");
  }
  return (int) $m[1] * 100 + (int) str_pad($m[2] ?? "", 2, "0");
}
function de_decimal(int $cents): string
{
  return ($cents < 0 ? "-" : "") .
    intdiv(abs($cents), 100) .
    "." .
    str_pad((string) (abs($cents) % 100), 2, "0", STR_PAD_LEFT);
}
