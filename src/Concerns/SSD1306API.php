<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Concerns;

use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306ChargePump;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306COMPins;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306DataClock;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306DeselectLevel;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306Precharge;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306AddressingMode;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306OpCode;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306Orientation;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306Supply;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306VoltageCommonHigh;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Configuration;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306DataTransport;

/** The chip's commands. A setting is written to the chip, then kept in the configuration under its key. */
trait SSD1306API
{
    abstract public function config(): SSD1306Configuration;

    abstract public function transport(): SSD1306DataTransport;

    /** @param  list<int>  $command_data */
    protected function sendCommand(SSD1306OpCode $register, array $command_data = []): void
    {
        $this->transport()->command($register->value, $command_data);
    }

    public function setDisplay(bool $on): void
    {
        $this->sendCommand($on ? SSD1306OpCode::TOGGLE_DISPLAY_ON : SSD1306OpCode::TOGGLE_DISPLAY_OFF);
        $this->config()->set('display_on', $on);
    }

    public function displayOn(): void
    {
        $this->setDisplay(true);
    }

    public function displayOff(): void
    {
        $this->setDisplay(false);
    }

    public function setDataClock(SSD1306DataClock $clock): void
    {
        $this->sendCommand(SSD1306OpCode::DISPLAY_CLOCK_REGISTER, [$clock->toByte()]);
        $this->config()->set('data_clock', $clock);
    }

    /**
     * How many rows are driven: the glass's height, unless part of it is to stay dark.
     *
     * @throws SSD1306Exception outside 16 to 64
     */
    public function setMultiplexRatio(int $rows): void
    {
        SSD1306Exception::ensureBetween('multiplex ratio', $rows, 16, 64);

        $this->sendCommand(SSD1306OpCode::MUX_REGISTER, [$rows - 1]);
    }

    /** @throws SSD1306Exception outside 0 to 63 */
    public function setDisplayOffset(int $offset): void
    {
        SSD1306Exception::ensureBetween('display offset', $offset, 0, 63);

        $this->sendCommand(SSD1306OpCode::VERTICAL_OFFSET_REGISTER, [$offset]);
        $this->config()->set('display_offset', $offset);
    }

    /** @throws SSD1306Exception outside 0 to 63 */
    public function setDisplayStartLine(int $line): void
    {
        SSD1306Exception::ensureBetween('start line', $line, 0, 63);

        $this->transport()->command(SSD1306OpCode::DISPLAY_START_LINE->value | $line);
        $this->config()->set('start_line', $line);
    }

    /** The charge pump and the pre-charge period for a supply. The chip starts its pump on the display-on command, so a lit panel is sent it again. */
    public function setSupply(SSD1306Supply $supply): void
    {
        $this->transport()->batch(function () use ($supply): void {
            $this->setChargePump($supply->chargePump());
            $this->setPrecharge($supply->precharge());

            if ($this->config()->get('display_on')) {
                $this->displayOn();
            }
        });

        $this->config()->set('supply', $supply);
    }

    public function setChargePump(bool $enabled): void
    {
        $this->sendCommand(SSD1306OpCode::CP_REGULATOR_REGISTER, [(new SSD1306ChargePump($enabled))->toByte()]);
        $this->config()->set('charge_pump', $enabled);
    }

    public function setPrecharge(SSD1306Precharge $precharge): void
    {
        $this->sendCommand(SSD1306OpCode::SET_PRECHARGE_PERIOD, [$precharge->toByte()]);
        $this->config()->set('precharge', $precharge);
    }

    public function setMemoryAddressingMode(SSD1306AddressingMode $mode): void
    {
        $this->sendCommand(SSD1306OpCode::ADDRESS_MODE_REGISTER, [$mode->value]);
        $this->config()->set('addressing_mode', $mode);
    }

    /**
     * Which way the pixels scan. Rows turn at once. Columns turn for bytes written from now on, so send the frame
     * again after a left/right change.
     */
    public function setOrientation(SSD1306Orientation $orientation): void
    {
        $this->transport()->batch(function () use ($orientation): void {
            $this->sendCommand($orientation->remapsSegments() ? SSD1306OpCode::MAP_SEG0_TO_SEG127_REGISTER : SSD1306OpCode::MAP_SEG0_TO_SEG0_REGISTER);
            $this->sendCommand($orientation->reversesRows() ? SSD1306OpCode::SCAN_ROWS_REVERSED : SSD1306OpCode::SCAN_ROWS_FORWARD);
        });

        $this->config()->set('orientation', $orientation);
    }

