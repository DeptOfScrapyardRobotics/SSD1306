<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Concerns;

use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;

trait SSD1306Bootstrap
{
    use SSD1306API;

    /**
     * Every run-time setting under its config key: reads come from config(), writes go to the chip and then config().
     *
     * @throws SSD1306Exception
     */
    public function __get(string $name): mixed
    {
        return match ($name) {
            'display_on', 'display_offset', 'contrast', 'start_line', 'supply', 'charge_pump', 'precharge', 'data_clock',
            'addressing_mode', 'orientation', 'com_pins', 'v_com_h', 'fill_overlay_on', 'invert_display' => $this->config()->get($name),
            default => throw SSD1306Exception::invalidProperty($name, static::class),
        };
    }

    /**
     * @throws SSD1306Exception
     */
    public function __set(string $name, mixed $value): void
    {
        match ($name) {
            'display_on' => $this->setDisplay($value),
            'display_offset' => $this->setDisplayOffset($value),
            'contrast' => $this->setContrast($value),
            'start_line' => $this->setDisplayStartLine($value),
            'supply' => $this->setSupply($value),
            'charge_pump' => $this->setChargePump($value),
            'precharge' => $this->setPrecharge($value),
            'data_clock' => $this->setDataClock($value),
            'addressing_mode' => $this->setMemoryAddressingMode($value),
            'orientation' => $this->setOrientation($value),
            'com_pins' => $this->setCOMPins($value),
            'v_com_h' => $this->setVoltageCommonHigh($value),
            'fill_overlay_on' => $this->setFillOverlay($value),
            'invert_display' => $this->setInvertDisplay($value),
            default => throw SSD1306Exception::invalidProperty($name, static::class),
        };
    }

    /** The reset and the whole init sequence as one transaction. */
    protected function _boot(): void
    {
        $config = $this->config();
        $this->transport()->maxPacketSize($config->get('max_packet_size'));

        $this->transport()->batch(function () use ($config): void {
            $this->transport()->reset();
            $this->displayOff();
            $this->setDataClock($config->get('data_clock'));
            $this->setMultiplexRatio($config->get('height'));
            $this->setDisplayOffset($config->get('display_offset'));
            $this->setDisplayStartLine($config->get('start_line'));
            $this->setChargePump($config->get('charge_pump'));
            $this->setMemoryAddressingMode($config->get('addressing_mode'));
            $this->setOrientation($config->get('orientation'));
            $this->setCOMPins($config->get('com_pins'));
            $this->setContrast($config->get('contrast'));
            $this->setPrecharge($config->get('precharge'));
            $this->setVoltageCommonHigh($config->get('v_com_h'));
            $this->setFillOverlay(false);
            $this->setInvertDisplay($config->get('invert_display'));
            $this->unsetScroll();
            $this->displayOn();
        });
    }
}
