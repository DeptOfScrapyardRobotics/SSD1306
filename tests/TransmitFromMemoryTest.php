<?php

use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306AddressingMode;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Configuration;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeI2CTransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeMemoryI2CTransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeMemorySPITransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeOutputPin;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeSPITransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306I2CTransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306SPITransport;
use GeneralPurposeIO\Contracts\I2C\WritesLeadFromMemory;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;
use GeneralPurposeIO\Contracts\NutsAndBolts\WritesFromMemory;
use Surface\Contracts\NutsAndBolts\StatesFormat;

/**
 * Addresses in these tests are plain numbers: the fake buses record them and read nothing, so no memory is behind them.
 * A command on I2C is recorded as [0x00, opcode, …], a send from memory as ['lead' => [0x40], 'spans' => …].
 */

/** A booted panel on a memory-capable I2C fake, in $mode; the writes boot made are cleared. */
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

it('transmits from memory and states its format', function (): void {
    [$panel] = memoryPanel();

    expect($panel)->toBeInstanceOf(TransmitsFromMemory::class)
        ->and($panel)->toBeInstanceOf(StatesFormat::class)
        ->and($panel->formatSpec()->describe())->toBe('1-bit vertical pages, low bit first');
});

it('sends a whole frame from memory in horizontal mode: window, then the spans behind one 0x40, no mode command', function (): void {
    [$panel, $bus] = memoryPanel();

    $panel->transmitFrom(0, 0, [[0x1000, 1024]]);

    expect($bus->writes)->toBe([
        [0x00, 0x21, 0, 127],
        [0x00, 0x22, 0, 7],
        fromMemory([[0x1000, 1024]]),
    ]);
});

it('cuts spans at packet boundaries by address, never touching a byte', function (): void {
    [$panel, $bus] = memoryPanel(packet: 16);

    $panel->transmitFrom(8, 8, [[0x1000, 10], [0x2000, 22]], 16, 16);

    expect($bus->writes)->toBe([
        [0x00, 0x21, 8, 23],
        [0x00, 0x22, 1, 2],
        fromMemory([[0x1000, 10], [0x2000, 6]]),
        fromMemory([[0x2006, 16]]),
    ]);
});

it('places each page on its own in page mode and sends that page\'s spans, no mode command', function (): void {
    [$panel, $bus] = memoryPanel(SSD1306AddressingMode::PAGE_ADDRESSING_MODE);

    $panel->transmitFrom(20, 0, [[0x1000, 5], [0x2000, 11]], 8, 16);

    expect($bus->writes)->toBe([
        [0x00, 0x04], [0x00, 0x11], [0x00, 0xB0],
        fromMemory([[0x1000, 5], [0x2000, 3]]),
        [0x00, 0x04], [0x00, 0x11], [0x00, 0xB1],
        fromMemory([[0x2003, 8]]),
    ]);
});

it('sends a whole frame from memory in vertical mode in horizontal order: mode to horizontal, window, data, mode to vertical', function (): void {
    [$panel, $bus] = memoryPanel(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE);

    $panel->transmitFrom(0, 0, [[0x1000, 1024]]);

    expect($bus->writes)->toBe([
        [0x00, 0x20, 0x00],
        [0x00, 0x21, 0, 127],
        [0x00, 0x22, 0, 7],
        fromMemory([[0x1000, 1024]]),
        [0x00, 0x20, 0x01],
    ])->and($panel->getAddressingMode())->toBe(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE);
});

it('sends a region from memory in vertical mode in the same order', function (): void {
    [$panel, $bus] = memoryPanel(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE);

    $panel->transmitFrom(32, 16, [[0x1000, 64]], 32, 16);

    expect($bus->writes)->toBe([
        [0x00, 0x20, 0x00],
        [0x00, 0x21, 32, 63],
        [0x00, 0x22, 2, 3],
        fromMemory([[0x1000, 64]]),
        [0x00, 0x20, 0x01],
    ]);
});

