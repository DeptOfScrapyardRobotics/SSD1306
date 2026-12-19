# Agent guidelines — dept-of-scrapyard-robotics/ssd1306

## Knowledge Bundle (OKF)

This package ships an Open Knowledge Format bundle at [`.okf/`](.okf/) (excluded from the Composer dist via `.gitattributes` `export-ignore`). Before changing code or advising on this package: read [`.okf/index.md`](.okf/index.md) first, open only the concepts the task needs, prefer `status: stable` over `draft`. When you learn something durable, update the affected concept(s), bump `generated.at`, and append [`.okf/log.md`](.okf/log.md); new or changed concepts stay `status: draft` until a human verifies them. The bundle documents the package, never a session.

Do **not** create `.okf` folders under `src/*` — knowledge for this package lives at the package root only. Catalog, transport and adapter semantics belong to `scrapyard-io/framework`'s bundle, point there, do not restate them here.

## Where this package sits

`ext-chardev`, `ext-gpiod` / `ext-ftdi` → `microscrap/scrapyard-*` → `scrapyard-io/framework` (protocol managers, transports, the circuit catalog, `DisplayPanel`) → **`dept-of-scrapyard-robotics/ssd1306`** (panel driver) → apps.

## Package rules (quick) — 0.12.x

- Composer: `dept-of-scrapyard-robotics/ssd1306` **0.12.0**. PHP `~8.4.27||^8.5.12`. Namespace `DeptOfScrapyardRobotics\Displays\SSD1306\` → `src/`.
- **Requires split components only**: `gpio/contracts`, `gpio/integrated-circuits`, `gpio/nuts-and-bolts`, `venusian-voyager/nuts-and-bolts`, `venusian-voyager/vessel`. Never `scrapyard-io/framework`, `venusian/framework` or any graphics package. Protocol components and adapters are `suggest`; requires follow imports.
- **Panel = `Bootable` + `StatesLayout` + `WindowAddressable` + `Switchable` + `TransmitsFromMemory`.** Not `RefreshesOnCommand`: the SSD1306 shows on write. `layout()` is `MONO_PAGES` in every addressing mode. A window and its bytes are one transaction, in horizontal order; another mode is switched for the send and put back.
- **Factories are the config shape.** `ConjuresSSD1306` gives `i2c()` and `spi()`, whose parameters are exactly a `circuits.ssd1306.configs.*` entry's keys; `panel` = `SSD1306Configuration` ctor args by name through `fromArray()`. The provider catalogs `ssd1306` (`SSD1306CatalogIc`). A new config key = a new factory parameter, and the reverse. Bus first, DC and RST after.
- **SPI is mode 0 or 3, ≤ 10 MHz.** `spi()` opens an unconnected bus in `SPIMode::MODE_0`, clocks its chip select through the transport's `speed()`, refuses a shared bus in mode 1 or 2. Limits live in `SSD1306SPIClock`.
- **Everything is a transaction.** Transports record into a `Transaction` and run it with `TransactionRunner`; a conversation of several commands goes in `batch()`. Never call the bus's own `write()`. The package never copies memory and never names a bus kind or driver.
- **Every transaction is checked.** A refused part throws `writeFailed` naming it. I2C packets ≤ 8191 bytes.
- **One name per setting.** Magic properties read and write under the `SSD1306Configuration` key; setters write the chip, then the configuration; reads never touch the chip. A new setting gets its key, its setter, its `__get` / `__set` arm and a row in the property dataset test.
- **Registers on three levels.** A register with more than one setting is a `readonly` `DataRegister` whose fields are named for what they do, never for bits; enums hold the field's own value and the breakout places it; `fromByte()` then `toByte()` gives the byte back, and a test proves it. What describes the glass is in `SSD1306Glass`. A question several registers answer together is an enum (`SSD1306Orientation`, `SSD1306Supply`), with the registers still reachable.
- **Reach the framework through the container.** 0.12 has no protocol aliases or facades. Factories resolve `gpio.i2c` / `gpio.spi` / `gpio.digital` from `ControlPanel::getInstance()`; apps call `app('circuit')->conjure()`.
- **Config** merges under `circuits.ssd1306`; publish tag `ssd1306-config` → `config/circuits/ssd1306.php`. Package defaults are `driver => 'none'`.
- **Exceptions** descend from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException` → `GPIOLevelException`.
- Enums int-backed, FULLY UPPERCASE cases. No class constants. `is_null($x)` over `$x === null`.

## Verification

```bash
vendor/bin/pest            # recording fake buses and pins; no hardware
```

Run it as `.okf/runbooks/testing.md` describes; CI runs it on Ubuntu and macOS, PHP 8.4 to 8.6, NTS and ZTS.

Run it under NTS and ZTS PHP before every commit. Suites stay hardware-free: panels are for scratch smoke scripts, never committed and never in `tests/`. `.okf/runbooks/hardware-smoke.md` has the script's shape.

Hardware truth: a 128×64 SSD1306 at `0x3C` on a Raspberry Pi 5's I2C bus 1, and one on an FT232H over SPI with chip select on GPIO0 (D4), DC on GPIO1 (D5), RST on GPIO2 (D6). A frame is proven only when someone watched the panel show it.
