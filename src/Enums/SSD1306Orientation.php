<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Enums;

/**
 * The four ways the pixels can scan, over two commands: segment remap (0xA0 / 0xA1) turns columns around, COM scan
 * direction (0xC0 / 0xC8) turns rows around. Named from the chip's own order after reset; which one reads upright
 * depends on how the glass sits on its board.
 */
enum SSD1306Orientation: string
{
    case NORMAL = 'normal';
    case MIRRORED_LEFT_RIGHT = 'mirrored-left-right';
    case MIRRORED_TOP_BOTTOM = 'mirrored-top-bottom';
    case ROTATED_180 = 'rotated-180';

    public static function of(bool $segments_remapped, bool $rows_reversed): self
    {
        return match ([$segments_remapped, $rows_reversed]) {
            [false, false] => self::NORMAL,
            [true, false] => self::MIRRORED_LEFT_RIGHT,
            [false, true] => self::MIRRORED_TOP_BOTTOM,
            [true, true] => self::ROTATED_180,
        };
    }

    /** Column 0 is on SEG127. */
    public function remapsSegments(): bool
    {
        return $this === self::MIRRORED_LEFT_RIGHT || $this === self::ROTATED_180;
    }

    /** Rows scan from the last COM to COM0. */
    public function reversesRows(): bool
    {
        return $this === self::MIRRORED_TOP_BOTTOM || $this === self::ROTATED_180;
    }
}
