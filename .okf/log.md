# dept-of-scrapyard-robotics/ssd1306 Update Log

## 2026-12-27
* **Version**: 0.12.1 in the manifest. A patch on the 0.12 line: `dev-main` stays `0.12.x-dev`. It carries the entry below, `transmitFromOffThread()`. Every `gpio/*` constraint, required, dev and suggested, is `^0.12.3`, the scrapyard-io/framework release that carries `TransmitsOffThread`; every `venusian-voyager/*` constraint is `^0.12.1`. The `microscrap/*` suggestions stay `^0.12.0`, their newest release.
* **Addition**: [drawing](/drawing.md) — `SSD1306 implements TransmitsOffThread`: `transmitFromOffThread()` records a window and its bytes as one transaction and queues it through the bus's `via()`, returning a promise; `transmitsOffThread()` is true on I2C, false on SPI. `SSD1306DataTransport::offloaded()` and `offloads()`, and the `queue()` hook `SSD1306I2CTransport` fills. `transmitFrom()` and `batch()` send what they sent before; the window check moved into `window()`, shared by both.
* **Verified**: 90 passed (728 assertions) on PHP 8.4.29 ZTS on macOS, in a fresh copy installed from Packagist on `gpio/*` 0.12.3, `venusian-voyager/*` 0.12.1 and Pest 5.5.0; `tests/TransmitOffThreadTest.php` is the new file. Live on the Pi 5's panel through Topside's `WiredPanel`, timings in [drawing](/drawing.md); the panel was not watched.

## 2026-12-19
* **Version**: 0.12.0 with the scrapyard-io 0.12 ecosystem: `version` 0.12.0, `dev-main` → `0.12.x-dev`; `gpio/*`, `venusian-voyager/*` and the `microscrap/*` suggestions `^0.12.0`; PHP `~8.4.27||^8.5.12`, the framework's floor; Pest v5, since Pest 4 does not install on PHP 8.6. The rebuild logged below as 0.11.5 was never tagged: 0.12.0 is its first release. CI is new: Ubuntu 24.04 and macOS 15, PHP 8.4, 8.5 and 8.6, NTS and ZTS. [testing](/runbooks/testing.md): the suite installs from Packagist, with no path repository. No API change.
* **Verified**: 82 passed on PHP 8.4, 8.5 and 8.6, each NTS and ZTS, on macOS, and on Ubuntu 24.04 with PHP 8.4 NTS, 8.4 ZTS and 8.5 ZTS, on `gpio/*` 0.12.1, `venusian-voyager/*` 0.12.0 and Pest 5.4.0 from Packagist. No bench was run on 0.12.

## 2026-12-15
* **Update**: 0.11.5 on `gpio/*` ^0.11.5, no graphics package. [drawing](/drawing.md): `layout()` replaces `formatSpec()`; a window and its bytes are one transaction; vertical and page modes both switch to horizontal for the send. [settings](/settings.md), [configuration-object](/configuration-object.md): `orientation`, `supply`, `SSD1306Glass`; breakouts with named fields; the segment remap, COM scan, start line and pre-charge enums are gone. [overview](/overview.md): errors.
* **Correction**: `setMultiplexRatio()` takes the rows, 16–64. It took the rows less one and refused 15, so a 96×16 panel could not boot.
* **Verified**: 82 passed on PHP 8.4 NTS, 8.4 ZTS and 8.5. Live on the Pi 5's panel, every send acknowledged.

