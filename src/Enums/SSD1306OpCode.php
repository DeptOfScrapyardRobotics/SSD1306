<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Enums;

enum SSD1306OpCode: int
{
    case PAGE_MODE_LOWER_COLUMN = 0x00;
    case PAGE_MODE_UPPER_COLUMN = 0x10;
    case ADDRESS_MODE_REGISTER = 0x20;
    case SET_COLUMN_ADDRESS = 0x21;
    case SET_PAGE_ADDRESS = 0x22;
    case STOP_SCROLLING = 0x2E;

    /** The line, 0-63, is the opcode's low six bits. */
    case DISPLAY_START_LINE = 0x40;

    case CONTRAST_REGISTER = 0x81;
    case CP_REGULATOR_REGISTER = 0x8D;

    case MAP_SEG0_TO_SEG0_REGISTER = 0xA0;
    case MAP_SEG0_TO_SEG127_REGISTER = 0xA1;
    case NORMAL_OPERATION_MODE = 0xA4;
    case FILLED_SCREEN_MODE = 0xA5;
    case INVERT_DISPLAY_OFF = 0xA6;
    case INVERT_DISPLAY_ON = 0xA7;
    case MUX_REGISTER = 0xA8;
    case TOGGLE_DISPLAY_OFF = 0xAE;
    case TOGGLE_DISPLAY_ON = 0xAF;

    /** The page, 0-7, is the opcode's low three bits. */
    case PAGE_MODE_PAGE_START = 0xB0;

    case SCAN_ROWS_FORWARD = 0xC0;
    case SCAN_ROWS_REVERSED = 0xC8;

    case VERTICAL_OFFSET_REGISTER = 0xD3;
    case DISPLAY_CLOCK_REGISTER = 0xD5;
    case SET_PRECHARGE_PERIOD = 0xD9;
    case COM_PINS_HW_CONFIG_REGISTER = 0xDA;
    case SET_V_COM_H_DESELECT_LEVEL = 0xDB;
}
