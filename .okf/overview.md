---
type: Package
title: dept-of-scrapyard-robotics/ssd1306
description: SSD1306 OLED panel driver for scrapyard-io/framework 0.11 — identity, requires, classes, boot sequence, errors.
resource: composer.json
tags: [ssd1306, oled, display, i2c, spi, package]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-02T03:10:48Z }
sources:
  - id: composer
    resource: composer.json
    title: Package manifest
  - id: panel
    resource: src/SSD1306.php
    title: SSD1306
  - id: bootstrap
    resource: src/Concerns/SSD1306Bootstrap.php
    title: SSD1306Bootstrap
  - id: transport
    resource: src/Transports/SSD1306DataTransport.php
    title: SSD1306DataTransport
  - id: exception
    resource: src/SSD1306Exception.php
    title: SSD1306Exception
  - id: tests
    resource: tests/SSD1306Test.php
    title: panel tests
---

# Identity

| Field | Value |
|---|---|
| Composer | `dept-of-scrapyard-robotics/ssd1306` **0.11.0**, alias `dev-main` → `0.11.x-dev` |
| PHP | `^8.4\|^8.5\|^8.6` |
| Namespace | `DeptOfScrapyardRobotics\Displays\SSD1306\` → `src/` |
| Provider | `Providers\SSD1306ServiceProvider` (`extra.venusian.providers`) |
| Catalog slug | `ssd1306` (`Enums\SSD1306CatalogIc`) |

# Requires

Split components only.[^composer]

| Package | Why |
|---|---|
| `gpio/contracts` ^0.11.1 | transport, `DisplayPanel` + children (`TransmitsFromMemory`), `DataCommander`, `WritesFromMemory` / `WritesLeadFromMemory`; exception root |
| `gpio/integrated-circuits` ^0.11.1 | `Bootable`, `DataRegister` |
| `gpio/nuts-and-bolts` ^0.11.1 | `byte2bits()` in breakouts |
| `venusian-surface/contracts` ^0.11.0 | `StatesFormat` + the format enums |
| `venusian-surface/nuts-and-bolts` ^0.11.0 | `FormatSpec` |
| `venusian-voyager/nuts-and-bolts` ^0.11.0 | `ServiceProvider` |
| `venusian-voyager/vessel` ^0.11.0 | `ControlPanel` — factories resolve `gpio.i2c` / `gpio.spi` / `gpio.digital` |

Suggests: `gpio/i2c`, `gpio/spi`, `gpio/digital`, `microscrap/scrapyard-linux` (driver `native`, ext-posi), `microscrap/scrapyard-usb` (driver `usb`, ext-ftdi).

# Classes

| Class | Role |
|---|---|
| `SSD1306` | panel; `Bootable` + `DisplayPanel` + `WindowAddressable` + `Switchable` + `TransmitsFromMemory` + `StatesFormat`; `formatSpec()` fixed for every addressing mode; `i2c()` / `spi()` factories[^panel] |
| `SSD1306Configuration` | geometry + every setting; the panel's state |
| `Transports\SSD1306I2CTransport` | wraps `I2CTransport`; control bytes 0x00 / 0x40; from memory through `WritesLeadFromMemory` |
| `Transports\SSD1306SPITransport` | wraps `SPITransport` + DC + RST `DigitalOutTransport`; from memory through `WritesFromMemory` |
| `Breakouts\{DataClock, ChargePump, COMPinsHWConfig, SegmentRemap, COMScanDirection}` | readonly register breakouts |
| `Enums\{OpCode, AddressingMode, VoltageCommonHigh, Precharge, StartLineCommand, I2CAddress, SPIClock, CatalogIc}` | typed register values |

# Construct + boot

`conjure('ssd1306')`, `SSD1306::i2c(...)`, `SSD1306::spi(...)` → booted panel. By hand: `new SSD1306(SSD1306DataTransport $transport, SSD1306Configuration $props, bool $boot_now = false)`.[^panel]

`boot()` once:[^bootstrap] packet size → transport; reset (SPI RST pulse, I2C no-op); `AE`; `D5 80`; `A8 height-1`; `D3 offset`; `40+start_line`; `8D 14`; `20 mode`; `A0|A1`; `C0|C8`; `DA com_pins`; `81 contrast`; `D9 F1|22`; `DB vcomh`; `A4`; `A6|A7`; `2E`; `AF`.[^tests]

Every bus write checked: short or failed write (NACK, bus error) → `writeFailed`. Missing or unpowered I2C panel fails on `AE`.[^transport] SPI has no acknowledge: absent SPI panel boots without error.

`close()` → SPI releases DC + RST; bus slave stays with its driver.

# Errors

`SSD1306Exception` → `CircuitException` → `GPIOLevelException`.[^exception]

| Factory | When |
|---|---|
| `notConnected` | protocol driver handed back no bus or pin |
| `spiClockOutOfRange` | `speed` outside 1 Hz – 10 MHz, before the bus is touched |
| `wrongSpiMode` | bus already open in mode 1 or 2 |
| `incompletePin` | `dc` / `rst` config missing `driver`, `device` or `pin` |
| `writeFailed` | bus wrote fewer bytes than asked |
| `wrongByteCount` | `transmitFrom()` spans total other than width × pages covered; nothing sent |
| `busCannotSendFromMemory` | `transmitFrom()` on a bus without `WritesLeadFromMemory` (I2C) or `WritesFromMemory` (SPI) |
| `addressingModeNotRestored` | vertical mode not put back after `transmitFrom()`; chip left horizontal |
| `invalidPacketSize` | `max_packet_size` < 1, or > 8191 on I2C |
| `invalidMux` | multiplex outside 16–63 (height outside 17–64) |
| `invalidOffset` / `invalidStartLine` | outside 0–63 |
| `invalidContrast` | outside 0–255 |
| `invalidAddressingMode` | `SSD1306AddressingMode::INVALID` |
| `invalidProperty` | unknown magic property, configuration key, or `panel` key |

# Related

* [connecting](/connecting.md) · [drawing](/drawing.md) · [settings](/settings.md) · [hardware smoke](/runbooks/hardware-smoke.md)

[^composer]: Package manifest
[^panel]: SSD1306
[^bootstrap]: SSD1306Bootstrap
[^transport]: SSD1306DataTransport
[^exception]: SSD1306Exception
[^tests]: panel tests
