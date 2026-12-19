<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts;

use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/** Charge pump, command 0x8D: bit 2 turns it on, the rest is fixed at 0x10. */
readonly class SSD1306ChargePump extends DataRegister
{
    public function __construct(
        public bool $enabled = false,
    ) {}

    public function toBits(): string
    {
        return sprintf('00010%b00', $this->enabled);
    }

    public static function fromByte(int $byte): static
    {
        return new static(($byte >> 2 & 1) === 1);
    }

    public static function none(): static
    {
        return new static;
    }
}
