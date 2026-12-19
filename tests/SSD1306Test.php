<?php

use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306COMPins;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306DataClock;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306Precharge;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306AddressingMode;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306COMPinLayout;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306Orientation;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306Supply;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306VoltageCommonHigh;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Configuration;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeI2CTransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeOutputPin;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeSPITransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306I2CTransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306SPITransport;
use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;
use GeneralPurposeIO\Contracts\IntegratedCircuits\PanelLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshesOnCommand;
use GeneralPurposeIO\Contracts\IntegratedCircuits\StatesLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\Switchable;
use GeneralPurposeIO\Contracts\IntegratedCircuits\WindowAddressable;

/** The datasheet init sequence with this package's defaults. */
function bootCommands(): array
{
    return [
        0xAE,             // display off
        0xD5, 0x80,       // clock divide / oscillator
        0xA8, 0x3F,       // multiplex = height - 1
        0xD3, 0x00,       // display offset
        0x40,             // start line 0
        0x8D, 0x14,       // charge pump on
        0x20, 0x00,       // horizontal addressing
        0xA0, 0xC0,       // orientation: segments and rows in the chip's own order
        0xDA, 0x12,       // COM pins
        0x81, 0xBF,       // contrast 191
        0xD9, 0xF1,       // pre-charge
        0xDB, 0x40,       // VCOMH
        0xA4,             // resume from RAM
        0xA6,             // normal, not inverted
        0x2E,             // stop scrolling
        0xAF,             // display on
    ];
}

/** @return array{0: SSD1306, 1: FakeI2CTransport} a booted panel; the write boot made is cleared */
function i2cPanel(?SSD1306Configuration $config = null): array
{
    $bus = new FakeI2CTransport;
    $panel = new SSD1306(new SSD1306I2CTransport($bus), $config ?? new SSD1306Configuration, boot_now: true);
    $bus->writes = [];

    return [$panel, $bus];
}

/** @return list<int> what a panel with $config is sent on boot, the control byte off */
function bootedWith(SSD1306Configuration $config): array
{
    $bus = new FakeI2CTransport;
    new SSD1306(new SSD1306I2CTransport($bus), $config, boot_now: true);

    return array_slice($bus->writes[0], 1);
}

/** @return array{0: SSD1306, 1: FakeSPITransport, 2: FakeOutputPin, 3: FakeOutputPin} */
function spiPanel(): array
{
    $dc = new FakeOutputPin(24);
    $rst = new FakeOutputPin(25);
    $spi = new FakeSPITransport(0);
    $spi->dc = $dc;
    $panel = new SSD1306(new SSD1306SPITransport($spi, $dc, $rst), new SSD1306Configuration, boot_now: true);

    return [$panel, $spi, $dc, $rst];
}

it('is a switchable panel with a window, and says how its pixels are packed', function (): void {
    [$panel] = i2cPanel(new SSD1306Configuration(width: 128, height: 32));

    expect($panel)->toBeInstanceOf(StatesLayout::class)
        ->and($panel)->toBeInstanceOf(WindowAddressable::class)
        ->and($panel)->toBeInstanceOf(Switchable::class)
        ->and($panel)->not->toBeInstanceOf(RefreshesOnCommand::class)
        ->and($panel->layout())->toBe(PanelLayout::MONO_PAGES)
        ->and($panel->width())->toBe(128)
        ->and($panel->height())->toBe(32);
});

it('boots over I2C with the datasheet init sequence, one message behind one 0x00 control byte', function (): void {
    $bus = new FakeI2CTransport;
    $panel = new SSD1306(new SSD1306I2CTransport($bus), new SSD1306Configuration, boot_now: true);

    expect($panel->hasBooted())->toBeTrue()
        ->and($panel->display_on)->toBeTrue()
        ->and($bus->writes)->toBe([[0x00, ...bootCommands()]]);
});

it('boots over SPI: pulses RST, then sends the sequence with DC low', function (): void {
    [, $spi, , $rst] = spiPanel();

    expect($rst->levels)->toBe([true, false, true])
        ->and($spi->writes)->toBe([['cmd', bootCommands()]]);
});

it('boots each usual size with its rows and COM pins', function (int $width, int $height, array $mux, array $com_pins): void {
    $sent = bootedWith(new SSD1306Configuration(width: $width, height: $height));

    expect(array_slice($sent, 3, 2))->toBe($mux)
        ->and(array_slice($sent, 14, 2))->toBe($com_pins);
})->with([
    '128×64' => [128, 64, [0xA8, 0x3F], [0xDA, 0x12]],
    '128×32' => [128, 32, [0xA8, 0x1F], [0xDA, 0x02]],
    '96×16' => [96, 16, [0xA8, 0x0F], [0xDA, 0x02]],
]);

