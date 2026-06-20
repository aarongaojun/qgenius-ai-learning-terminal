#!/bin/sh
set -eu

ROOT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)

echo "Checking PHP syntax..."
find "$ROOT_DIR" -name '*.php' -print | while IFS= read -r file; do
  php -l "$file" >/dev/null
  echo "ok: $file"
done

echo "Checking JSON syntax..."
find "$ROOT_DIR/profiles" -name '*.json' -print | while IFS= read -r file; do
  php -r 'json_decode(file_get_contents($argv[1]), true); if (json_last_error()) { fwrite(STDERR, $argv[1] . ": " . json_last_error_msg() . PHP_EOL); exit(1); }' "$file"
  echo "ok: $file"
done

if command -v node >/dev/null 2>&1; then
  echo "Checking JavaScript syntax..."
  node --check "$ROOT_DIR/public/js/terminal.js"
  echo "ok: $ROOT_DIR/public/js/terminal.js"
else
  echo "Skipping JavaScript syntax check: node not found"
fi

echo "All checks passed."
