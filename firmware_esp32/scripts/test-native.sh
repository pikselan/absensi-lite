#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
JSON_INCLUDE="${ARDUINOJSON_INCLUDE:-../.cache/esp32/libs/ArduinoJson-7.4.3/src}"
if [[ ! -f "$JSON_INCLUDE/ArduinoJson.h" ]]; then
 echo 'Set ARDUINOJSON_INCLUDE to ArduinoJson 7.4.3 src directory' >&2; exit 1
fi
mkdir -p .build
g++ -std=c++17 -Wall -Wextra -Werror -pedantic -fsanitize=address,undefined -g \
 -I"$JSON_INCLUDE" test/native/policy_test.cpp -o .build/policy-test
.build/policy-test
g++ -std=c++17 -Wall -Wextra -Werror -pedantic -fsanitize=address,undefined -g \
 -Itest/native/fakes test/native/config_store_test.cpp -o .build/config-store-test
.build/config-store-test
