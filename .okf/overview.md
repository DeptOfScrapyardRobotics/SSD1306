---
type: Package
title: dept-of-scrapyard-robotics/ssd1306
description: SSD1306 OLED panel driver for scrapyard-io/framework 0.12 — identity, requires, classes, boot sequence, errors.
resource: composer.json
tags: [ssd1306, oled, display, i2c, spi, package]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-19T17:30:00Z }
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
| Composer | `dept-of-scrapyard-robotics/ssd1306` **0.12.1**, alias `dev-main` → `0.12.x-dev` |
| PHP | `~8.4.27\|\|^8.5.12` |
| Namespace | `DeptOfScrapyardRobotics\Displays\SSD1306\` → `src/` |
| Provider | `Providers\SSD1306ServiceProvider` (`extra.venusian.providers`) |
| Catalog slug | `ssd1306` (`Enums\SSD1306CatalogIc`) |

# Requires

Split components only.[^composer]

| Package | Why |
|---|---|
| `gpio/contracts` ^0.12.3 | transports, `Transaction`, `DisplayPanel` + children (`StatesLayout`, `TransmitsFromMemory`, `TransmitsOffThread`), `DataCommander`; exception root |
| `gpio/integrated-circuits` ^0.12.3 | `Bootable`, `DataRegister` |
| `gpio/nuts-and-bolts` ^0.12.3 | `TransactionRunner` |
| `venusian-voyager/nuts-and-bolts` ^0.12.1 | `ServiceProvider` |
| `venusian-voyager/vessel` ^0.12.1 | `ControlPanel` — factories resolve `gpio.i2c` / `gpio.spi` / `gpio.digital` |

Suggests: `gpio/i2c`, `gpio/spi`, `gpio/digital`, `microscrap/scrapyard-linux` (driver `native`), `microscrap/scrapyard-ftdi` (driver `ftdi`).

# Classes

| Class | Role |
|---|---|
| `SSD1306` | panel; `Bootable` + `StatesLayout` + `WindowAddressable` + `Switchable` + `TransmitsFromMemory`; `i2c()` / `spi()` factories[^panel] |
| `SSD1306Configuration` | geometry + every setting; the panel's state |
| `SSD1306Glass` | size, COM pins, display offset: how the glass is wired |
| `Transports\SSD1306DataTransport` | records commands and data into a `Transaction`; `batch()` |
| `Transports\SSD1306I2CTransport` | control bytes 0x00 / 0x40 |
| `Transports\SSD1306SPITransport` | DC and RST lines |
| `Breakouts\{DataClock, Precharge, ChargePump, COMPins, DeselectLevel}` | readonly register breakouts, fields named for what they do |
| `Enums\{Orientation, Supply}` | one idea over several registers |
| `Enums\{OpCode, AddressingMode, COMPinLayout, VoltageCommonHigh, I2CAddress, SPIClock, CatalogIc}` | values a field takes |

# Construct + boot

`conjure('ssd1306')`, `SSD1306::i2c(...)`, `SSD1306::spi(...)` → booted panel. By hand: `new SSD1306(SSD1306DataTransport $transport, SSD1306Configuration $props, bool $boot_now = false)`.[^panel]

`boot()` once, the reset and every command in one transaction:[^bootstrap] packet size → transport; reset (SPI RST pulse, I2C no-op); `AE`; `D5 clock`; `A8 height-1`; `D3 offset`; `40+start_line`; `8D pump`; `20 mode`; `A0|A1`; `C0|C8`; `DA com_pins`; `81 contrast`; `D9 precharge`; `DB vcomh`; `A4`; `A6|A7`; `2E`; `AF`.[^tests]

Every transaction checked: a refused part → `writeFailed`, naming it. Missing or unpowered I2C panel fails boot.[^transport] SPI has no acknowledge: absent SPI panel boots without error.

`close()` → SPI releases DC + RST; bus slave stays with its driver.

# Errors

`SSD1306Exception` → `CircuitException` → `GPIOLevelException`.[^exception]

| Factory | When |
|---|---|
| `notConnected` | protocol driver handed back no bus or pin |
| `spiClockOutOfRange` | `speed` outside 1 Hz – 10 MHz, before the bus is touched |
| `wrongSpiMode` | bus already open in mode 1 or 2 |
| `incompletePin` | `dc` / `rst` config missing `driver`, `device` or `pin` |
| `writeFailed` | bus did not take a part |
| `busCannotSend` | bus cannot perform it (a send from memory); nothing sent |
| `windowOutsidePanel` / `wrongByteCount` | window off the panel / bytes other than width × pages; nothing sent |
| `addressingModeNotRestored` | vertical or page mode not put back after a failed send |
| `invalidPacketSize` | `max_packet_size` < 1, or > 8191 on I2C |
| `ensureBetween` | a number outside its register's range |
| `invalidProperty` | unknown magic property, configuration key, or `panel` key |

# Related

* [connecting](/connecting.md) · [drawing](/drawing.md) · [settings](/settings.md) · [hardware smoke](/runbooks/hardware-smoke.md)

[^composer]: Package manifest
[^panel]: SSD1306
[^bootstrap]: SSD1306Bootstrap
[^transport]: SSD1306DataTransport
[^exception]: SSD1306Exception
[^tests]: panel tests
