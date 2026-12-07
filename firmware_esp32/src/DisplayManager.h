#pragma once
#include <Wire.h>
#include <hd44780.h>
#include <hd44780ioClass/hd44780_I2Cexp.h>
#include "../include/HardwareConfig.h"
#include "../include/Policy.h"
namespace fw {
class DisplayManager {
 hd44780_I2Cexp lcd{Pins::LCD_ADDRESS};
 char previous[4][21]{};
 bool working=false;
 uint32_t lastWrite=0;
public:
 bool begin() {
  pinMode(Pins::RED_LED,OUTPUT); led(false);
  Wire.begin(Pins::LCD_SDA,Pins::LCD_SCL); Wire.setTimeOut(25);
  working=lcd.begin(Pins::LCD_COLS,Pins::LCD_ROWS)==0;
  if(working) { lcd.backlight(); lcd.clear(); }
  return working;
 }
 void led(bool on) { digitalWrite(Pins::RED_LED,(on==Pins::LED_ACTIVE_HIGH)?HIGH:LOW); }
 void tickLed(State state,uint32_t now) {
  const bool quiet=state==State::STANDBY;
  const bool fast=state==State::RECONNECT||state==State::ERROR||state==State::ATTENDANCE_REQUEST;
  led(!quiet&&((now/(fast?150:600))%2==0));
 }
 void show(uint32_t now,const char* a,const char* b,const char* c,const char* d) {
  if(!working||!due(now,lastWrite,100)) return;
  lastWrite=now; const char* lines[]={a,b,c,d};
  for(int row=0;row<4;++row) {
   char line[21]; memset(line,' ',20); line[20]=0;
   for(size_t i=0;i<20&&lines[row][i];++i) {
    const unsigned char ch=lines[row][i]; line[i]=(ch>=32&&ch<127)?ch:'?';
   }
   if(memcmp(line,previous[row],21)) { lcd.setCursor(0,row); lcd.print(line); memcpy(previous[row],line,21); }
  }
 }
};
}
