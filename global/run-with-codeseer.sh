#!/usr/bin/env bash
#
# Run PHP with CodeSeer global include prepended (no php.ini change).
# Usage: run-with-codeseer.sh [php-args...]
# Example: run-with-codeseer.sh -r "cs('hello');"
#          run-with-codeseer.sh script.php
#
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PREPEND="${SCRIPT_DIR}/codeseer-global.php"
if [[ ! -f "$PREPEND" ]]; then
  echo "CodeSeer global file not found: $PREPEND" >&2
  exit 1
fi
exec php -d "auto_prepend_file=$PREPEND" "$@"
