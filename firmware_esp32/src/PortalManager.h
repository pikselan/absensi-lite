#pragma once
#include <WebServer.h>
#include <esp_random.h>
#include "../include/Policy.h"
#include <atomic>
#include <freertos/FreeRTOS.h>
#include <freertos/semphr.h>
#include <freertos/task.h>
#include "../include/DeviceConfig.h"
#include "../include/TrustAnchor.h"
namespace fw {
class PortalManager {
 WebServer server{80};
 char password[21]{}; char csrf[33]{}; char apName[33]{};
 std::atomic<bool> running{false};
 bool pending=false;
 SemaphoreHandle_t mutex=nullptr;
 TaskHandle_t task=nullptr;
 uint32_t lastAttempt=0;
 DeviceConfig candidate;
 char message[192]="Siap menerima konfigurasi.";
 static void serve(void* arg) {
  auto& self=*static_cast<PortalManager*>(arg);
  bool listening=false;
  for(;;) {
   const bool wanted=self.running.load();
   if(wanted&&!listening) { self.server.begin(); listening=true; }
   if(!wanted&&listening) { self.server.stop(); listening=false; }
   if(listening) self.server.handleClient();
   vTaskDelay(pdMS_TO_TICKS(2));
  }
 }
 String escape(const char* raw) {
  String out;
  for(const char* p=raw;*p;++p) {
   switch(*p) { case '&': out+="&amp;";break; case '<':out+="&lt;";break;
    case '>':out+="&gt;";break;case '"':out+="&quot;";break;case '\'':out+="&#39;";break;default:out+=*p; }
  }
  return out;
 }
 void headers() {
  server.sendHeader("Cache-Control","no-store");
  server.sendHeader("X-Frame-Options","DENY");
  server.sendHeader("X-Content-Type-Options","nosniff");
  server.sendHeader("Content-Security-Policy","default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
 }
 bool authorized() {
  headers();
  // Portal only accepts AP-subnet clients, never upstream STA clients.
  if(server.client().localIP()!=WiFi.softAPIP()) { server.send(403,"text/plain","AP saja"); return false; }
  if(!server.authenticate("admin",password)) { server.requestAuthentication(DIGEST_AUTH,"Absensi Setup"); return false; }
  return true;
 }
 void page() {
  if(!authorized()) return;
  String html=F("<!doctype html><html lang='id'><meta name='viewport' content='width=device-width,initial-scale=1'><meta charset='utf-8'><title>Pengaturan Absensi</title><style>body{font:16px system-ui;background:#eef2f6;color:#172337;max-width:600px;margin:32px auto;padding:16px}form{background:white;padding:24px;border-radius:16px}input,textarea,button{box-sizing:border-box;width:100%;padding:12px;margin:6px 0 18px;border:1px solid #bbc6d3;border-radius:8px}button{background:#1255a0;color:white}small{display:block}</style><h1>Pengaturan ESP32</h1><p>");
  char statusText[192];
  xSemaphoreTake(mutex,portMAX_DELAY); snprintf(statusText,sizeof statusText,"%s",message); xSemaphoreGive(mutex);
  html+=escape(statusText);
  html+=F("</p><p>Isi ulang seluruh kredensial. Konfigurasi lama dipertahankan sampai Wi-Fi dan health server baru lolos.</p><form method='post' action='/save' autocomplete='off'><input type='hidden' name='csrf' value='");
  html+=csrf; html+=F("'><label>Nama LCD<input name='name' maxlength='40' required></label><label>SSID Wi-Fi<input name='ssid' maxlength='32' required></label><label>Password Wi-Fi (kosong untuk jaringan terbuka)<input type='password' name='wifi' maxlength='63'></label><label>URL dasar server HTTPS<input name='url' type='url' placeholder='https://absensi.example.id' maxlength='160' required></label><small>Tanpa / terakhir dan tanpa /api/v1. Subdirektori instalasi boleh.</small><label>Device ID<input name='id' maxlength='64' required></label><label>Device Token<input type='password' name='token' maxlength='128' required></label><label>Root CA PEM (kosong = ISRG Root X1)<textarea name='ca' maxlength='4096' rows='5'></textarea></label><button>Uji dan simpan jika valid</button></form><p>Username: admin. Password sama dengan kunci AP di LCD. Refresh halaman untuk status. Tidak ada token ditampilkan ulang.</p></html>");
  server.send(200,"text/html; charset=utf-8",html);
 }
 bool field(const char* name,char* out,size_t size) {
  String value=server.arg(name);
  if(value.length()>=size) return false;
  value.toCharArray(out,size); return true;
 }
 void save() {
  if(!authorized()) return;
  if(server.arg("csrf")!=csrf) { server.send(403,"text/plain","Form kedaluwarsa"); return; }
  xSemaphoreTake(mutex,portMAX_DELAY); const bool waiting=pending; xSemaphoreGive(mutex);
  if(waiting||!due(millis(),lastAttempt,10000)) { server.send(429,"text/plain","Tunggu sebelum mencoba lagi"); return; }
  if(server.header("Content-Length").toInt()>7000) { server.send(413,"text/plain","Form terlalu besar"); return; }
  DeviceConfig next{};
  bool ok=field("ssid",next.ssid,sizeof next.ssid)&&field("wifi",next.wifiPassword,sizeof next.wifiPassword)&&
   field("url",next.baseUrl,sizeof next.baseUrl)&&field("id",next.deviceId,sizeof next.deviceId)&&
   field("token",next.deviceToken,sizeof next.deviceToken)&&field("name",next.displayName,sizeof next.displayName)&&field("ca",next.rootCa,sizeof next.rootCa);
  if(!next.rootCa[0]) snprintf(next.rootCa,sizeof next.rootCa,"%s",DEFAULT_ROOT_CA);
  if(!ok||!validConfig(next)) { server.send(422,"text/plain","Input tidak valid. Periksa panjang field, HTTPS, ID, password dan CA PEM."); return; }
  xSemaphoreTake(mutex,portMAX_DELAY); candidate=next; pending=true; xSemaphoreGive(mutex);
  lastAttempt=millis(); status("Menguji kandidat. Refresh halaman setelah sekitar 75 detik.");
  server.send(202,"text/plain; charset=utf-8","Pengujian dimulai. Kembali/refresh halaman untuk hasil. Konfigurasi lama belum diubah.");
 }
public:
 bool begin(const char* key) {
  mutex=xSemaphoreCreateMutex(); if(!mutex) return false;
  snprintf(password,sizeof password,"%s",key);
  uint64_t id=ESP.getEfuseMac(); snprintf(apName,sizeof apName,"Absensi-%06lX",static_cast<unsigned long>(id&0xffffff));
  for(int i=0;i<16;++i) snprintf(csrf+i*2,3,"%02x",unsigned(esp_random()&255));
  const char* keys[]={"Content-Length"}; server.collectHeaders(keys,1);
  server.on("/",HTTP_GET,[this](){page();}); server.on("/save",HTTP_POST,[this](){save();});
  server.onNotFound([this](){ if(authorized()) server.send(404,"text/plain","Tidak ditemukan"); });
  return xTaskCreate(serve,"portal",12288,this,1,&task)==pdPASS;
 }
 bool start() {
  if(running) return true;
  WiFi.mode(WIFI_AP_STA);
  IPAddress ip(192,168,4,1),mask(255,255,255,0);
  if(!WiFi.softAPConfig(ip,ip,mask)||!WiFi.softAP(apName,password,1,false,2)) return false;
  running.store(true); return true;
 }
 void stop() { if(running.exchange(false)) { WiFi.softAPdisconnect(true); WiFi.mode(WIFI_STA); } }
 void tick() {} // HTTP parsing runs on its own bounded-stack task, never in loop().
 bool take(DeviceConfig& c) {
  xSemaphoreTake(mutex,portMAX_DELAY);
  const bool ready=pending;
  if(ready) { c=candidate; memset(&candidate,0,sizeof candidate); pending=false; }
  xSemaphoreGive(mutex); return ready;
 }
 bool active() const { return running; }
 const char* name() const { return apName; }
 const char* key() const { return password; }
 void status(const char* s) { xSemaphoreTake(mutex,portMAX_DELAY); snprintf(message,sizeof message,"%s",s); xSemaphoreGive(mutex); }
};
}
