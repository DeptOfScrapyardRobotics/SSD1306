---
type: Guide
title: Drawing frames
description: The panel's layout, packing, transmit() and transmitFrom() as one transaction per window, other addressing modes, live timings.
tags: [drawing, layout, transmit, memory, transaction]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T06:00:00Z }
sources:
  - id: panel
    resource: src/SSD1306.php
    title: SSD1306::transmit() / transmitFrom() / layout()
  - id: transport
    resource: src/Transports/SSD1306DataTransport.php
    title: SSD1306DataTransport::batch() / dataFrom()
  - id: tests
    resource: tests/TransmitFromMemoryTest.php
    title: transmitFrom() traffic on fake buses
---

# Layout

`layout()` → `PanelLayout::MONO_PAGES` (`StatesLayout`, gpio/contracts), the same in every addressing mode.[^panel] 1 byte = 1 column × 1 page (8 rows), bit 0 = page's top row. Order: page 0..N, within page column 0..W. 128×64 = 1024 bytes. Who draws maps the layout to its own formats; this package names no graphics package.

# One window, one transaction

`transmit()` takes a list, `transmitFrom()` `[address, length]` spans in this process, never read in PHP. Both:[^panel]

1. Window must fit on the panel, else `windowOutsidePanel()`. Bytes must number w × pages covered (`((y+h-1)>>3) - (y>>3) + 1`), else `wrongByteCount()`. Nothing sent yet.
2. `21 x x+w-1 22 y>>3 (y+h-1)>>3`, then the bytes.
3. Mode not horizontal → `20 00` before the window, `20 mode` after the bytes, in the same transaction. Any failure → the mode is sent again on its own; that failing too → `addressingModeNotRestored()`, its previous the send's failure.

# On the wire

`batch(Closure)` records into one `Transaction`, run when the closure returns; a batch inside a batch joins it; a closure that throws sends nothing. Commands in a row join into one run.[^transport]

| Bus | Commands | Data, per packet ≤ `max_packet_size` |
|---|---|---|
| I2C | one message: `00`, then every command byte | one message: `40`, then the bytes or spans |
| SPI | DC low, one write | DC high, the bytes or spans |

I2C messages are parted by `release()` (STOP, START). Spans are cut at packet boundaries by address. A bus that cannot send from memory → `busCannotSend()`, nothing sent.[^tests]

# Live reference

2026-12-15, Pi 5 (`fnk`), I2C bus 1 at 0x3C, `native`, 128×64, from config through `conjure()`. Every send acknowledged; status byte read back on / off / on. Watched: the frame reads upright in `NORMAL`.

| What | Time |
|---|---|
| boot | 7.4 ms |
| full frame, list or memory, horizontal | 28.3 ms |
| full frame, memory, vertical or page | 28.5 ms |
| 32×16 region | 2.1 ms |
| 20 full frames, memory | 567 ms, 35 fps |

The bus is the limit: 1 KB at 400 kHz.

# Related

* [connecting](/connecting.md) · [settings](/settings.md) · [hardware smoke](/runbooks/hardware-smoke.md)

[^panel]: SSD1306::transmit() / transmitFrom() / layout()
[^transport]: SSD1306DataTransport::batch() / dataFrom()
[^tests]: transmitFrom() traffic on fake buses
