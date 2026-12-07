#pragma once
#include <stdint.h>
#include <stddef.h>
#include <string.h>
#include <stdio.h>
#include <ctype.h>
namespace fw {
struct DeviceConfig {
 char ssid[33]{}; char wifiPassword[65]{}; char baseUrl[161]{};
 char deviceId[65]{}; char deviceToken[129]{}; char displayName[41]{};
 char rootCa[4097]{};
};
inline bool cleanText(const char* s,size_t capacity,bool allowNewlines=false) {
 const size_t len=strnlen(s,capacity);
 if (len==capacity) return false;
 for(size_t i=0;i<len;++i) {
  const unsigned char c=s[i];
  if(c<32 && !(allowNewlines&&(c=='\n'||c=='\r'))) return false;
  if(c==127) return false;
 }
 return true;
}
inline bool validBaseUrl(const char* url) {
 const size_t n=strnlen(url,161);
 if(n<9||n>=161||strncmp(url,"https://",8)!=0||url[n-1]=='/') return false;
 const char* host=url+8; const char* slash=strchr(host,'/');
 const size_t hostLen=slash?size_t(slash-host):strlen(host);
 if(!hostLen||hostLen>120||host[0]=='.'||host[hostLen-1]=='.') return false;
 for(size_t i=8;i<n;++i) {
  const unsigned char c=url[i];
  if(c<=32||c>=127||c=='@'||c=='?'||c=='#'||c=='\\'||c=='%'||c=='\''||c=='"'||c=='<'||c=='>') return false;
 }
 const char* colon=static_cast<const char*>(memchr(host,':',hostLen));
 size_t domainLen=colon?size_t(colon-host):hostLen;
 if(!domainLen) return false;
 for(size_t i=0;i<domainLen;++i) if(!isalnum(static_cast<unsigned char>(host[i]))&&host[i]!='-'&&host[i]!='.') return false;
 if(colon) {
  unsigned port=0; const size_t start=size_t(colon-host)+1;
  if(start>=hostLen||hostLen-start>5) return false;
  for(size_t i=start;i<hostLen;++i) { if(!isdigit(static_cast<unsigned char>(host[i]))) return false; port=port*10+unsigned(host[i]-'0'); }
  if(!port||port>65535) return false;
 }
 if(slash&&(strstr(slash,"..")||strstr(slash,"//"))) return false;
 return true;
}
inline bool validConfig(const DeviceConfig& c) {
 if(!cleanText(c.ssid,sizeof c.ssid)||!c.ssid[0]||!cleanText(c.wifiPassword,sizeof c.wifiPassword)) return false;
 size_t pass=strlen(c.wifiPassword);
 if(pass && (pass<8||pass>63)) return false;
 if(!validBaseUrl(c.baseUrl)||!cleanText(c.deviceId,sizeof c.deviceId)||!c.deviceId[0]||!cleanText(c.deviceToken,sizeof c.deviceToken)||!c.deviceToken[0]) return false;
 for(const char* p=c.deviceId;*p;++p) if(!isalnum(static_cast<unsigned char>(*p))&&*p!='-'&&*p!='_') return false;
 if(!cleanText(c.displayName,sizeof c.displayName)||!c.displayName[0]) return false;
 if(!cleanText(c.rootCa,sizeof c.rootCa,true)||strlen(c.rootCa)<100||!strstr(c.rootCa,"-----BEGIN CERTIFICATE-----")||!strstr(c.rootCa,"-----END CERTIFICATE-----")||strstr(c.rootCa,"PRIVATE KEY")) return false;
 return true;
}
inline uint32_t crc32(const void* data,size_t length) {
 uint32_t value=~0u; const auto* p=static_cast<const uint8_t*>(data);
 while(length--) { value^=*p++; for(unsigned i=0;i<8;++i) value=(value>>1)^((0u-(value&1u))&0xedb88320u); }
 return ~value;
}
}
