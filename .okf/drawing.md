---
type: Guide
title: Drawing frames
description: FormatSpec, packing, transmit() and transmitFrom() per addressing mode, packets cut by address, live timings on both benches.
tags: [drawing, formatspec, transmit, memory]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-02T03:29:01Z }
sources:
  - id: panel
    resource: src/SSD1306.php
    title: SSD1306::transmit() / formatSpec()
  - id: api
    resource: src/Concerns/SSD1306API.php
    title: SSD1306API::setAddressWindow() / setPagePosition()
  - id: formatspec
    resource: venusian/topside:src/Surface/NutsAndBolts/FormatSpec.php
    title: Surface FormatSpec
  - id: transport
    resource: src/Transports/SSD1306DataTransport.php
    title: SSD1306DataTransport::dataFrom() / packets()
  - id: tests
    resource: tests/TransmitFromMemoryTest.php
    title: transmitFrom() traffic on fake buses
---

# FormatSpec

`formatSpec()` → `MONO_VERTICAL_PAGE`, `B1`, `TOP_TO_BOTTOM`, `LSB_FIRST`, `PageAxis::VERTICAL`. One spec for every addressing mode; caller packs the same bytes whatever the mode.[^panel] Type from `venusian-surface/nuts-and-bolts`, its enums from `venusian-surface/contracts`.[^formatspec] The panel implements Surface's `StatesFormat` (`formatSpec(): FormatSpec`, from `venusian-surface/contracts`); `setFormatSpec()` / `generateFormatSpec()` stay plain methods.

# Packing

1 byte = 1 column × 1 page (8 rows). Bit 0 = page's top row. Order: page 0..N, within page column 0..W. 128×64 = 1024 bytes.

A region's bytes are the same page-major rows, w × pages of them: the order both `transmit()` and `transmitFrom()` take.

# transmit()

`transmit(int $origin_x, int $origin_y, array $raw_data, ?int $frame_width = null, ?int $frame_height = null)`, per addressing mode:[^panel]

| Mode | Traffic |
|---|---|
| horizontal | `setAddressWindow()` → `data(bytes)` |
| vertical | `setAddressWindow()` → `data(bytes reordered column-major)` |
| page | per page: `setPagePosition(x, page)` (`0x0L`, `0x1H`, `0xB0 \| page`) → `data(row)` |

# transmitFrom()

`transmitFrom(int $origin_x, int $origin_y, array $spans, ?int $frame_width = null, ?int $frame_height = null)` (`TransmitsFromMemory`): the same bytes, read at `[address, length]` spans in this process. Spans are only cut by address, never read in PHP. Their lengths must total w × pages covered (`((y+h-1)>>3) - (y>>3) + 1`), checked before any command in every mode (in vertical mode before `20 00`), else `wrongByteCount(expected, given)`; `transmit()` keeps no such check.[^panel]

| Mode | Traffic |
|---|---|
| horizontal | `setAddressWindow()` → `dataFrom(spans)`; no mode command |
| vertical | `20 00` (horizontal) → `setAddressWindow()` → `dataFrom(spans)` → `20 01`; everything from `20 00` on is in a `try`, `20 01` in its `finally`, so a failed `20 00` the chip took is put back too. The bytes are in horizontal order and cannot be reordered without a copy. A failed restore throws `addressingModeNotRestored()` (chip left horizontal), its previous the send's failure if the send failed, else the restore's |
| page | per page: `setPagePosition(x, page)` → `dataFrom()` of the sub-spans covering that page's w bytes; no mode command |

`dataFrom()` regroups spans into packets of at most `max_packet_size` bytes, a span crossing a boundary cut in two at that address.[^transport] Per packet, I2C: one `writeLeadFrom("\x40", packet)` on a `WritesLeadFromMemory` bus (one START, control byte and span bytes together); SPI: DC high, one `writeFrom(packet)` on a `WritesFromMemory` bus. Neither contract → `busCannotSendFromMemory()` naming bus class and contract. Every packet checked like a list packet (`writeFailed`). Pinned by the fake-bus traffic in `TransmitFromMemoryTest`.[^tests]

Window:[^api] `21 x, x+w-1` · `22 y>>3, (y+h-1)>>3`. Rows page-aligned. Byte count = w × pages. `INVALID` mode refused by `setMemoryAddressingMode()`.

# Live reference

2026-10-04, 128×64, 1024-byte packets, picture checked by eye in all three modes:

| Bench | Boot | Full frame | 32×16 region | 20 frames |
|---|---|---|---|---|
| Pi 5, I2C bus 1, 0x3C, `native` | 8.3 ms | 28.8 ms | 2.5 ms | 34.8 fps |
| Pi 5, I2C bus 1, 0x3C, `native`, `transmitFrom()` (2026-12-02, bus took every write) | — | 28.7 ms | 2.2 ms | — |
| FT232H SPI, CS D4, DC D5, RST D6, `usb`, 10 MHz | 93–98 ms (RST pulse) | 5.8–9.3 ms | 6.6–7.8 ms | 168–173 fps |

The from-memory path on the Pi was watched on 2026-12-01: a filled triangle, wide at the top and pointing down, drawn by the LVGL engine through a `MonochromePanel` and sent with `transmitFrom()`, shown as drawn.

# Related

* [connecting](/connecting.md) · [settings](/settings.md) · [hardware smoke](/runbooks/hardware-smoke.md)

[^panel]: SSD1306::transmit() / formatSpec()
[^api]: SSD1306API::setAddressWindow() / setPagePosition()
[^formatspec]: Surface FormatSpec
[^transport]: SSD1306DataTransport::dataFrom() / packets()
[^tests]: transmitFrom() traffic on fake buses
