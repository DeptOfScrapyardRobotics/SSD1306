<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts;

use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/** Pre-charge period, command 0xD9, in display clocks: bits 7-4 phase 2 (charge), bits 3-0 phase 1 (discharge). */
readonly class SSD1306Precharge extends DataRegister
{
    /**
     * @param  int  $discharge_clocks  1-15; 2 after reset
     * @param  int  $charge_clocks  1-15; 2 after reset
     *
     * @throws SSD1306Exception
     */
    public function __construct(
        public int $discharge_clocks = 2,
        public int $charge_clocks = 2,
    ) {
        SSD1306Exception::ensureBetween('discharge clocks', $discharge_clocks, 1, 15);
        SSD1306Exception::ensureBetween('charge clocks', $charge_clocks, 1, 15);
    }

    public function toBits(): string
    {
        return sprintf('%04b%04b', $this->charge_clocks, $this->discharge_clocks);
    }

    public static function fromByte(int $byte): static
    {
        return new static($byte & 0x0F, $byte >> 4 & 0x0F);
    }

    /** The shortest periods: the chip has no zero. */
    public static function none(): static
    {
        return new static(1, 1);
    }
}
