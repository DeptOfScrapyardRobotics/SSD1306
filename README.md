# ssd1306

[![Latest Version on Packagist](https://img.shields.io/packagist/v/dept-of-scrapyard-robotics/ssd1306.svg)](https://packagist.org/packages/dept-of-scrapyard-robotics/ssd1306)
[![License](https://img.shields.io/packagist/l/dept-of-scrapyard-robotics/ssd1306.svg)](LICENSE)

Drive SSD1306 monochrome OLED displays from PHP over I2C or SPI, using the ScrapyardIO GPIO framework.

`dept-of-scrapyard-robotics/ssd1306` boots the panel with the datasheet init sequence and writes frames into its display RAM, whole or a window at a time. Describe the wiring in a config file, ask the circuit catalog for the panel, and send it bytes packed the way its `layout()` says, as a list or straight from memory. Contrast, orientation, inversion and the other chip settings are typed properties.

```
ext-chardev, ext-gpiod / ext-ftdi      1:1 kernel, libgpiod and libftdi calls
  → microscrap/scrapyard-linux | -ftdi   the `native` and `ftdi` drivers
    → scrapyard-io/framework             protocol managers, transactions, the circuit catalog
      → dept-of-scrapyard-robotics/ssd1306   ← this package
```

## Requirements

- PHP 8.4, 8.5 or 8.6, thread-safe or not (8.4.27 or 8.5.12 at least, the framework's floor)
- A Venusian 0.12 application with the `scrapyard-io/framework` 0.12 components (`gpio/i2c`, `gpio/spi`, `gpio/digital`, `gpio/integrated-circuits`)
- An adapter for your hardware:
  - `microscrap/scrapyard-linux` (driver `native`) for a Raspberry Pi or other Linux board
  - `microscrap/scrapyard-ftdi` (driver `ftdi`) for FTDI boards such as the FT232H

No graphics package is needed.

## Installation

```bash
composer require dept-of-scrapyard-robotics/ssd1306
```

The service provider is discovered automatically. It merges the package's wiring config under `circuits.ssd1306` and registers the panel with the circuit catalog. To publish the config into your app, run:

```bash
php computer vendor:publish --tag=ssd1306-config
```

That writes `config/circuits/ssd1306.php`, with `driver => 'none'` until you fill in your bench.

## Quick start

A 128×64 panel on a Raspberry Pi's I2C bus 1 at `0x3C`:

```php
// config/circuits/ssd1306.php
return [
    'default_config' => 'i2c',
    'configs' => [
        'i2c' => [
            'driver' => 'native',
            'device' => 1,
            'slave' => 0x3C,
            'panel' => ['width' => 128, 'height' => 64],
        ],
    ],
];
```

```php
$panel = app('circuit')->conjure('ssd1306');   // connected, reset and booted

$width = $panel->width();
$pages = $panel->height() >> 3;
$frame = array_fill(0, $width * $pages, 0x00);

for ($x = 0; $x < $width; $x++) {               // a border: top row, bottom row
    $frame[$x] |= 0x01;
    $frame[($pages - 1) * $width + $x] |= 0x80;
}
for ($page = 0; $page < $pages; $page++) {      // left and right columns
    $frame[$page * $width] = 0xFF;
    $frame[$page * $width + $width - 1] = 0xFF;
}

$panel->transmit(0, 0, $frame);
```

On a Raspberry Pi 5 that boots in about 7 ms and sends a full frame in about 28 ms.

## Connecting

`conjure('ssd1306')` reads `circuits.ssd1306`, picks `default_config` (or the config you name, `conjure('ssd1306', 'spi')`), and calls the panel's `i2c()` or `spi()` factory with that entry's keys. You can call the factories directly too. Either way you get a booted panel unless you pass `boot_now: false`.

A bus or pin device that isn't connected yet is connected by the factory. One your app already connected is shared as it is, so the panel can sit on a bus with other chips.

### I2C

```php
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306;

$panel = SSD1306::i2c('native', 1, slave: 0x3C, panel: ['height' => 32]);
```

The address is `0x3C` with the SA0 pin grounded and `0x3D` with it pulled high (`SSD1306I2CAddress`).

### SPI

A panel on an FT232H's SPI, chip select on GPIO0 (D4), DC on GPIO1 (D5), RST on GPIO2 (D6):

```php
// config/circuits/ssd1306.php
return [
    'default_config' => 'spi',
    'configs' => [
        'spi' => [
            'driver' => 'ftdi',
            'device' => 'ft232h',
            'chip_select' => 0,
            'speed' => 10_000_000,
            'dc' => ['driver' => 'ftdi', 'device' => 'ft232h', 'pin' => 1],
            'rst' => ['driver' => 'ftdi', 'device' => 'ft232h', 'pin' => 2],
            'panel' => ['width' => 128, 'height' => 64],
        ],
    ],
];
```

```php
$panel = SSD1306::spi(
    'ftdi', 'ft232h',
    dc: ['driver' => 'ftdi', 'device' => 'ft232h', 'pin' => 1],
    rst: ['driver' => 'ftdi', 'device' => 'ft232h', 'pin' => 2],
    chip_select: 0,
);
```

The chip clocks data in on the rising edge of SCLK at up to 10 MHz. `spi()` opens an unconnected bus in mode 0 and sets this chip select's clock to `speed` whatever the bus runs at. It refuses a speed above 10 MHz before touching the bus, and refuses a bus your app already opened in mode 1 or 2. Mode 3 also samples on the rising edge, so a mode 3 bus is shared. DC and RST are opened after the bus, so on an FT232H they ride the same USB context as its SPI engine. The FT232H's `chip_select` numbers are its GPIO pins: 0–3 are D4–D7, 4–11 are C0–C7.

### Building the transport yourself

```php
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Configuration;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306I2CTransport;

$slave = app('gpio.i2c')->driver('native')->connectTo(1)->register()->device(1, 0x3C);

$panel = new SSD1306(new SSD1306I2CTransport($slave), new SSD1306Configuration(height: 32), boot_now: true);
```

`SSD1306SPITransport` takes the SPI slave, the DC output and the RST output.

## Drawing

`layout()` returns `PanelLayout::MONO_PAGES`: one bit per pixel, each byte one column of one 8-row page, bit 0 at the top. The bytes run page by page and, within a page, column by column, so a 128×64 frame is 1024 bytes. The layout is the same in every addressing mode.

`transmit($x, $y, $bytes, $width, $height)` writes those bytes into the rectangle at `($x, $y)`. Leave `$width` and `$height` off for the whole panel. The panel is window-addressable, so a region write leaves the rest of the screen alone:

```php
$panel->transmit(48, 24, array_fill(0, 32 * 2, 0xFF), 32, 16);   // a solid 32×16 block: two pages of 32 columns
```

`y` and `height` cover whole 8-row pages. The bytes must number exactly width × the pages the window touches, and the window must fit on the panel; anything else is refused before a byte goes out. A 32×16 region takes about 2 ms on the Pi's I2C bus.

The window and its bytes go out as one transaction. Data is cut into packets of `max_packet_size` bytes (1024 by default). On I2C a packet can be up to 8191 bytes, the bus's 8192-byte message less the control byte. SPI has no upper bound.

### From memory

`transmitFrom($x, $y, $spans, $width, $height)` takes the same bytes, already in memory in this process, as `[address, length]` spans. No PHP string or array holds them. A bus that cannot send from memory is refused with `busCannotSend()` before anything goes out. The memory must stay valid until the call returns.

```php
// $address holds a 1024-byte frame
$panel->transmitFrom(0, 0, [[$address, 1024]]);
```

### Addressing modes

The panel takes the same bytes in horizontal, vertical and page addressing. They are in horizontal order, so in the other two modes the chip is switched to horizontal for the send and put back at its end, also when the bus stops partway. If it cannot be put back, `addressingModeNotRestored()` says so.

```php
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306AddressingMode;

$panel->addressing_mode = SSD1306AddressingMode::PAGE_ADDRESSING_MODE;
$panel->transmit(0, 0, $frame);   // same picture
```

## Settings

Every setting is a property under its configuration key name. Reading it returns the value the driver last wrote, and assigning it writes the chip and then the configuration:

```php
$panel->contrast = 0x01;          // dim
$panel->contrast = 0xFF;          // bright
$panel->invert_display = true;
$panel->display_on = false;       // display RAM keeps its contents
$panel->display_on = true;
```

| Property | Values | Command |
|---|---|---|
| `display_on` | bool | AF / AE |
| `orientation` | `SSD1306Orientation` | A0–A1, C0 / C8 |
| `contrast` | 0–255 | 81 |
| `invert_display` | bool | A7 / A6 |
| `fill_overlay_on` | bool, light every pixel | A5 / A4 |
| `start_line` | 0–63 | 40–7F |
| `display_offset` | 0–63 | D3 |
| `addressing_mode` | `SSD1306AddressingMode` | 20 |
| `supply` | `SSD1306Supply`: sets the charge pump and pre-charge together | 8D, D9 |
| `charge_pump` | bool | 8D |
| `precharge` | `SSD1306Precharge`: discharge and charge clocks | D9 |
| `data_clock` | `SSD1306DataClock`: oscillator frequency and divide ratio | D5 |
| `com_pins` | `SSD1306COMPins`: pin layout and left/right remap | DA |
| `v_com_h` | `SSD1306VoltageCommonHigh` | DB |

### Orientation

`SSD1306Orientation` is the four ways the pixels can scan: `NORMAL`, `MIRRORED_LEFT_RIGHT`, `MIRRORED_TOP_BOTTOM` and `ROTATED_180`. `NORMAL` is the chip's own order after reset; which one reads upright depends on how the glass sits on its board.

```php
$panel->orientation = SSD1306Orientation::ROTATED_180;
$panel->transmit(0, 0, $frame);
```

Send the frame again after a left/right change: the chip turns columns only for bytes written from then on. `setSegmentRemap()` and `setCOMScanReversed()` reach the two registers one at a time.

### Several settings at once

Everything inside `batch()` goes out as one transaction:

```php
$panel->transport()->batch(function () use ($panel) {
    $panel->contrast = 0x20;
    $panel->invert_display = true;
});
```

Out-of-range values throw before anything is written. `setDisplay(bool)`, `setContrast()` and the other setter methods behind these properties are public too.

## Panel configuration

A config entry's `panel` array, or `new SSD1306Configuration(...)`, sets the geometry and the values the boot sequence writes:

| Key | Default |
|---|---|
| `width` / `height` | 128 / 64 |
| `orientation` | `NORMAL` |
| `contrast` | 191 |
| `invert_display` | false |
| `start_line` | 0 |
| `supply` | `CHARGE_PUMP`; `EXTERNAL_VCC` for a panel fed 7–15 V |
| `addressing_mode` | `HORIZONTAL_ADDRESSING_MODE` |
| `max_packet_size` | 1024 |
| `com_pin_layout`, `com_left_right_remap`, `display_offset` | from the glass |
| `precharge` | from `supply` |
| `data_clock` | the chip's reset value |
| `v_com_h` | `LEVEL_UNLISTED` (0x40), what common init sequences send |

The size picks how the glass is wired (`SSD1306Glass::forSize()`). Panels taller than 32 rows (128×64) use the alternative COM pin layout and shorter ones (128×32, 96×16) the sequential one. Set `com_pin_layout` for a panel that differs; with the wrong one every other row is blank or doubled. An unknown `panel` key throws, naming the key.

## Errors

Everything throws `SSD1306Exception`, which descends from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`.

Every transaction is checked. A part the bus refuses throws `writeFailed`, naming it. An I2C panel that is missing, unpowered or at another address doesn't acknowledge, so `conjure()` throws instead of returning a panel that shows nothing. SPI has no acknowledge, so a missing SPI panel can't be detected from the bus.

| Factory | When |
|---|---|
| `notConnected` | the protocol driver handed back no bus or pin |
| `spiClockOutOfRange` | `speed` outside 1 Hz – 10 MHz |
| `wrongSpiMode` | the SPI bus is already open in mode 1 or 2 |
| `incompletePin` | a `dc` or `rst` config is missing `driver`, `device` or `pin` |
| `writeFailed` | the bus did not take a part of what was sent |
| `busCannotSend` | the bus cannot perform it at all, such as a send from memory; nothing was sent |
| `windowOutsidePanel`, `wrongByteCount` | a transmit's window is off the panel, or its bytes do not fill it |
| `addressingModeNotRestored` | the bus failed partway and the mode could not be put back |
| `invalidPacketSize` | `max_packet_size` below 1, or above 8191 on I2C |
| `invalidProperty` | an unknown property, configuration key or `panel` key |

A number outside its register's range throws, naming the setting and the range.

## Closing

```php
$panel->close();
```

On SPI this releases the DC and RST pins. The bus connection belongs to its driver and stays open for other chips. The panel keeps showing its last frame; set `display_on = false` first to blank it.

## Configuration

| Key | Default | Meaning |
|---|---|---|
| `default_config` | `'i2c'` | which entry under `configs` `conjure()` uses |
| `configs.<name>.protocol` | the entry's name | `i2c` or `spi`, so an app can keep `left` and `right` panels |
| `configs.i2c.driver` | `'none'` | I2C adapter: `native` or `ftdi` |
| `configs.i2c.device` | `''` | bus number, or `ft232h` |
| `configs.i2c.slave` | `0x3C` | panel address |
| `configs.spi.driver` | `'none'` | SPI adapter |
| `configs.spi.device` | `''` | SPI bus |
| `configs.spi.chip_select` | `0` | chip select |
| `configs.spi.speed` | `10_000_000` | this chip select's clock in Hz, up to 10 MHz |
| `configs.spi.dc` / `rst` | pins 0 / 1 | `driver`, `device`, `pin` for each line |
| `configs.*.panel` | 128 × 64 | `SSD1306Configuration` arguments by name |
| `configs.*.boot_now` | `true` | boot during `conjure()` |

## Upgrading from 0.11.0

| 0.11.0 | 0.12 |
|---|---|
| `formatSpec()`, the `venusian-surface/*` requirements | `layout()`, which returns `PanelLayout::MONO_PAGES` |
| `map_line_0_to_line_127`, `reverse_line_scan_direction` | `orientation` |
| `alternative_com_pins` | `com_pin_layout` |
| `enable_com_lr_remap` | `com_left_right_remap` |
| `com_pins_config`, `SSD1306COMPinsHWConfig` | `com_pins`, `SSD1306COMPins` |
| `powered_by_host_device: true` / `false` | `supply: CHARGE_PUMP` / `EXTERNAL_VCC`, which also sets the charge pump |
| `SSD1306DataClock`'s eight bools | `oscillator_frequency` and `divide_ratio` |
| `SSD1306VoltageCommonHigh::LEVEL_077_ALT` | `LEVEL_UNLISTED` |
| `setMultiplexRatio()` took the rows less one and refused a 16-row panel | it takes the rows, 16–64 |
| `transmit()` sent a list of any length | the list must fill its window |
| driver `usb` | driver `ftdi` |

## Testing

```bash
composer install
vendor/bin/pest
```

The suite runs against recording fake buses and pins, so it needs no hardware.

## Security

The driver writes commands and display data to hardware the PHP process can open. See [SECURITY.md](SECURITY.md) for the support policy and how to report a vulnerability.

## License

MIT. See [LICENSE](LICENSE).
