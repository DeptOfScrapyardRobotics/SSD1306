<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306;

use Closure;
use DeptOfScrapyardRobotics\Displays\SSD1306\Concerns\ConjuresSSD1306;
use DeptOfScrapyardRobotics\Displays\SSD1306\Concerns\SSD1306Bootstrap;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306AddressingMode;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306OpCode;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306DataTransport;
use GeneralPurposeIO\Contracts\IntegratedCircuits\PanelLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\StatesLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\Switchable;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;
use GeneralPurposeIO\Contracts\IntegratedCircuits\WindowAddressable;
use GeneralPurposeIO\IntegratedCircuits\Bootable;
use Throwable;

/**
 * A monochrome OLED of up to 128×64 pixels. It takes its pixels as layout() says, one bit each, eight rows to a byte;
 * conjure('ssd1306') or the i2c() / spi() factories build a wired, booted panel from config.
 */
class SSD1306 extends Bootable implements StatesLayout, Switchable, TransmitsFromMemory, WindowAddressable
{
    use ConjuresSSD1306;
    use SSD1306Bootstrap;

    public function __construct(
        protected readonly SSD1306DataTransport $transport,
        protected SSD1306Configuration $props,
        bool $boot_now = false,
    ) {
        parent::__construct($boot_now);
    }

    public function width(): int
    {
        return $this->props->get('width');
    }

    public function height(): int
    {
        return $this->props->get('height');
    }

    public function layout(): PanelLayout
    {
        return PanelLayout::MONO_PAGES;
    }

    /**
     * Write bytes into the rectangle at (x, y), page by page. The bytes are the same in every addressing mode. The
     * rectangle covers whole 8-row pages: y and height round out to them, and every page touched takes width bytes.
     *
     * @throws SSD1306Exception when the window or the byte count is wrong, before anything is sent; or the bus refuses
     */
    public function transmit(int $origin_x, int $origin_y, array $raw_data, ?int $frame_width = null, ?int $frame_height = null): void
    {
        $this->sendWindow($origin_x, $origin_y, $frame_width, $frame_height, count($raw_data), fn () => $this->transport->data($raw_data));
    }

    /**
     * transmit(), with the bytes read at [address, length] spans. No byte passes through PHP. The memory must stay
     * valid until this returns.
     *
     * @param  list<array{0: int, 1: int}>  $spans
     *
     * @throws SSD1306Exception as transmit(), and when the bus cannot send from memory
     */
    public function transmitFrom(int $origin_x, int $origin_y, array $spans, ?int $frame_width = null, ?int $frame_height = null): void
    {
        $this->sendWindow($origin_x, $origin_y, $frame_width, $frame_height, array_sum(array_column($spans, 1)), fn () => $this->transport->dataFrom($spans));
    }

    public function transport(): SSD1306DataTransport
    {
        return $this->transport;
    }

    /** Release DC and RST on SPI; the bus connection belongs to its driver and stays open. */
    public function close(): void
    {
        $this->transport->close();
    }

    public function config(): SSD1306Configuration
    {
        return $this->props;
    }

    /**
     * The window and its bytes as one transaction. The bytes are in horizontal order, so a panel in another mode is
     * switched to horizontal for the send and put back at its end.
     *
     * @param  Closure(): void  $send
     */
    private function sendWindow(int $x, int $y, ?int $width, ?int $height, int $given, Closure $send): void
    {
        $width ??= $this->width();
        $height ??= $this->height();

        if ($x < 0 || $y < 0 || $width < 1 || $height < 1 || $x + $width > $this->width() || $y + $height > $this->height()) {
            throw SSD1306Exception::windowOutsidePanel($x, $y, $width, $height);
        }

        $expected = $width * (($y + $height - 1 >> 3) - ($y >> 3) + 1);

        if ($given !== $expected) {
            throw SSD1306Exception::wrongByteCount($expected, $given);
        }

        $mode = $this->getAddressingMode();

        if ($mode === SSD1306AddressingMode::HORIZONTAL_ADDRESSING_MODE) {
            $this->transport->batch(function () use ($x, $y, $width, $height, $send): void {
                $this->setAddressWindow($x, $y, $width, $height);
                $send();
            });

            return;
        }

        try {
            $this->transport->batch(function () use ($x, $y, $width, $height, $send, $mode): void {
                $this->sendCommand(SSD1306OpCode::ADDRESS_MODE_REGISTER, [SSD1306AddressingMode::HORIZONTAL_ADDRESSING_MODE->value]);
                $this->setAddressWindow($x, $y, $width, $height);
                $send();
                $this->sendCommand(SSD1306OpCode::ADDRESS_MODE_REGISTER, [$mode->value]);
            });
        } catch (Throwable $failure) {
            $this->restore($mode, $failure);

            throw $failure;
        }
    }

    /** The send stopped partway, perhaps before its last command: send the mode again on its own. */
    private function restore(SSD1306AddressingMode $mode, Throwable $failure): void
    {
        try {
            $this->sendCommand(SSD1306OpCode::ADDRESS_MODE_REGISTER, [$mode->value]);
        } catch (Throwable) {
            throw SSD1306Exception::addressingModeNotRestored($mode->name, $failure);
        }
    }
}
