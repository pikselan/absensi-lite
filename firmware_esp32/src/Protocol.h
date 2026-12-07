#pragma once
#include <ArduinoJson.h>
#include "../include/DeviceConfig.h"
namespace fw {
enum class Operation : uint8_t { Health,Heartbeat,Scan };
enum class Outcome : uint8_t { Valid,Auth,RateLimit,Transient,Rejected,Malformed };
struct ApiResult {
 Operation op=Operation::Health; Outcome outcome=Outcome::Malformed;
 uint32_t generation=0; int httpCode=0; uint32_t retryAfterMs=60000;
 char status[33]{}; char member[65]{}; char attendanceType[16]{};
 char serverTime[20]{}; char serverIso[40]{}; char transactionId[65]{};
 bool success=false,late=false,replayed=false;
};
inline bool dateShape(const char* s) {
 if(!s||strlen(s)!=19) return false;
 for(int i=0;i<19;++i) {
  if(i==4||i==7) { if(s[i]!='-') return false; }
  else if(i==10) { if(s[i]!=' ') return false; }
  else if(i==13||i==16) { if(s[i]!=':') return false; }
  else if(s[i]<'0'||s[i]>'9') return false;
 }
 return true;
}
inline bool businessStatus(const char* s) {
 const char* known[]={"success","duplicate","unknown_card","inactive_card","inactive_member","outside_window","already_checked_in","already_checked_out","invalid"};
 for(const auto* v:known) if(!strcmp(s,v)) return true;
 return false;
}
inline Outcome parseResponse(const char* body,size_t length,const DeviceConfig& c,const char* uid,const char* tid,ApiResult& r) {
 JsonDocument doc;
 if(deserializeJson(doc,body,length,DeserializationOption::NestingLimit(6))||!doc.is<JsonObject>()) return Outcome::Malformed;
 if(!doc["success"].is<bool>()||!doc["status"].is<const char*>()) return Outcome::Malformed;
 const char* status=doc["status"].as<const char*>();
 snprintf(r.status,sizeof r.status,"%s",status);
 if(r.httpCode==401||r.httpCode==403) return Outcome::Auth;
 if(r.httpCode==429) return Outcome::RateLimit;
 if(r.httpCode>=500) return Outcome::Transient;
 if(r.httpCode!=200) return Outcome::Rejected;
 r.success=doc["success"].as<bool>();
 JsonVariant data=doc["data"];
 const char* server=data["server_time"]|"";
 if(!dateShape(server)) return Outcome::Malformed;
 snprintf(r.serverTime,sizeof r.serverTime,"%s",server);
 if(r.op!=Operation::Scan) {
  const char* iso=data["server_time_iso"]|"";
  if(!r.success||strcmp(status,"ok")||strcmp(data["device_id"]|"",c.deviceId)||strlen(iso)<25||strlen(iso)>=sizeof r.serverIso||iso[10]!='T') return Outcome::Malformed;
  snprintf(r.serverIso,sizeof r.serverIso,"%s",iso);
 } else {
  if(!businessStatus(status)||r.success!=(strcmp(status,"success")==0)||strcmp(data["uid"]|"",uid)||strcmp(data["transaction_id"]|"",tid)||!data["record_id"].is<int64_t>()||data["record_id"].as<int64_t>()<=0) return Outcome::Malformed;
  const char* kind=data["attendance_type"]|"";
  if(strcmp(kind,"check_in")&&strcmp(kind,"check_out")&&strcmp(kind,"unknown")) return Outcome::Malformed;
  snprintf(r.attendanceType,sizeof r.attendanceType,"%s",kind);
  snprintf(r.transactionId,sizeof r.transactionId,"%s",tid);
  snprintf(r.member,sizeof r.member,"%s",data["member"]["full_name"]|"");
  r.late=data["is_late"]|false; r.replayed=doc["replayed"]|false;
 }
 return Outcome::Valid;
}
}
