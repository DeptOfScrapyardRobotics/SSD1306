<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Enums;

use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306Precharge;

/** Where the OLED's drive voltage comes from, over two registers: the charge pump and the pre-charge period that suits it. */
enum SSD1306Supply: string
{
    /** Made by the chip from the board's 3.3 V: nearly every breakout board. */
    case CHARGE_PUMP = 'charge-pump';

    /** Fed to the chip's VCC pin, 7 V to 15 V. */
    case EXTERNAL_VCC = 'external-vcc';

    public function chargePump(): bool
    {
        return $this === self::CHARGE_PUMP;
    }

    public function precharge(): SSD1306Precharge
    {
        return $this === self::CHARGE_PUMP ? new SSD1306Precharge(1, 15) : new SSD1306Precharge(2, 2);
    }
}
