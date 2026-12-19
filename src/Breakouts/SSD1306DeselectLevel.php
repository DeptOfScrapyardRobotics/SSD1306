<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts;

use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306VoltageCommonHigh;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/** VCOMH deselect level, command 0xDB: bits 6-4, the rest zero. */
readonly class SSD1306DeselectLevel extends DataRegister
{
    public function __construct(
        public SSD1306VoltageCommonHigh $level = SSD1306VoltageCommonHigh::LEVEL_077,
    ) {}

    public function toBits(): string
    {
        return sprintf('0%03b0000', $this->level->value);
    }

    public static function fromByte(int $byte): static
    {
        return new static(SSD1306VoltageCommonHigh::from($byte >> 4 & 0x07));
    }

    public static function none(): static
    {
        return new static(SSD1306VoltageCommonHigh::LEVEL_065);
    }
}