## 2026-12-02
* **Update**: [drawing](/drawing.md) live reference — the Pi from-memory path was watched on 2026-12-01: a filled triangle drawn by the LVGL engine through a `MonochromePanel`, shown as drawn; the Pi row no longer says the picture is unwatched.
* **Update**: [hardware smoke](/runbooks/hardware-smoke.md) — no framebuffer package; a from-memory step (`posi_mem_*`, `transmitFrom()`, status byte read back). [testing](/runbooks/testing.md): copy the working tree, not a `git archive` (it leaves `tests/` out). [drawing](/drawing.md): Pi 5 `transmitFrom()` over the `native` I2C transport, 28.7 ms whole frame, 2.2 ms 32×16 region; status byte 0x04 (display on). The bus acknowledged every write; the picture still needs a watcher.
* **Update**: [drawing](/drawing.md), [overview](/overview.md), README — `transmitFrom()` refuses spans whose lengths do not total width × the pages the window covers, with `wrongByteCount()`, before any command in every mode; `transmit()` unchanged. 85 passed on NTS and ZTS.
* **Correction**: [drawing](/drawing.md) — vertical `transmitFrom()` sends the command to horizontal inside the `try`, so a chip that took it before the write failed is put back to vertical as well; the first command's failure is thrown, or `addressingModeNotRestored()` with it as previous. 78 passed on NTS and ZTS.
* **Update**: 0.11 line. [overview](/overview.md): `version` 0.11.0, `dev-main` → `0.11.x-dev`; `gpio/*` ^0.11.1 (require, require-dev, suggest), `venusian-surface/contracts` and the new `venusian-surface/nuts-and-bolts` ^0.11.0, voyager ^0.11.0. FormatSpec and its enums from `Surface\NutsAndBolts` / `Surface\Contracts\NutsAndBolts`.
* **Pending**: `StatesFormat` lands in the topside release after 0.11.5, and that number is Angel's; the `venusian-surface/contracts` and `venusian-surface/nuts-and-bolts` lines must name it when he tags.
* **Update**: [drawing](/drawing.md), README — `SSD1306` implements `TransmitsFromMemory` and `StatesFormat`. `transmitFrom()` per mode: horizontal and page send no mode command; vertical sends in horizontal order between `20 00` and `20 01`, the restore in a `finally`, `addressingModeNotRestored()` when it fails. `SSD1306DataTransport::dataFrom()` cuts spans into packets by address; I2C sends `0x40` and a packet in one `writeLeadFrom()`, SPI one `writeFrom()` with DC high; `busCannotSendFromMemory()` for a bus with neither. `transmit()` and `sendData()` unchanged. README examples no longer use the rejected surface package. Pinned by `tests/TransmitFromMemoryTest.php`; `ConfigPathVessel` implements voyager 0.11's `FrameworkCore`.
* **Creation**: [testing](/runbooks/testing.md) runbook: the workbench. 76 passed on Homebrew PHP 8.4 NTS and ZTS.

## 2026-10-04
* **Update**: 0.10 port. [overview](/overview.md): requires 0.10 split components plus `venusian-surface/contracts` and `venusian-voyager/vessel`; catalog slug; every bus write checked; new exceptions.
* **Update**: [connecting](/connecting.md) rewritten for `conjure()` and the `i2c()` / `spi()` factories (SPI mode 0 or 3, ≤ 10 MHz, DC and RST after the bus). [wiring-config](/wiring-config.md): `spi.speed`, `panel`, `protocol`, `boot_now`.
* **Update**: [settings](/settings.md): one name per setting, read and write, equal to its configuration key. [configuration-object](/configuration-object.md): `alternative_com_pins` replaces `sequential_com_pin_config`, defaults from height; `fromArray()`.
* **Update**: [drawing](/drawing.md): packing through a Surface framebuffer; `FormatSpecification` gone from Surface 0.10; live reference from both benches.
* **Removal**: the three 0.8 warning notes (COM pins naming, read/write property name pairs, unchecked writes): the code now names bit 4 for what it does, uses one property name per setting, and throws on a failed write.
* **Creation**: [hardware smoke](/runbooks/hardware-smoke.md) runbook.

## 2026-09-18
* **Update**: [overview](/overview.md) — `SSD1306` also implements `WindowAddressable` (transmit honors the window) and `Switchable` (`setDisplay(bool)`), the new `DisplayPanel` children in gpio/contracts; `DisplayPanel` itself now carries `transmit()` and extends `FormatSpecification`. Pinned by a contract test in `tests/SSD1306Test.php`; suite 26 passed.

## 2026-09-16
* **Update**: [drawing](/drawing.md) transmit() works in horizontal, vertical and page addressing with one FormatSpec; [overview](/overview.md) `invalidAddressingMode` replaces the FormatSpec exception.
* **Removal**: traps/horizontal-addressing-only (no longer true).
* **Creation**: bundle seeded for 0.8.0 — [overview](/overview.md), [connecting](/connecting.md), [configuration-object](/configuration-object.md), [drawing](/drawing.md), [settings](/settings.md), [wiring-config](/wiring-config.md), four [traps](/traps/index.md).
