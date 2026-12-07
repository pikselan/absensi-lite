#pragma once
#include <SPI.h>
#include <MFRC522v2.h>
#include <MFRC522DriverSPI.h>
#include <MFRC522DriverPinSimple.h>
#include "../include/HardwareConfig.h"
#include "../include/Policy.h"
namespace fw {
class RfidManager {
 MFRC522DriverPinSimple ss{Pins::RFID_SS};
 MFRC522DriverSPI driver{ss,SPI};
 MFRC522 reader{driver};
 bool held=true;
 uint8_t absent=0;
 uint32_t lastPoll=0;
public:
 bool begin() {
  pinMode(Pins::RFID_RST,OUTPUT); digitalWrite(Pins::RFID_RST,HIGH);
  SPI.begin(Pins::SPI_SCK,Pins::SPI_MISO,Pins::SPI_MOSI,Pins::RFID_SS);
  return reader.PCD_Init();
 }
 // Never probe a card outside verified standby. On return, held cards must be removed first.
 void suspend() { held=true; absent=0; }
 bool scan(uint32_t now,char* uid,size_t size) {
  if(!due(now,lastPoll,120)) return false;
  lastPoll=now;
  byte atqa[2]; byte len=sizeof atqa;
  const auto status=reader.PICC_WakeupA(atqa,&len);
  const bool present=status==MFRC522::StatusCode::STATUS_OK||status==MFRC522::StatusCode::STATUS_COLLISION;
  if(!present) { if(absent<5) ++absent; if(absent>=5) held=false; return false; }
  absent=0;
  if(!reader.PICC_ReadCardSerial()) return false;
  const bool accept=!held; held=true;
  const byte count=reader.uid.size;
  if(accept&&count>=2&&count<=10&&size>=size_t(count)*2+1) {
   for(byte i=0;i<count;++i) snprintf(uid+i*2,size-i*2,"%02X",reader.uid.uidByte[i]);
  }
  reader.PICC_HaltA(); reader.PCD_StopCrypto1();
  return accept&&count>=2&&count<=10&&size>=size_t(count)*2+1;
 }
};
}
