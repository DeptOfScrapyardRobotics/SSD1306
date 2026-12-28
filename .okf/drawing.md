---
type: Guide
title: Drawing frames
description: The panel's layout, packing, transmit() and transmitFrom() as one transaction per window, transmitFromOffThread() for a worker to send it, other addressing modes, live timings.
tags: [drawing, layout, transmit, memory, transaction]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T06:00:00Z }
revised: { by: claude-fable-5-2/claude-code, at: 2026-12-27T23:00:00Z, note: "transmitFromOffThread(): a window sent by a worker" }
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
  - id: off-thread
    resource: tests/TransmitOffThreadTest.php
    title: transmitFromOffThread() with the worker in the test's hands
---

# Layout

`layout()` → `PanelLayout::MONO_PAGES` (`StatesLayout`, gpio/contracts), the same in every addressing mode.[^panel] 1 byte = 1 column × 1 page (8 rows), bit 0 = page's top row. Order: page 0..N, within page column 0..W. 128×64 = 1024 bytes. Who draws maps the layout to its own formats; this package names no graphics package.

# One window, one transaction

`transmit()` takes a list, `transmitFrom()` `[address, length]` spans in this process, never read in PHP. Both:[^panel]

1. Window must fit on the panel, else `windowOutsidePanel()`. Bytes must number w × pages covered (`((y+h-1)>>3) - (y>>3) + 1`), else `wrongByteCount()`. Nothing sent yet.
2. `21 x x+w-1 22 y>>3 (y+h-1)>>3`, then the bytes.
3. Mode not horizontal → `20 00` before the window, `20 mode` after the bytes, in the same transaction. Any failure → the mode is sent again on its own; that failing too → `addressingModeNotRestored()`, its previous the send's failure.

# Off the calling thread

`SSD1306 implements TransmitsOffThread` (gpio/contracts). `transmitsOffThread()` is true on I2C and false on SPI, where the data/command line is the calling thread's to drive.[^off-thread]

`transmitFromOffThread()` takes what `transmitFrom()` takes and returns a `Promise`:

1. The window and byte count are checked as above and thrown at the call. On SPI it throws `busCannotOffload()`. Nothing queued yet.
2. The window and the spans are recorded as one transaction, as `batch()` records them, and queued with `$bus->via()->run(TransactionJob::here($transaction))`. The slave's own queue keeps it in order with every other send to the panel, blocking ones included.
3. The promise settles with null when a worker has run it. It rejects with `writeFailed()` naming the part the bus stopped at, or `busCannotSend()` wrapping what the worker could not do.
4. Mode not horizontal → `20 00` and `20 mode` are in the same transaction; on a rejection the mode is sent again on its own.

The spans are read by the worker, so they stay valid until the promise settles, and the pool must run its workers as threads: under a process pool the promise rejects, naming the two processes, and nothing reaches the bus. In a Venusian application that is `io-pools.pool_workers.threads.enabled`.

`SSD1306DataTransport::offloaded(Closure)` is `batch()` for a worker; `offloads()` says whether the bus can. A transport whose bus has `via()` overrides `queue(Transaction): Promise`.[^transport]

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

2026-12-27, the same Pi and panel on a FNK0107 case, bus at 1 MHz, sent by Topside's `WiredPanel` from a display application. What the caller's loop waited each time the panel's picture changed, measured around the present:

| What changed | `transmitFrom()` | `transmitFromOffThread()` |
|---|---|---|
| 128×16, two pages | 4.3 ms | 0.7 ms |
| 128×32 to 128×48 | 8 to 11.6 ms | 0.9 to 1.3 ms |
| whole frame | 15.4 ms | not separately measured |

No send was refused with the thread pool on. With it off, every send was refused before the bus and the display fell back to `transmitFrom()`. The panel was not watched in this run.

# Related

* [connecting](/connecting.md) · [settings](/settings.md) · [hardware smoke](/runbooks/hardware-smoke.md)

[^panel]: SSD1306::transmit() / transmitFrom() / layout()
[^transport]: SSD1306DataTransport::batch() / dataFrom()
[^tests]: transmitFrom() traffic on fake buses
[^off-thread]: transmitFromOffThread() with the worker in the test's hands
