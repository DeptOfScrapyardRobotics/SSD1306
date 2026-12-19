<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts;

use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306COMPinLayout;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/** How the glass's rows are wired to the COM pins, command 0xDA: bit 5 the left/right remap, bit 4 the layout, the rest fixed at 0x02. */
readonly class SSD1306COMPins extends DataRegister
{
    public function __construct(
        public SSD1306COMPinLayout $layout = SSD1306COMPinLayout::ALTERNATIVE,
        public bool $left_right_remap = false,
    ) {}

    public function toBits(): string
    {
        return sprintf('00%b%b0010', $this->left_right_remap, $this->layout->value);
    }

    public static function fromByte(int $byte): static
    {
        return new static(SSD1306COMPinLayout::from($byte >> 4 & 1), ($byte >> 5 & 1) === 1);
    }

    public static function none(): static
    {
        return new static(SSD1306COMPinLayout::SEQUENTIAL);
    }
}
