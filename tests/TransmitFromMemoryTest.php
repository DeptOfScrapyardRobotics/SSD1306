<?php

use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306AddressingMode;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Configuration;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeI2CTransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeMemoryI2CTransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeMemorySPITransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeOutputPin;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306I2CTransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306SPITransport;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;

/**
 * Addresses in these tests are plain numbers: the fake buses record them and read nothing, so no memory is behind them.
 * A send from memory on I2C is recorded as ['lead' => [0x40], 'spans' => …].
 */

/** A booted panel on a memory-capable I2C fake, in $mode; the write boot made is cleared. */
function memoryPanel(SSD1306AddressingMode $mode = SSD1306AddressingMode::HORIZONTAL_ADDRESSING_MODE, int $packet = 1024): array
{
    $bus = new FakeMemoryI2CTransport;
    $panel = new SSD1306(new SSD1306I2CTransport($bus), new SSD1306Configuration(addressing_mode: $mode, max_packet_size: $packet), boot_now: true);
    $bus->forget();

    return [$panel, $bus];
}

function fromMemory(array $spans): array
{
    return ['lead' => [0x40], 'spans' => $spans];
}

it('sends a whole frame from memory: the window, then the spans behind one 0x40', function (): void {
    [$panel, $bus] = memoryPanel();

    $panel->transmitFrom(0, 0, [[0x1000, 1024]]);

    expect($panel)->toBeInstanceOf(TransmitsFromMemory::class)
        ->and($bus->writes)->toBe([
            [0x00, 0x21, 0, 127, 0x22, 0, 7],
            fromMemory([[0x1000, 1024]]),
        ]);
});

it('cuts spans at packet boundaries by address, never touching a byte', function (): void {
    [$panel, $bus] = memoryPanel(packet: 16);

    $panel->transmitFrom(8, 8, [[0x1000, 10], [0x2000, 22]], 16, 16);

    expect($bus->writes)->toBe([
        [0x00, 0x21, 8, 23, 0x22, 1, 2],
        fromMemory([[0x1000, 10], [0x2000, 6]]),
        fromMemory([[0x2006, 16]]),
    ]);
});

it('sends from memory over SPI with DC high', function (): void {
    $dc = new FakeOutputPin(24);
    $spi = new FakeMemorySPITransport(0);
    $spi->dc = $dc;
    $panel = new SSD1306(new SSD1306SPITransport($spi, $dc, new FakeOutputPin(25)), new SSD1306Configuration(max_packet_size: 512), boot_now: true);
    $spi->writes = [];

    $panel->transmitFrom(0, 0, [[0x1000, 1024]]);

    expect($spi->writes)->toBe([
        ['cmd', [0x21, 0, 127, 0x22, 0, 7]],
        ['memory', [[0x1000, 512]]],
        ['memory', [[0x1200, 512]]],
    ]);
});

it('switches another mode to horizontal for the send and back', function (SSD1306AddressingMode $mode): void {
    [$panel, $bus] = memoryPanel($mode);

    $panel->transmitFrom(32, 16, [[0x1000, 64]], 32, 16);

    expect($bus->writes)->toBe([
        [0x00, 0x20, 0x00, 0x21, 32, 63, 0x22, 2, 3],
        fromMemory([[0x1000, 64]]),
        [0x00, 0x20, $mode->value],
    ])->and($panel->addressing_mode)->toBe($mode);
})->with([SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE, SSD1306AddressingMode::PAGE_ADDRESSING_MODE]);

it('puts the mode back when the bus stops partway, and throws what stopped it', function (): void {
    [$panel, $bus] = memoryPanel(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE);
    $bus->refuse_memory = true;

    expect(fn () => $panel->transmitFrom(0, 0, [[0x1000, 1024]]))
        ->toThrow(SSD1306Exception::class, 'SSD1306 data write failed')
        ->and(end($bus->writes))->toBe([0x00, 0x20, 0x01]);
});

it('says so when the mode cannot be put back, keeping the send\'s failure as the cause', function (): void {
    [$panel, $bus] = memoryPanel(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE);
    $bus->refuse_memory = true;
    $bus->refuse = [2];

    try {
        $panel->transmitFrom(0, 0, [[0x1000, 1024]]);
        $thrown = null;
    } catch (SSD1306Exception $e) {
        $thrown = $e;
    }

    expect($thrown?->getMessage())->toContain('could not put VERTICAL_ADDRESSING_MODE back')
        ->and($thrown?->getPrevious()?->getMessage())->toContain('SSD1306 data write failed');
});

it('counts every page a window touches, and refuses any other number of bytes before sending', function (): void {
    [$panel, $bus] = memoryPanel();

    expect(fn () => $panel->transmitFrom(0, 5, [[0x1000, 10]], 10, 4))
        ->toThrow(SSD1306Exception::class, 'needs 20 bytes for its window (width × pages), and was given 10')
        ->and($bus->writes)->toBe([]);

    $panel->transmitFrom(0, 5, [[0x1000, 20]], 10, 4);

    expect($bus->writes[0])->toBe([0x00, 0x21, 0, 9, 0x22, 0, 1]);
});

it('refuses a bus that cannot send from memory before sending anything', function (): void {
    $bus = new FakeI2CTransport;
    $panel = new SSD1306(new SSD1306I2CTransport($bus), new SSD1306Configuration, boot_now: true);
    $bus->writes = [];

    expect(fn () => $panel->transmitFrom(0, 0, [[0x1000, 1024]]))
        ->toThrow(SSD1306Exception::class, 'SSD1306 cannot send this on its bus ['.FakeI2CTransport::class.']')
        ->and($bus->writes)->toBe([]);
});
