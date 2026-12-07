#pragma once
#include <stdint.h>
// Deterministic host test double, never used by target firmware.
inline uint32_t esp_random() { static uint32_t n=123; n=n*1664525+1013904223; return n; }