it('applies every boot setting from the configuration', function (): void {
    expect(bootedWith(SSD1306Configuration::fromArray([
        'contrast' => 0x10,
        'start_line' => 5,
        'display_offset' => 3,
        'invert_display' => true,
        'orientation' => SSD1306Orientation::ROTATED_180,
        'com_pin_layout' => SSD1306COMPinLayout::SEQUENTIAL,
        'com_left_right_remap' => true,
        'supply' => SSD1306Supply::EXTERNAL_VCC,
        'data_clock' => new SSD1306DataClock(15, 2),
        'v_com_h' => SSD1306VoltageCommonHigh::LEVEL_083,
        'addressing_mode' => SSD1306AddressingMode::PAGE_ADDRESSING_MODE,
    ])))->toBe([
        0xAE, 0xD5, 0xF1, 0xA8, 0x3F, 0xD3, 0x03, 0x45, 0x8D, 0x10, 0x20, 0x02, 0xA1, 0xC8, 0xDA, 0x22,
        0x81, 0x10, 0xD9, 0x22, 0xDB, 0x30, 0xA4, 0xA7, 0x2E, 0xAF,
    ]);
});

it('lets a pre-charge of its own stand over the supply\'s', function (): void {
    expect(array_slice(bootedWith(new SSD1306Configuration(precharge: new SSD1306Precharge(8, 8))), 18, 2))->toBe([0xD9, 0x88]);
});

it('transmits a frame into the column and page window it covers, over I2C', function (): void {
    [$panel, $bus] = i2cPanel();

    $panel->transmit(8, 16, array_fill(0, 32, 0xFF), 16, 16);

    expect($bus->writes)->toBe([
        [0x00, 0x21, 8, 23, 0x22, 2, 3],
        [0x40, ...array_fill(0, 32, 0xFF)],
    ]);
});

it('transmits over SPI: the window with DC low, the bytes with DC high', function (): void {
    [$panel, $spi] = spiPanel();
    $spi->writes = [];

    $panel->transmit(0, 0, [1, 2, 3], 3, 8);

    expect($spi->writes)->toBe([['cmd', [0x21, 0, 2, 0x22, 0, 0]], ['data', [1, 2, 3]]]);
});

it('transmits a whole frame by default', function (): void {
    [$panel, $bus] = i2cPanel();

    $panel->transmit(0, 0, array_fill(0, 1024, 0x00));

    expect($bus->writes[0])->toBe([0x00, 0x21, 0, 127, 0x22, 0, 7])
        ->and($bus->writes[1])->toHaveCount(1025);
});

it('takes the same bytes in every mode, switching to horizontal for the send and back', function (SSD1306AddressingMode $mode): void {
    [$panel, $bus] = i2cPanel(new SSD1306Configuration(addressing_mode: $mode));

    $panel->transmit(8, 16, [1, 2, 3, 4, 5, 6], 3, 16);

    expect($bus->writes)->toBe([
        [0x00, 0x20, 0x00, 0x21, 8, 10, 0x22, 2, 3],
        [0x40, 1, 2, 3, 4, 5, 6],
        [0x00, 0x20, $mode->value],
    ])->and($panel->addressing_mode)->toBe($mode);
})->with([SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE, SSD1306AddressingMode::PAGE_ADDRESSING_MODE]);

it('cuts a list into packets of the configured size, each behind its own control byte', function (): void {
    [$panel, $bus] = i2cPanel(new SSD1306Configuration(max_packet_size: 4));

    $panel->transmit(0, 0, range(1, 10), 10, 8);

    expect(array_slice($bus->writes, 1))->toBe([[0x40, 1, 2, 3, 4], [0x40, 5, 6, 7, 8], [0x40, 9, 10]]);
});

it('refuses a window off the panel, and bytes that do not fill it, before sending anything', function (): void {
    [$panel, $bus] = i2cPanel();

    expect(fn () => $panel->transmit(120, 0, array_fill(0, 16, 0), 16, 8))->toThrow(SSD1306Exception::class, 'window 16×8 at (120, 0) does not fit')
        ->and(fn () => $panel->transmit(0, 0, [1, 2, 3], 4, 8))->toThrow(SSD1306Exception::class, 'needs 4 bytes for its window (width × pages), and was given 3')
        ->and($bus->writes)->toBe([]);
});

it('writes each setting to the chip and reads it back under the same name', function (string $name, mixed $value, array $commands): void {
    [$panel, $bus] = i2cPanel();

    $panel->{$name} = $value;

    expect($panel->{$name})->toEqual($value)
        ->and($panel->config()->get($name))->toEqual($value)
        ->and($bus->writes)->toBe([[0x00, ...$commands]]);
})->with([
    'display_on' => ['display_on', false, [0xAE]],
    'display_offset' => ['display_offset', 9, [0xD3, 9]],
    'contrast' => ['contrast', 0x7F, [0x81, 0x7F]],
    'start_line' => ['start_line', 12, [0x4C]],
    'supply' => ['supply', SSD1306Supply::EXTERNAL_VCC, [0x8D, 0x10, 0xD9, 0x22, 0xAF]],
    'charge_pump' => ['charge_pump', false, [0x8D, 0x10]],
    'precharge' => ['precharge', new SSD1306Precharge(3, 4), [0xD9, 0x43]],
    'data_clock' => ['data_clock', new SSD1306DataClock(15, 1), [0xD5, 0xF0]],
    'addressing_mode' => ['addressing_mode', SSD1306AddressingMode::PAGE_ADDRESSING_MODE, [0x20, 0x02]],
    'orientation' => ['orientation', SSD1306Orientation::ROTATED_180, [0xA1, 0xC8]],
    'com_pins' => ['com_pins', new SSD1306COMPins(SSD1306COMPinLayout::SEQUENTIAL, true), [0xDA, 0x22]],
    'v_com_h' => ['v_com_h', SSD1306VoltageCommonHigh::LEVEL_065, [0xDB, 0x00]],
    'fill_overlay_on' => ['fill_overlay_on', true, [0xA5]],
    'invert_display' => ['invert_display', true, [0xA7]],
]);

