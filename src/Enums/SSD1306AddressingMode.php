<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Enums;

/** How the display RAM pointer moves after each data byte. */
enum SSD1306AddressingMode: int
{
    case HORIZONTAL_ADDRESSING_MODE = 0;
    case VERTICAL_ADDRESSING_MODE = 1;
    case PAGE_ADDRESSING_MODE = 2;
}
