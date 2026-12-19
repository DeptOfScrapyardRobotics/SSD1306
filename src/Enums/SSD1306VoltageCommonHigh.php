<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Enums;

/** The voltage an unselected row rests at, as a share of VCC. */
enum SSD1306VoltageCommonHigh: int
{
    case LEVEL_065 = 0;

    /** After reset. */
    case LEVEL_077 = 2;

    case LEVEL_083 = 3;

    /** Not in the datasheet's table. Common init sequences send it, and it is this package's default. */
    case LEVEL_UNLISTED = 4;
}