it('puts vertical mode back when the bus refuses the send from memory, and throws the refusal', function (): void {
    [$panel, $bus] = memoryPanel(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE);
    $bus->refuse_memory = true;

    expect(fn () => $panel->transmitFrom(0, 0, [[0x1000, 1024]]))
        ->toThrow(SSD1306Exception::class, 'SSD1306 data write failed: -1 of 1025 bytes.')
        ->and(end($bus->writes))->toBe([0x00, 0x20, 0x01]);
});

it('puts vertical mode back when the send throws before reaching the bus, and throws what it threw', function (): void {
    $bus = new FakeI2CTransport;
    $panel = new SSD1306(new SSD1306I2CTransport($bus), new SSD1306Configuration(addressing_mode: SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE), boot_now: true);
    $bus->writes = [];

    expect(fn () => $panel->transmitFrom(0, 0, [[0x1000, 1024]]))
        ->toThrow(SSD1306Exception::class, 'does not implement '.WritesLeadFromMemory::class)
        ->and($bus->writes)->toBe([
            [0x00, 0x20, 0x00],
            [0x00, 0x21, 0, 127],
            [0x00, 0x22, 0, 7],
            [0x00, 0x20, 0x01],
        ]);
});

it('says so by name when vertical mode cannot be put back, keeping the restore failure as its cause', function (): void {
    [$panel, $bus] = memoryPanel(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE);
    $bus->refuse = [4];

    try {
        $panel->transmitFrom(0, 0, [[0x1000, 1024]]);
        $thrown = null;
    } catch (SSD1306Exception $e) {
        $thrown = $e;
    }

    expect($thrown?->getMessage())->toBe('SSD1306 could not put VERTICAL_ADDRESSING_MODE back after a send from memory; the chip is left in horizontal addressing mode.')
        ->and($thrown?->getPrevious()?->getMessage())->toBe('SSD1306 command 0x20 write failed: -1 of 3 bytes. Check the panel\'s power, wiring and address.');
});

it('keeps the send failure as the cause when both the send and the restore fail', function (): void {
    [$panel, $bus] = memoryPanel(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE);
    $bus->refuse_memory = true;
    $bus->refuse = [4];

    try {
        $panel->transmitFrom(0, 0, [[0x1000, 1024]]);
        $thrown = null;
    } catch (SSD1306Exception $e) {
        $thrown = $e;
    }

    expect($thrown?->getMessage())->toContain('could not put VERTICAL_ADDRESSING_MODE back')
        ->and($thrown?->getPrevious()?->getMessage())->toBe('SSD1306 data write failed: -1 of 1025 bytes. Check the panel\'s power, wiring and address.');
});

it('puts vertical mode back when the command to horizontal throws, and throws that command\'s failure', function (): void {
    [$panel, $bus] = memoryPanel(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE);
    $bus->refuse = [0];

    expect(fn () => $panel->transmitFrom(0, 0, [[0x1000, 1024]]))
        ->toThrow(SSD1306Exception::class, 'SSD1306 command 0x20 write failed: -1 of 3 bytes.')
        ->and($bus->writes)->toBe([[0x00, 0x20, 0x01]]);
});

it('names the failed restore when the command to horizontal throws and the restore fails too, keeping the first failure as its cause', function (): void {
    [$panel, $bus] = memoryPanel(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE);
    $bus->refuse = [0, 1];

    try {
        $panel->transmitFrom(0, 0, [[0x1000, 1024]]);
        $thrown = null;
    } catch (SSD1306Exception $e) {
        $thrown = $e;
    }

    expect($thrown?->getMessage())->toContain('could not put VERTICAL_ADDRESSING_MODE back')
        ->and($thrown?->getPrevious()?->getMessage())->toBe('SSD1306 command 0x20 write failed: -1 of 3 bytes. Check the panel\'s power, wiring and address.')
        ->and($bus->writes)->toBe([]);
});

