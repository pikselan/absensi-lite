#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if ! command -v pio >/dev/null; then
 echo 'Install PlatformIO Core 6.1.18: python3 -m pip install platformio==6.1.18' >&2
 exit 1
fi
pio run -e esp32dev "$@"
