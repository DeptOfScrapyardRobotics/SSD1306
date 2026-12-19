<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306;

use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306COMPins;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306DataClock;
use DeptOfScrapyardRobotics\Displays\SSD1306\Breakouts\SSD1306Precharge;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306AddressingMode;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306COMPinLayout;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306Orientation;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306Supply;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306VoltageCommonHigh;
use ReflectionMethod;
use ReflectionParameter;

/**
 * The panel's geometry and settings. A setting the panel can change at run time is also a magic property on the
 * panel under the same key, readable and writable ($panel->contrast, $panel->contrast = 0x40).
 */
class SSD1306Configuration
{
    protected bool $display_on = false;

    protected bool $fill_overlay_on = false;

    protected bool $charge_pump;

    protected SSD1306COMPins $com_pins;

    protected int $display_offset;

    protected SSD1306DataClock $data_clock;

    protected SSD1306Precharge $precharge;

    /**
     * @param  ?SSD1306COMPinLayout  $com_pin_layout  null takes the size's usual one, as SSD1306Glass::forSize() does
     * @param  ?bool  $com_left_right_remap  null takes the glass's
     * @param  ?int  $display_offset  null takes the glass's
     * @param  ?SSD1306DataClock  $data_clock  null is the clock the chip resets to
     * @param  ?SSD1306Precharge  $precharge  null takes the one that suits $supply
     *
     * @throws SSD1306Exception for a value the chip has no place for
     */
    public function __construct(
        protected int $width = 128,
        protected int $height = 64,
        protected int $contrast = 191,
        protected int $start_line = 0,
        ?int $display_offset = null,
        protected int $max_packet_size = 1024,
        protected bool $invert_display = false,
        protected SSD1306Orientation $orientation = SSD1306Orientation::NORMAL,
        ?SSD1306COMPinLayout $com_pin_layout = null,
        ?bool $com_left_right_remap = null,
        protected SSD1306Supply $supply = SSD1306Supply::CHARGE_PUMP,
        ?SSD1306Precharge $precharge = null,
        ?SSD1306DataClock $data_clock = null,
        protected SSD1306VoltageCommonHigh $v_com_h = SSD1306VoltageCommonHigh::LEVEL_UNLISTED,
        protected SSD1306AddressingMode $addressing_mode = SSD1306AddressingMode::HORIZONTAL_ADDRESSING_MODE,
    ) {
        SSD1306Exception::ensureBetween('contrast', $contrast, 0, 255);
        SSD1306Exception::ensureBetween('start line', $start_line, 0, 63);

        $usual = SSD1306Glass::forSize($width, $height);
        $glass = new SSD1306Glass($width, $height, new SSD1306COMPins(
            $com_pin_layout ?? $usual->com_pins->layout,
            $com_left_right_remap ?? $usual->com_pins->left_right_remap,
        ), $display_offset ?? $usual->display_offset);

        $this->com_pins = $glass->com_pins;
        $this->display_offset = $glass->display_offset;
        $this->charge_pump = $supply->chargePump();
        $this->precharge = $precharge ?? $supply->precharge();
        $this->data_clock = $data_clock ?? new SSD1306DataClock;
    }

    /**
     * Built from a config entry's `panel` array: constructor arguments by name.
     *
     * @param  array<string, mixed>  $panel
     *
     * @throws SSD1306Exception for a key the constructor does not take
     */
    public static function fromArray(array $panel): static
    {
        $known = array_map(
            static fn (ReflectionParameter $parameter): string => $parameter->getName(),
            (new ReflectionMethod(static::class, '__construct'))->getParameters(),
        );

        foreach (array_keys($panel) as $key) {
            if (! in_array($key, $known, true)) {
                throw SSD1306Exception::invalidProperty((string) $key, static::class);
            }
        }

        return new static(...$panel);
    }

    public function get(string $var): mixed
    {
        return property_exists($this, $var) ? $this->$var : throw SSD1306Exception::invalidProperty($var, static::class);
    }

    public function set(string $var, mixed $value): void
    {
        if (! property_exists($this, $var)) {
            throw SSD1306Exception::invalidProperty($var, static::class);
        }

        $this->$var = $value;
    }
}
