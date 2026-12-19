<?php

use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306ChargePump;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306COMPins;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306DataClock;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306DeselectLevel;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306Precharge;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306COMPinLayout;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306Orientation;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306Supply;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306VoltageCommonHigh;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Glass;

it('gives back every byte the datasheet allows', function (string $register, array $bytes): void {
    foreach ($bytes as $byte) {
        expect($register::fromByte($byte)->toByte())->toBe($byte);
    }
})->with([
    'display clock' => [SSD1306DataClock::class, range(0x00, 0xFF)],
    'pre-charge' => [SSD1306Precharge::class, array_values(array_filter(range(0x00, 0xFF), fn (int $byte): bool => ($byte & 0x0F) > 0 && $byte >> 4 > 0))],
    'COM pins' => [SSD1306COMPins::class, [0x02, 0x12, 0x22, 0x32]],
    'charge pump' => [SSD1306ChargePump::class, [0x10, 0x14]],
    'deselect level' => [SSD1306DeselectLevel::class, [0x00, 0x20, 0x30, 0x40]],
]);

it('places each field where the datasheet has it', function (): void {
    expect((new SSD1306DataClock(oscillator_frequency: 15, divide_ratio: 2))->toByte())->toBe(0xF1)
        ->and((new SSD1306Precharge(discharge_clocks: 1, charge_clocks: 15))->toByte())->toBe(0xF1)
        ->and((new SSD1306COMPins(SSD1306COMPinLayout::SEQUENTIAL, left_right_remap: true))->toByte())->toBe(0x22)
        ->and((new SSD1306DeselectLevel(SSD1306VoltageCommonHigh::LEVEL_083))->toByte())->toBe(0x30);
});

it('refuses a number its field has no room for', function (Closure $build, string $message): void {
    expect(fn () => $build())->toThrow(SSD1306Exception::class, $message);
})->with([
    'oscillator' => [fn () => new SSD1306DataClock(16), 'oscillator frequency 16 is outside 0 to 15'],
    'divide ratio' => [fn () => new SSD1306DataClock(8, 0), 'clock divide ratio 0 is outside 1 to 16'],
    'discharge' => [fn () => new SSD1306Precharge(0, 1), 'discharge clocks 0 is outside 1 to 15'],
    'charge' => [fn () => new SSD1306Precharge(1, 16), 'charge clocks 16 is outside 1 to 15'],
    'too wide' => [fn () => new SSD1306Glass(129, 64), 'width 129 is outside 1 to 128'],
    'too short' => [fn () => new SSD1306Glass(96, 15), 'height 15 is outside 16 to 64'],
]);

it('knows how each usual size is wired', function (int $width, int $height, int $com_pins): void {
    $glass = SSD1306Glass::forSize($width, $height);

    expect($glass->com_pins->toByte())->toBe($com_pins)
        ->and($glass->display_offset)->toBe(0);
})->with([
    '128×64' => [128, 64, 0x12],
    '128×32' => [128, 32, 0x02],
    '96×16' => [96, 16, 0x02],
]);

it('makes the four orientations of two turns', function (SSD1306Orientation $orientation): void {
    expect(SSD1306Orientation::of($orientation->remapsSegments(), $orientation->reversesRows()))->toBe($orientation);
})->with(SSD1306Orientation::cases());

it('pairs each supply with its pump and pre-charge', function (): void {
    expect(SSD1306Supply::CHARGE_PUMP->chargePump())->toBeTrue()
        ->and(SSD1306Supply::CHARGE_PUMP->precharge()->toByte())->toBe(0xF1)
        ->and(SSD1306Supply::EXTERNAL_VCC->chargePump())->toBeFalse()
        ->and(SSD1306Supply::EXTERNAL_VCC->precharge()->toByte())->toBe(0x22);
});
