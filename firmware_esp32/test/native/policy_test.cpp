#include <assert.h>
#include <iostream>
#include "../../include/Policy.h"
#include "../../include/DeviceConfig.h"
#include "../../include/TrustAnchor.h"
#include "../../src/Protocol.h"
using namespace fw;
int main() {
 assert(due(15,0xfffffff0u,31));
 OnlineGate gate; assert(!gate.ready(0,true)); gate.verified(10);
 assert(gate.ready(180010,true)); assert(!gate.ready(180011,true)); assert(!gate.ready(11,false));
 gate.fail(); assert(!gate.ready(11,true));
 ActiveTransaction tx; tx.begin(10); assert(tx.retry(11,true,true)); assert(!tx.retry(12,true,true)); tx.clear(); assert(!tx.active(12));
 tx.begin(10); assert(!tx.retry(18010,true,true)); assert(!tx.retry(11,false,true)); assert(!tx.retry(11,true,false));
 DeviceConfig c{}; strcpy(c.ssid,"lab"); strcpy(c.baseUrl,"https://attendance.example.id/subdir");
 strcpy(c.deviceId,"ESP32_1"); strcpy(c.deviceToken,"test-token"); strcpy(c.displayName,"Pintu"); strcpy(c.rootCa,DEFAULT_ROOT_CA);
 assert(validConfig(c));
 const char* bad[]={"http://x","https://","https://x/","https://user@x","https://x?q=1","https://x/../a","https://x:0","https://x:99999","https://x/a%0d","https://x\\evil"};
 for(auto* s:bad) assert(!validBaseUrl(s));
 assert(validBaseUrl("https://x:8443/subdir"));
 strcpy(c.wifiPassword,"short"); assert(!validConfig(c)); c.wifiPassword[0]=0;
 c.deviceId[1]='\r'; assert(!validConfig(c)); strcpy(c.deviceId,"ESP32_1");
 ApiResult r; r.httpCode=200;
 const char* health=R"({"success":true,"status":"ok","data":{"device_id":"ESP32_1","server_time":"2026-12-06 10:20:30","server_time_iso":"2026-12-06T10:20:30+07:00"}})";
 assert(parseResponse(health,strlen(health),c,"","",r)==Outcome::Valid);
 assert(parseResponse("<html>",6,c,"","",r)==Outcome::Malformed);
 strcpy(c.deviceId,"other"); assert(parseResponse(health,strlen(health),c,"","",r)==Outcome::Malformed); strcpy(c.deviceId,"ESP32_1");
 r.op=Operation::Scan;
 const char* success=R"({"success":true,"status":"success","replayed":true,"data":{"transaction_id":"test-1234","uid":"AABBCCDD","server_time":"2026-12-06 10:20:30","record_id":1,"attendance_type":"check_in","is_late":true,"member":{"full_name":"Budi"}}})";
 assert(parseResponse(success,strlen(success),c,"AABBCCDD","test-1234",r)==Outcome::Valid); assert(r.replayed&&r.late);
 assert(parseResponse(success,strlen(success),c,"BAD","test-1234",r)==Outcome::Malformed);
 assert(parseResponse(success,strlen(success),c,"AABBCCDD","other",r)==Outcome::Malformed);
 for(auto* status:{"duplicate","unknown_card","inactive_card","inactive_member","outside_window","already_checked_in","already_checked_out","invalid"}) {
  char json[1024]; snprintf(json,sizeof json,"{\"success\":false,\"status\":\"%s\",\"data\":{\"transaction_id\":\"test-1234\",\"uid\":\"AABBCCDD\",\"server_time\":\"2026-12-06 10:20:30\",\"record_id\":1,\"attendance_type\":\"unknown\"}}",status);
  assert(parseResponse(json,strlen(json),c,"AABBCCDD","test-1234",r)==Outcome::Valid); assert(!r.success);
 }
 r.httpCode=409; assert(parseResponse(success,strlen(success),c,"AABBCCDD","test-1234",r)==Outcome::Rejected);
 assert(crc32("123456789",9)==0xcbf43926u);
 std::cout<<"PASS: timing wrap, online gate, bounded retry, config/TLS URL guards, CRC, health, all business statuses, replay and response correlation\n";
}
