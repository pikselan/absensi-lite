#include <assert.h>
#include <iostream>
#include "../../src/ConfigStore.h"
#include "../../include/TrustAnchor.h"
using namespace fw;
DeviceConfig config(const char* id) {
 DeviceConfig c{}; strcpy(c.ssid,"lab"); strcpy(c.baseUrl,"https://test.example.id"); strcpy(c.deviceId,id);
 strcpy(c.deviceToken,"test-token-not-real"); strcpy(c.displayName,"Pintu"); strcpy(c.rootCa,DEFAULT_ROOT_CA); return c;
}
int main() {
 ConfigStore first; assert(first.begin()); DeviceConfig out{}; assert(!first.load(out));
 auto a=config("A"),b=config("B"),c=config("C");
 assert(first.saveVerified(a));
 ConfigStore reboot; assert(reboot.begin()); assert(reboot.load(out)); assert(!strcmp(out.deviceId,"A"));
 Preferences::failWrite=true; assert(!reboot.saveVerified(b)); Preferences::failWrite=false;
 ConfigStore reboot2; reboot2.begin(); assert(reboot2.load(out)); assert(!strcmp(out.deviceId,"A"));
 Preferences::tearWrite=true; assert(!reboot2.saveVerified(b)); Preferences::tearWrite=false;
 ConfigStore reboot3; reboot3.begin(); assert(reboot3.load(out)); assert(!strcmp(out.deviceId,"A"));
 assert(reboot3.saveVerified(b)); ConfigStore reboot4; reboot4.begin(); assert(reboot4.load(out)); assert(!strcmp(out.deviceId,"B"));
 assert(reboot4.saveVerified(c));
 // Newest cfg0 corruption must fall back to previous valid cfg1.
 Preferences::bytes["cfg0"][50]^=0x80;
 ConfigStore reboot5; reboot5.begin(); assert(reboot5.load(out)); assert(!strcmp(out.deviceId,"B"));
 b.baseUrl[0]=0; assert(!reboot5.saveVerified(b));
 char password[21],again[21]; assert(reboot5.portalPassword(password,sizeof password)); assert(strlen(password)==20);
 assert(reboot5.portalPassword(again,sizeof again)); assert(!strcmp(password,again));
 assert(!reboot5.portalPassword(again,5));
 std::cout<<"PASS: empty NVS, restart, write failure, torn write, verified replacement, CRC fallback, invalid config, persistent AP key\n";
}
