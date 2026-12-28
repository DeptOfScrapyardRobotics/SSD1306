<?php

use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306AddressingMode;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Configuration;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeMemoryI2CTransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeMemorySPITransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\FakeOutputPin;
use DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support\QueuedI2CTransport;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306SPITransport;
use GeneralPurposeIO\Contracts\I2C\I2CException;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsOffThread;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Voyager\IOPools\ResourceRegistry;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;

/**
 * The worker is the test's: QueuedI2CTransport keeps what the panel queued until the test runs it. Addresses are
 * plain numbers, as in TransmitFromMemoryTest: the fake bus records them and reads nothing.
 */

/** A booted panel whose sends off the thread wait in $transport->queued, in $mode; the write boot made is cleared. */
function queuedPanel(SSD1306AddressingMode $mode = SSD1306AddressingMode::HORIZONTAL_ADDRESSING_MODE): array
{
    $registry = new ResourceRegistry;
    $loop = new EventLoop($registry, new LoopWaiter($registry, new StreamSelectWaiterBackend, 5_000_000), new GuzzlePromiseEngine);
    $bus = new FakeMemoryI2CTransport;
    $transport = new QueuedI2CTransport($loop, $bus);
    $panel = new SSD1306($transport, new SSD1306Configuration(addressing_mode: $mode), boot_now: true);
    $bus->forget();

    return [$panel, $bus, $transport];
}

it('says it can be sent off the calling thread on I2C, and not on SPI', function (): void {
    [$panel] = queuedPanel();
    $spi = new SSD1306(new SSD1306SPITransport(new FakeMemorySPITransport(0), new FakeOutputPin(24), new FakeOutputPin(25)), new SSD1306Configuration, boot_now: true);

    expect($panel)->toBeInstanceOf(TransmitsOffThread::class)
        ->and($panel->transmitsOffThread())->toBeTrue()
        ->and($spi->transmitsOffThread())->toBeFalse()
        ->and(fn () => $spi->transmitFromOffThread(0, 0, [[0x1000, 1024]]))->toThrow(SSD1306Exception::class, 'cannot send off the calling thread');
});

it('queues the window and the spans as one transaction, and sends nothing until a worker runs it', function (): void {
    [$panel, $bus, $transport] = queuedPanel();

    $sent = $panel->transmitFromOffThread(0, 16, [[0x1000, 256]], 128, 16);

    expect($bus->writes)->toBe([])
        ->and($transport->queued)->toHaveCount(1)
        ->and($sent->settled())->toBeFalse();

    $transport->work();

    expect($sent->wait())->toBeNull()
        ->and($bus->writes)->toBe([
            [0x00, 0x21, 0, 127, 0x22, 2, 3],
            ['lead' => [0x40], 'spans' => [[0x1000, 256]]],
        ]);
});

it('rejects with what the bus refused, naming the part it stopped at', function (): void {
    [$panel, $bus, $transport] = queuedPanel();
    $bus->refuse_memory = true;

    $sent = $panel->transmitFromOffThread(0, 0, [[0x1000, 1024]]);
    $transport->work();

    expect(fn () => $sent->wait())->toThrow(SSD1306Exception::class, 'SSD1306 data write failed');
});

it('rejects with what the worker could not do, as the bus refusing the send', function (): void {
    [$panel, , $transport] = queuedPanel();

    $sent = $panel->transmitFromOffThread(0, 0, [[0x1000, 1024]]);
    $transport->fail(new I2CException('memory at these addresses belongs to another process'));

    expect(fn () => $sent->wait())->toThrow(SSD1306Exception::class, 'memory at these addresses belongs to another process');
});

it('switches another mode to horizontal and back inside the one transaction', function (SSD1306AddressingMode $mode): void {
    [$panel, $bus, $transport] = queuedPanel($mode);

    $panel->transmitFromOffThread(0, 0, [[0x1000, 1024]]);
    $transport->work();

    expect($bus->writes)->toBe([
        [0x00, 0x20, 0x00, 0x21, 0, 127, 0x22, 0, 7],
        ['lead' => [0x40], 'spans' => [[0x1000, 1024]]],
        [0x00, 0x20, $mode->value],
    ]);
})->with([SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE, SSD1306AddressingMode::PAGE_ADDRESSING_MODE]);

it('puts the mode back when the worker\'s send stops partway, and rejects with what stopped it', function (): void {
    [$panel, $bus, $transport] = queuedPanel(SSD1306AddressingMode::PAGE_ADDRESSING_MODE);
    $bus->refuse_memory = true;

    $sent = $panel->transmitFromOffThread(0, 0, [[0x1000, 1024]]);
    $transport->work();

    expect(fn () => $sent->wait())->toThrow(SSD1306Exception::class, 'SSD1306 data write failed')
        ->and(end($bus->writes))->toBe([0x00, 0x20, SSD1306AddressingMode::PAGE_ADDRESSING_MODE->value]);
});

it('refuses a wrong window or byte count before anything is queued', function (): void {
    [$panel, , $transport] = queuedPanel();

    expect(fn () => $panel->transmitFromOffThread(0, 0, [[0x1000, 100]]))->toThrow(SSD1306Exception::class, 'needs 1024 bytes')
        ->and(fn () => $panel->transmitFromOffThread(120, 0, [[0x1000, 128]], 16, 8))->toThrow(SSD1306Exception::class, 'does not fit on the panel')
        ->and($transport->queued)->toBe([]);
});
