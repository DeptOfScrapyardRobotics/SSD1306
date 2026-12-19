<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Enums;

/** Which COM pins the rows are wired to. The wrong one blanks or doubles every other row. */
enum SSD1306COMPinLayout: int
{
    case SEQUENTIAL = 0;
    case ALTERNATIVE = 1;
}
