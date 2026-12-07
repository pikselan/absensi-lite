#pragma once
#include <Preferences.h>
#include <esp_random.h>
#include <algorithm>
#include "../include/DeviceConfig.h"
namespace fw {
class ConfigStore {
 struct Record { uint32_t magic; uint32_t generation; DeviceConfig config; uint32_t checksum; };
 Preferences prefs;
 Record scratchA{},scratchB{}; // Not on the 8 KiB Arduino loop stack.
 uint32_t generation=0;
 int slot=-1;
 bool read(const char* key,Record& r) {
  return prefs.getBytesLength(key)==sizeof r && prefs.getBytes(key,&r,sizeof r)==sizeof r &&
   r.magic==0x41425331 && r.checksum==crc32(&r,offsetof(Record,checksum)) && validConfig(r.config);
 }
public:
 bool begin() { return prefs.begin("absensi",false); }
 bool load(DeviceConfig& c) {
  Record& a=scratchA; Record& b=scratchB;
  bool va=read("cfg0",a),vb=read("cfg1",b);
  if(!va&&!vb) return false;
  slot=vb&&(!va||static_cast<int32_t>(b.generation-a.generation)>0)?1:0;
  const Record& r=slot?b:a; generation=r.generation; c=r.config; return true;
 }
 bool saveVerified(const DeviceConfig& c) {
  if(!validConfig(c)) return false;
  Record& r=scratchA; std::fill_n(reinterpret_cast<unsigned char*>(&r),sizeof r,0); r.magic=0x41425331; r.generation=generation+1; r.config=c;
  r.checksum=crc32(&r,offsetof(Record,checksum)); const int next=slot==0?1:0;
  const char* key=next?"cfg1":"cfg0";
  if(prefs.putBytes(key,&r,sizeof r)!=sizeof r) return false;
  Record& check=scratchB; if(!read(key,check)||memcmp(&r,&check,sizeof r)!=0) return false;
  generation=r.generation; slot=next; return true;
 }
 bool portalPassword(char* out,size_t capacity) {
  String existing=prefs.getString("apkey","");
  if(existing.length()!=20) {
   static const char alphabet[]="ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
   char password[21]; for(int i=0;i<20;++i) password[i]=alphabet[esp_random()%32]; password[20]=0;
   existing=password;
   if(prefs.putString("apkey",existing)!=20) return false;
  }
  if(existing.length()+1>capacity) return false;
  existing.toCharArray(out,capacity);
  return true;
 }
};
}
