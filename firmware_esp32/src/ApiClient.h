#pragma once
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <freertos/FreeRTOS.h>
#include <freertos/queue.h>
#include <freertos/task.h>
#include "Protocol.h"
#include "../include/Policy.h"
namespace fw {
struct ApiJob {
 Operation op=Operation::Health; uint32_t generation=0;
 DeviceConfig config; char uid[21]{}; char transactionId[65]{};
};
class BoundedBody : public Stream {
 char body[4097]{}; size_t used=0;
public:
 bool overflow=false;
 using Print::write;
 size_t write(uint8_t c) override { return write(&c,1); }
 size_t write(const uint8_t* p,size_t n) override {
  if(n>4096-used) { overflow=true; return 0; }
  memcpy(body+used,p,n); used+=n; body[used]=0; return n;
 }
 int available() override { return 0; } int read() override { return -1; }
 int peek() override { return -1; } void flush() override {}
 const char* data() const { return body; } size_t size() const { return used; }
};
class ApiClient {
 QueueHandle_t jobs=nullptr,results=nullptr;
 TaskHandle_t task=nullptr;
 ApiJob workerJob;
 static void run(void* arg) {
  auto& self=*static_cast<ApiClient*>(arg);
  // Heap-backed, bounded worker buffers avoid large loop/worker stack copies.
  auto* job=&self.workerJob;
  for(;;) {
   if(xQueueReceive(self.jobs,job,portMAX_DELAY)!=pdTRUE) continue;
   ApiResult result; result.op=job->op; result.generation=job->generation;
   result.outcome=Outcome::Transient;
   if(WiFi.status()==WL_CONNECTED) {
    WiFiClientSecure tls;
    tls.setCACert(job->config.rootCa); tls.setHandshakeTimeout(5);
    tls.setTimeout(4000);
    HTTPClient http;
    http.setConnectTimeout(4000); http.setTimeout(4000);
    http.setReuse(false); http.useHTTP10(true);
    http.setFollowRedirects(HTTPC_DISABLE_FOLLOW_REDIRECTS);
    const char* path=job->op==Operation::Scan?"/api/v1/attendance/scan":
      job->op==Operation::Health?"/api/v1/device/health":"/api/v1/device/heartbeat";
    String url=String(job->config.baseUrl)+path;
    if(http.begin(tls,url)) {
     http.addHeader("Content-Type","application/json"); http.addHeader("Accept","application/json");
     http.addHeader("X-Device-Id",job->config.deviceId); http.addHeader("X-Device-Token",job->config.deviceToken);
     const char* keys[]={"Retry-After","Content-Type"}; http.collectHeaders(keys,2);
     JsonDocument request; request["firmware_version"]=VERSION;
     if(job->op==Operation::Scan) { request["uid"]=job->uid; request["transaction_id"]=job->transactionId; }
     String body; serializeJson(request,body);
     result.httpCode=http.POST(body);
     // HTTP status is authoritative for auth/rate limiting even if an upstream sends HTML.
     if(result.httpCode==401||result.httpCode==403) result.outcome=Outcome::Auth;
     else if(result.httpCode==429) {
      result.outcome=Outcome::RateLimit;
      long seconds=http.header("Retry-After").toInt();
      if(seconds>60) result.retryAfterMs=uint32_t(seconds>3600?3600:seconds)*1000;
     } else if(result.httpCode>=500||result.httpCode<0) result.outcome=Outcome::Transient;
     else if(result.httpCode!=200) result.outcome=Outcome::Rejected;
     else if(http.getSize()>4096) result.outcome=Outcome::Malformed;
     else if(!http.header("Content-Type").startsWith("application/json")) result.outcome=Outcome::Malformed;
     else {
      BoundedBody response;
      const int written=http.writeToStream(&response);
      if(written<0||response.overflow) result.outcome=Outcome::Malformed;
      else result.outcome=parseResponse(response.data(),response.size(),job->config,job->uid,job->transactionId,result);
     }
     http.end();
    }
    tls.stop();
   }
   memset(job,0,sizeof *job);
   xQueueSend(self.results,&result,portMAX_DELAY);
  }
 }
public:
 bool begin() {
  jobs=xQueueCreate(1,sizeof(ApiJob)); results=xQueueCreate(1,sizeof(ApiResult));
  if(!jobs||!results) return false;
  return xTaskCreate(run,"https",14336,this,1,&task)==pdPASS;
 }
 bool submit(const ApiJob& job) { return xQueueSend(jobs,&job,0)==pdTRUE; }
 bool receive(ApiResult& result) { return xQueueReceive(results,&result,0)==pdTRUE; }
};
}
