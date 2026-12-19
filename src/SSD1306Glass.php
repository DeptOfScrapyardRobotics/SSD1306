<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306;

use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306COMPins;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306COMPinLayout;

/**
 * The glass on the chip: its size and how its rows are wired. It sets the multiplex ratio, the COM pins and the
 * display offset, which describe the panel and stay put when the picture turns.
 */
final readonly class SSD1306Glass
{
    /** @throws SSD1306Exception for a size the chip cannot drive */
    public function __construct(
        public int $width = 128,
        public int $height = 64,
        public SSD1306COMPins $com_pins = new SSD1306COMPins,
        public int $display_offset = 0,
    ) {
        SSD1306Exception::ensureBetween('width', $width, 1, 128);
        SSD1306Exception::ensureBetween('height', $height, 16, 64);
        SSD1306Exception::ensureBetween('display offset', $display_offset, 0, 63);
    }

    /** The usual wiring for a size: alternative COM pins above 32 rows (128×64), sequential at 32 or fewer (128×32, 96×16). */
    public static function forSize(int $width, int $height): self
    {
        return new self($width, $height, new SSD1306COMPins($height > 32 ? SSD1306COMPinLayout::ALTERNATIVE : SSD1306COMPinLayout::SEQUENTIAL));
    }
}
