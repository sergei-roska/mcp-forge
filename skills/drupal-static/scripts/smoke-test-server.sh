#!/usr/bin/env bash
# Smoke test script for drupal-static MCP server
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SERVER_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)/drupal-static"

echo "=== Running drupal-static smoke tests ==="
if [[ -f "$SERVER_DIR/tests/run_smoke_tests.php" ]]; then
  php "$SERVER_DIR/tests/run_smoke_tests.php"
  echo "PASS: Smoke tests completed successfully."
else
  echo "WARN: Smoke test script not found at $SERVER_DIR/tests/run_smoke_tests.php"
  exit 1
fi