it('turns the picture one register at a time too', function (): void {
    [$panel, $bus] = i2cPanel();

    $panel->setSegmentRemap(true);
    $half = $panel->orientation;
    $panel->setCOMScanReversed(true);

    expect($half)->toBe(SSD1306Orientation::MIRRORED_LEFT_RIGHT)
        ->and($panel->orientation)->toBe(SSD1306Orientation::ROTATED_180)
        ->and($bus->writes)->toBe([[0x00, 0xA1], [0x00, 0xC8]]);
});

it('sends an app\'s own batch of settings as one message', function (): void {
    [$panel, $bus] = i2cPanel();

    $panel->transport()->batch(function () use ($panel): void {
        $panel->contrast = 0x20;
        $panel->invert_display = true;
        $panel->setPagePosition(0x2A, 3);
    });

    expect($bus->writes)->toBe([[0x00, 0x81, 0x20, 0xA7, 0x0A, 0x12, 0xB3]]);
});

it('refuses out-of-range settings and unknown names', function (): void {
    [$panel, $bus] = i2cPanel();

    expect(fn () => $panel->contrast = 256)->toThrow(SSD1306Exception::class, 'contrast 256 is outside 0 to 255')
        ->and(fn () => $panel->display_offset = 64)->toThrow(SSD1306Exception::class, 'display offset 64')
        ->and(fn () => $panel->start_line = -1)->toThrow(SSD1306Exception::class, 'start line -1')
        ->and(fn () => $panel->setMultiplexRatio(15))->toThrow(SSD1306Exception::class, 'multiplex ratio 15 is outside 16 to 64')
        ->and(fn () => $panel->nope)->toThrow(SSD1306Exception::class, "Invalid property 'nope'")
        ->and(fn () => $panel->nope = 1)->toThrow(SSD1306Exception::class, "Invalid property 'nope'")
        ->and(fn () => $panel->config()->get('nope'))->toThrow(CircuitException::class, "'nope'")
        ->and(fn () => SSD1306Configuration::fromArray(['widht' => 96]))->toThrow(SSD1306Exception::class, "Invalid property 'widht'")
        ->and(fn () => new SSD1306Configuration(contrast: 300))->toThrow(SSD1306Exception::class, 'contrast 300')
        ->and($bus->writes)->toBe([]);
});

it('fails boot when the I2C panel does not acknowledge, and stays unbooted', function (): void {
    $bus = new FakeI2CTransport;
    $bus->nack_from = 0;
    $panel = new SSD1306(new SSD1306I2CTransport($bus), new SSD1306Configuration);

    expect(fn () => $panel->boot())->toThrow(SSD1306Exception::class, 'SSD1306 command 0xAE, 0xD5, ')
        ->and($panel->hasBooted())->toBeFalse();
});

it('names the part of a transmit the bus did not take', function (): void {
    [$panel, $bus] = i2cPanel();
    $bus->nack_from = 1;

    expect(fn () => $panel->transmit(0, 0, [1, 2, 3], 3, 8))->toThrow(SSD1306Exception::class, 'SSD1306 data write failed')
        ->and(fn () => $panel->contrast = 1)->toThrow(SSD1306Exception::class, 'SSD1306 command 0x81 write failed')
        ->and($panel->contrast)->toBe(191);
});

it('bounds the packet size by what the bus takes in one write', function (): void {
    $pin = new FakeOutputPin(1);

    expect(fn () => new SSD1306I2CTransport(new FakeI2CTransport, 8192))->toThrow(SSD1306Exception::class, 'max_packet_size 8192 must be at least 1 and at most 8191')
        ->and(fn () => new SSD1306I2CTransport(new FakeI2CTransport, 0))->toThrow(SSD1306Exception::class, 'max_packet_size 0')
        ->and(new SSD1306SPITransport(new FakeSPITransport(0), $pin, $pin, 65536))->toBeInstanceOf(SSD1306SPITransport::class);
});

it('releases DC and RST on close and leaves the bus to its driver', function (): void {
    [$panel, $spi, $dc, $rst] = spiPanel();

    $panel->close();

    expect($dc->closed())->toBeTrue()
        ->and($rst->closed())->toBeTrue()
        ->and($spi->closed())->toBeFalse();
});
