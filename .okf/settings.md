---
type: Reference
title: Panel settings
description: Magic properties for reading and writing SSD1306 settings under their configuration key names, the setter methods behind them, and where state lives.
tags: [settings, properties, contrast, invert, addressing]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T06:00:00Z }
sources:
  - id: bootstrap
    resource: src/Concerns/SSD1306Bootstrap.php
    title: SSD1306Bootstrap __get / __set
  - id: api
    resource: src/Concerns/SSD1306API.php
    title: SSD1306API
  - id: tests
    resource: tests/SSD1306Test.php
    title: panel tests
---

# State

Setters write chip, then configuration. Reads come from configuration only; driver never reads chip.[^api]

# Properties

One name per setting, read and write, = configuration key.[^bootstrap][^tests]

| Property | Setter | Bytes |
|---|---|---|
| `display_on` | `setDisplay` / `displayOn` / `displayOff` | AF / AE |
| `display_offset` | `setDisplayOffset` 0–63 | D3 n |
| `contrast` | `setContrast` 0–255 | 81 n |
| `start_line` | `setDisplayStartLine` 0–63 | 40+n |
| `supply` | `setSupply` (`SSD1306Supply`) | 8D, D9, and AF when lit |
| `charge_pump` | `setChargePump` | 8D 14 / 8D 10 |
| `precharge` | `setPrecharge` (`SSD1306Precharge`) | D9 n |
| `data_clock` | `setDataClock` (`SSD1306DataClock`) | D5 n |
| `addressing_mode` | `setMemoryAddressingMode` | 20 mode |
| `orientation` | `setOrientation` (`SSD1306Orientation`) | A0 / A1, C0 / C8 |
| `com_pins` | `setCOMPins` (`SSD1306COMPins`) | DA n |
| `v_com_h` | `setVoltageCommonHigh` | DB n |
| `fill_overlay_on` | `setFillOverlay` | A5 / A4 |
| `invert_display` | `setInvertDisplay` | A7 / A6 |

Unknown name → `invalidProperty`. Number out of range → thrown before anything is sent. Also: `setMultiplexRatio` (rows, 16–64), `setSegmentRemap`, `setCOMScanReversed`, `setAddressWindow`, `setPagePosition`, `unsetScroll`, `getAddressingMode`.

# Orientation

Two registers, one idea: segment remap turns columns, COM scan direction rows. Rows turn at once; columns only for bytes written afterwards, so the frame is sent again. `setSegmentRemap()` / `setCOMScanReversed()` set one half and keep `orientation` true. COM pins and display offset describe the glass ([configuration-object](/configuration-object.md)) and never move with it.

# Related

* [configuration-object](/configuration-object.md) · [drawing](/drawing.md)

[^bootstrap]: SSD1306Bootstrap __get / __set
[^api]: SSD1306API
[^tests]: panel tests
