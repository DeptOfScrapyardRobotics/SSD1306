<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306;

use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;

class SSD1306Exception extends CircuitException
{
    public static function incompletePin(string $name): static
    {
        return new static("SSD1306 SPI needs its {$name} pin as driver, device and pin.");
    }

    public static function notConnected(string $protocol, string $driver, string|int $device): static
    {
        return new static("SSD1306 could not get a {$protocol} connection from driver [{$driver}] on device [{$device}].");
    }

    public static function spiClockOutOfRange(int $hz): static
    {
        return new static("SSD1306 SPI clock {$hz} Hz is outside 1 Hz – 10 MHz.");
    }

    public static function wrongSpiMode(string|int $device, int $mode): static
    {
        return new static("SPI bus [{$device}] runs in mode {$mode}; the SSD1306 samples on the rising edge and needs mode 0 or 3.");
    }

    public static function writeFailed(string $what): static
    {
        return new static("SSD1306 {$what} write failed: the bus did not take it. Check the panel's power, wiring and address.");
    }

    public static function busCannotSend(string $bus, \Throwable $previous): static
    {
        return new static("SSD1306 cannot send this on its bus [{$bus}]: {$previous->getMessage()}", previous: $previous);
    }

    public static function busCannotOffload(string $bus): static
    {
        return new static("SSD1306 cannot send off the calling thread on its bus [{$bus}]: only its I2C connection queues its sends for a worker.");
    }

    public static function offloadInsideBatch(): static
    {
        return new static('SSD1306 cannot send off the calling thread from inside a batch: the batch runs on the calling thread.');
    }

    public static function wrongByteCount(int $expected, int $given): static
    {
        return new static("SSD1306 needs {$expected} bytes for its window (width × pages), and was given {$given}.");
    }

    public static function windowOutsidePanel(int $x, int $y, int $width, int $height): static
    {
        return new static("SSD1306 window {$width}×{$height} at ({$x}, {$y}) does not fit on the panel.");
    }

    public static function addressingModeNotRestored(string $mode, \Throwable $previous): static
    {
        return new static("SSD1306 could not put {$mode} back after a send; the chip may be left in horizontal addressing mode.", previous: $previous);
    }

    public static function invalidPacketSize(int $size, int $max): static
    {
        return new static("SSD1306 max_packet_size {$size} must be at least 1 and at most {$max} on this bus.");
    }

    /** @throws static when $value is outside $least to $most */
    public static function ensureBetween(string $what, int $value, int $least, int $most): void
    {
        if ($value < $least || $value > $most) {
            throw new static("SSD1306 {$what} {$value} is outside {$least} to {$most}.");
        }
    }

    public static function invalidProperty(string $name, string $class): static
    {
        return new static("Invalid property '{$name}' on {$class}.");
    }
}