it('refuses spans that hold fewer bytes than the window before any command, in every mode', function (SSD1306AddressingMode $mode): void {
    [$panel, $bus] = memoryPanel($mode);

    expect(fn () => $panel->transmitFrom(0, 0, [[0x1000, 1000], [0x2000, 23]]))
        ->toThrow(SSD1306Exception::class, 'SSD1306 transmitFrom() needs 1024 bytes for its window (width × pages), and the spans hold 1023.')
        ->and($bus->writes)->toBe([]);
})->with([
    'horizontal' => [SSD1306AddressingMode::HORIZONTAL_ADDRESSING_MODE],
    'vertical' => [SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE],
    'page' => [SSD1306AddressingMode::PAGE_ADDRESSING_MODE],
]);

it('refuses spans that hold more bytes than the window before any command, in every mode', function (SSD1306AddressingMode $mode): void {
    [$panel, $bus] = memoryPanel($mode);

    expect(fn () => $panel->transmitFrom(32, 16, [[0x1000, 65]], 32, 16))
        ->toThrow(SSD1306Exception::class, 'needs 64 bytes for its window (width × pages), and the spans hold 65.')
        ->and($bus->writes)->toBe([]);
})->with([
    'horizontal' => [SSD1306AddressingMode::HORIZONTAL_ADDRESSING_MODE],
    'vertical' => [SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE],
    'page' => [SSD1306AddressingMode::PAGE_ADDRESSING_MODE],
]);

it('counts every page a window touches when it starts and ends inside pages', function (): void {
    [$panel, $bus] = memoryPanel();

    expect(fn () => $panel->transmitFrom(0, 5, [[0x1000, 10]], 10, 4))
        ->toThrow(SSD1306Exception::class, 'needs 20 bytes for its window (width × pages), and the spans hold 10.')
        ->and($bus->writes)->toBe([]);

    $panel->transmitFrom(0, 5, [[0x1000, 20]], 10, 4);

    expect($bus->writes)->toBe([
        [0x00, 0x21, 0, 9],
        [0x00, 0x22, 0, 1],
        fromMemory([[0x1000, 20]]),
    ]);
});

it('refuses by name an I2C bus that cannot send a lead from memory', function (): void {
    $bus = new FakeI2CTransport;
    $panel = new SSD1306(new SSD1306I2CTransport($bus), new SSD1306Configuration, boot_now: true);

    expect(fn () => $panel->transmitFrom(0, 0, [[0x1000, 1024]]))
        ->toThrow(SSD1306Exception::class, 'SSD1306 cannot send display RAM bytes from memory: its bus ['.FakeI2CTransport::class.'] does not implement '.WritesLeadFromMemory::class.'.');
});

it('refuses by name an SPI bus that cannot send from memory', function (): void {
    $dc = new FakeOutputPin(24);
    $spi = new FakeSPITransport(0);
    $panel = new SSD1306(new SSD1306SPITransport($spi, $dc, new FakeOutputPin(25)), new SSD1306Configuration, boot_now: true);

    expect(fn () => $panel->transmitFrom(0, 0, [[0x1000, 1024]]))
        ->toThrow(SSD1306Exception::class, 'its bus ['.FakeSPITransport::class.'] does not implement '.WritesFromMemory::class.'.');
});

it('throws when the bus writes fewer bytes from memory than asked', function (): void {
    [$panel, $bus] = memoryPanel();
    $bus->refuse_memory = true;

    expect(fn () => $panel->transmitFrom(0, 0, [[0x1000, 1024]]))
        ->toThrow(SSD1306Exception::class, 'SSD1306 data write failed: -1 of 1025 bytes.');
});

it('sends spans from memory over SPI with DC high, in packets', function (): void {
    $dc = new FakeOutputPin(24);
    $spi = new FakeMemorySPITransport(0);
    $spi->dc = $dc;
    $panel = new SSD1306(new SSD1306SPITransport($spi, $dc, new FakeOutputPin(25)), new SSD1306Configuration(max_packet_size: 512), boot_now: true);
    $spi->writes = [];

    $panel->transmitFrom(0, 0, [[0x1000, 1024]]);

    expect($spi->writes)->toBe([
        ['cmd', [0x21, 0, 127]],
        ['cmd', [0x22, 0, 7]],
        ['memory', [[0x1000, 512]]],
        ['memory', [[0x1200, 512]]],
    ]);
});
