<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts;

use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/** Display clock, command 0xD5: bits 7-4 the oscillator frequency, bits 3-0 the divide ratio less one. */
readonly class SSD1306DataClock extends DataRegister
{
    /**
     * @param  int  $oscillator_frequency  0-15, faster as it rises; 8 after reset
     * @param  int  $divide_ratio  1-16, oscillator clocks in one display clock
     *
     * @throws SSD1306Exception
     */
    public function __construct(
        public int $oscillator_frequency = 8,
        public int $divide_ratio = 1,
    ) {
        SSD1306Exception::ensureBetween('oscillator frequency', $oscillator_frequency, 0, 15);
        SSD1306Exception::ensureBetween('clock divide ratio', $divide_ratio, 1, 16);
    }

    public function toBits(): string
    {
        return sprintf('%04b%04b', $this->oscillator_frequency, $this->divide_ratio - 1);
    }

    public static function fromByte(int $byte): static
    {
        return new static($byte >> 4 & 0x0F, ($byte & 0x0F) + 1);
    }

    public static function none(): static
    {
        return new static(0, 1);
    }
}
