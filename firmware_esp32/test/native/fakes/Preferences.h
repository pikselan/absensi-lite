#pragma once
// Host-only in-memory Preferences double. Never included by Arduino/PlatformIO build.
#include <string>
#include <map>
#include <vector>
#include <stdint.h>
#include <cstring>
class String {
 std::string s;
public:
 String(const char* p=""):s(p){} String(const std::string& p):s(p){}
 size_t length() const { return s.size(); }
 void toCharArray(char* out,size_t cap) const { if(cap) { auto n=s.copy(out,cap-1); out[n]=0; } }
 const char* c_str() const { return s.c_str(); }
};
class Preferences {
public:
 inline static std::map<std::string,std::vector<uint8_t>> bytes;
 inline static std::map<std::string,std::string> strings;
 inline static bool failWrite=false,tearWrite=false;
 bool begin(const char*,bool) { return true; }
 size_t getBytesLength(const char* key) { return bytes[key].size(); }
 size_t getBytes(const char* key,void* out,size_t size) { auto& b=bytes[key]; if(b.size()!=size) return 0; memcpy(out,b.data(),size); return size; }
 size_t putBytes(const char* key,const void* data,size_t size) {
  if(failWrite) return 0;
  const auto* p=static_cast<const uint8_t*>(data);
  bytes[key]=std::vector<uint8_t>(p,p+(tearWrite?size/2:size)); return tearWrite?size/2:size;
 }
 String getString(const char* key,const char* fallback) { return strings.count(key)?String(strings[key]):String(fallback); }
 size_t putString(const char* key,const String& s) { if(failWrite) return 0; strings[key]=s.c_str(); return s.length(); }
};