    /** One half of the orientation: column 0 on SEG127. */
    public function setSegmentRemap(bool $remapped): void
    {
        $this->sendCommand($remapped ? SSD1306OpCode::MAP_SEG0_TO_SEG127_REGISTER : SSD1306OpCode::MAP_SEG0_TO_SEG0_REGISTER);
        $this->config()->set('orientation', SSD1306Orientation::of($remapped, $this->config()->get('orientation')->reversesRows()));
    }

    /** The other half: rows from the last COM to COM0. */
    public function setCOMScanReversed(bool $reversed): void
    {
        $this->sendCommand($reversed ? SSD1306OpCode::SCAN_ROWS_REVERSED : SSD1306OpCode::SCAN_ROWS_FORWARD);
        $this->config()->set('orientation', SSD1306Orientation::of($this->config()->get('orientation')->remapsSegments(), $reversed));
    }

    public function setCOMPins(SSD1306COMPins $pins): void
    {
        $this->sendCommand(SSD1306OpCode::COM_PINS_HW_CONFIG_REGISTER, [$pins->toByte()]);
        $this->config()->set('com_pins', $pins);
    }

    /** @throws SSD1306Exception outside 0 to 255 */
    public function setContrast(int $contrast): void
    {
        SSD1306Exception::ensureBetween('contrast', $contrast, 0, 255);

        $this->sendCommand(SSD1306OpCode::CONTRAST_REGISTER, [$contrast]);
        $this->config()->set('contrast', $contrast);
    }

    public function setVoltageCommonHigh(SSD1306VoltageCommonHigh $level): void
    {
        $this->sendCommand(SSD1306OpCode::SET_V_COM_H_DESELECT_LEVEL, [(new SSD1306DeselectLevel($level))->toByte()]);
        $this->config()->set('v_com_h', $level);
    }

    /** Lights every pixel, whatever display RAM holds; off shows RAM again. */
    public function setFillOverlay(bool $on): void
    {
        $this->sendCommand($on ? SSD1306OpCode::FILLED_SCREEN_MODE : SSD1306OpCode::NORMAL_OPERATION_MODE);
        $this->config()->set('fill_overlay_on', $on);
    }

    public function setInvertDisplay(bool $on): void
    {
        $this->sendCommand($on ? SSD1306OpCode::INVERT_DISPLAY_ON : SSD1306OpCode::INVERT_DISPLAY_OFF);
        $this->config()->set('invert_display', $on);
    }

    public function unsetScroll(): void
    {
        $this->sendCommand(SSD1306OpCode::STOP_SCROLLING);
    }

    public function getAddressingMode(): SSD1306AddressingMode
    {
        return $this->config()->get('addressing_mode');
    }

    /** Point the RAM pointer at a column/page rectangle (horizontal and vertical modes). */
    public function setAddressWindow(int $x, int $y, int $width, int $height): void
    {
        $this->transport()->batch(function () use ($x, $y, $width, $height): void {
            $this->sendCommand(SSD1306OpCode::SET_COLUMN_ADDRESS, [$x, $x + $width - 1]);
            $this->sendCommand(SSD1306OpCode::SET_PAGE_ADDRESS, [$y >> 3, $y + $height - 1 >> 3]);
        });
    }

    /** Point the RAM pointer at a column of one page (page mode). */
    public function setPagePosition(int $x, int $page): void
    {
        $this->transport()->batch(function () use ($x, $page): void {
            $this->transport()->command(SSD1306OpCode::PAGE_MODE_LOWER_COLUMN->value | $x & 0x0F);
            $this->transport()->command(SSD1306OpCode::PAGE_MODE_UPPER_COLUMN->value | $x >> 4 & 0x0F);
            $this->transport()->command(SSD1306OpCode::PAGE_MODE_PAGE_START->value | $page & 0x07);
        });
    }
}
