#pragma once
#include <stdint.h>
namespace fw {
constexpr uint32_t HEALTH_MS = 20000;
constexpr uint32_t HEARTBEAT_MS = 60000;
constexpr uint32_t STALE_MS = 180000;
constexpr uint32_t RECOVERY_MS = 300000;
constexpr uint32_t BOOT_PORTAL_MS = 90000;
constexpr uint32_t WIFI_TIMEOUT_MS = 20000;
constexpr uint32_t CLOCK_TIMEOUT_MS = 30000;
constexpr uint32_t CANDIDATE_TIMEOUT_MS = 75000;
constexpr uint32_t RESULT_MS = 3500;
constexpr uint32_t ACTIVE_TRANSACTION_MS = 18000;
constexpr uint32_t WORKER_MAX_MS = 20000;
constexpr const char* VERSION = "1.0.0";
inline uint32_t age(uint32_t now,uint32_t then) { return now-then; }
inline bool due(uint32_t now,uint32_t then,uint32_t interval) { return age(now,then)>=interval; }
enum class State { BOOT,INIT_HARDWARE,CHECK_CONFIG,AP_MODE,WIFI_CONNECTING,SERVER_CHECK,
 STANDBY,RFID_READING,ATTENDANCE_REQUEST,ATTENDANCE_RESULT,RECONNECT,ERROR };
class OnlineGate {
 bool verified_=false;
 uint32_t last_=0;
public:
 void verified(uint32_t now) { verified_=true; last_=now; }
 void fail() { verified_=false; }
 bool ready(uint32_t now,bool wifi) const { return wifi && verified_ && age(now,last_)<=STALE_MS; }
};
// ONE volatile in-flight interaction, not a queue. Erase on disconnect/config change/expiry.
class ActiveTransaction {
 bool active_=false; uint8_t retries_=0; uint32_t started_=0;
public:
 void begin(uint32_t now) { active_=true; retries_=0; started_=now; }
 bool active(uint32_t now) const { return active_ && age(now,started_)<ACTIVE_TRANSACTION_MS; }
 bool retry(uint32_t now,bool wifi,bool freshHealth) {
  if (!active(now)||!wifi||!freshHealth||retries_>=1) return false;
  ++retries_; return true;
 }
 void clear() { active_=false; retries_=0; started_=0; }
};
}
