#pragma once
#include <stdint.h>
// ESP32 DevKit (classic ESP32-WROOM-32). All physical pins live ONLY in this file.
namespace Pins {
constexpr uint8_t RFID_SS = 27;
constexpr uint8_t RFID_RST = 26;
constexpr uint8_t SPI_SCK = 18;
constexpr uint8_t SPI_MISO = 19;
constexpr uint8_t SPI_MOSI = 23;
constexpr uint8_t LCD_SDA = 21;
constexpr uint8_t LCD_SCL = 22;
constexpr uint8_t LCD_ADDRESS = 0x27; // Set 0 for hd44780 backpack autodetection.
constexpr uint8_t RED_LED = 25;
constexpr bool LED_ACTIVE_HIGH = true;
constexpr uint8_t LCD_COLS = 20;
constexpr uint8_t LCD_ROWS = 4;
static_assert(RED_LED != RFID_SS && RED_LED != RFID_RST && RED_LED != SPI_SCK &&
 RED_LED != SPI_MISO && RED_LED != SPI_MOSI && RED_LED != LCD_SDA && RED_LED != LCD_SCL,
 "LED pin conflicts with a bus pin");
}
