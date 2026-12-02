<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306;

use Surface\Contracts\NutsAndBolts\BitDepth;
use Surface\Contracts\NutsAndBolts\BitOrder;
use Surface\Contracts\NutsAndBolts\PageAxis;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\NutsAndBolts\PixelFormat;
use GeneralPurposeIO\IntegratedCircuits\Bootable;
use Surface\Contracts\NutsAndBolts\ScanDirection;
use GeneralPurposeIO\Contracts\IntegratedCircuits\DisplayPanel;
use GeneralPurposeIO\Contracts\IntegratedCircuits\Switchable;
use GeneralPurposeIO\Contracts\IntegratedCircuits\WindowAddressable;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;
use Surface\Contracts\NutsAndBolts\StatesFormat;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306OpCode;
use Throwable;
use DeptOfScrapyardRobotics\Displays\SSD1306\Concerns\ConjuresSSD1306;
use DeptOfScrapyardRobotics\Displays\SSD1306\Concerns\SSD1306Bootstrap;
use DeptOfScrapyardRobotics\Displays\SSD1306\Enums\SSD1306AddressingMode;
use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306DataTransport;

/**
 * A monochrome OLED of up to 128×64 pixels. Surface packs frames per formatSpec() and
 * hands them to transmit(); conjure('ssd1306') or the i2c() / spi() factories
 * build a wired, booted panel from config.
 */
class SSD1306 extends Bootable implements DisplayPanel, WindowAddressable, Switchable, TransmitsFromMemory, StatesFormat
{
    use ConjuresSSD1306;
    use SSD1306Bootstrap;

    protected FormatSpec $format_spec;

    public function __construct(
        protected readonly SSD1306DataTransport $transport,
        protected SSD1306Configuration $props,
        bool $boot_now = false,
    ) {
        $this->format_spec = $this->generateFormatSpec();
        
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

    /**
     * Write bytes packed per formatSpec() into the rectangle at (x, y). The
     * bytes are the same in every addressing mode; the panel positions and
     * orders them for the mode it is in. y and height round to 8-row pages.
     */
    public function transmit(int $origin_x, int $origin_y, array $raw_data, ?int $frame_width = null, ?int $frame_height = null): void
    {
        $width = $frame_width ?? $this->width();
        $height = $frame_height ?? $this->height();
        $bytes = array_values($raw_data);

        match ($this->getAddressingMode()) {
            SSD1306AddressingMode::HORIZONTAL_ADDRESSING_MODE => $this->transmitWindow($origin_x, $origin_y, $width, $height, $bytes),
            SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE => $this->transmitWindow($origin_x, $origin_y, $width, $height, $this->columnMajor($bytes, $width)),
            SSD1306AddressingMode::PAGE_ADDRESSING_MODE => $this->transmitPages($origin_x, $origin_y, $width, $height, $bytes),
            SSD1306AddressingMode::INVALID => throw SSD1306Exception::invalidAddressingMode(SSD1306AddressingMode::INVALID->name),
        };
    }

    /**
     * Write the bytes at [address, length] spans, packed per formatSpec(),
     * into the rectangle at (x, y), as transmit() writes a list. No byte
     * passes through PHP: spans are only cut by address. In vertical mode the
     * chip is switched to horizontal addressing for the send, whose order the
     * bytes are in, and vertical is put back afterwards, also when the send
     * fails. The memory must stay valid until this returns.
     *
     * @param  list<array{0: int, 1: int}>  $spans
     *
     * The spans must hold exactly width × the pages the window covers bytes;
     * any other total is refused before a command goes out.
     *
     * @throws SSD1306Exception when the spans hold the wrong number of bytes, the bus cannot send from memory, a write falls short, or vertical mode cannot be put back
     */
    public function transmitFrom(int $origin_x, int $origin_y, array $spans, ?int $frame_width = null, ?int $frame_height = null): void
    {
        $width = $frame_width ?? $this->width();
        $height = $frame_height ?? $this->height();
        $expected = $width * ((($origin_y + $height - 1) >> 3) - ($origin_y >> 3) + 1);
        $given = array_sum(array_column($spans, 1));

        if ($given !== $expected) {
            throw SSD1306Exception::wrongByteCount($expected, $given);
        }

        match ($this->getAddressingMode()) {
            SSD1306AddressingMode::HORIZONTAL_ADDRESSING_MODE => $this->transmitWindowFrom($origin_x, $origin_y, $width, $height, $spans),
            SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE => $this->transmitHorizontallyFrom($origin_x, $origin_y, $width, $height, $spans),
            SSD1306AddressingMode::PAGE_ADDRESSING_MODE => $this->transmitPagesFrom($origin_x, $origin_y, $width, $height, $spans),
            SSD1306AddressingMode::INVALID => throw SSD1306Exception::invalidAddressingMode(SSD1306AddressingMode::INVALID->name),
        };
    }

    /** @param  list<array{0: int, 1: int}>  $spans */
    protected function transmitWindowFrom(int $x, int $y, int $width, int $height, array $spans): void
    {
        $this->setAddressWindow($x, $y, $width, $height);
        $this->transport()->dataFrom($spans);
    }

    /**
     * Vertical mode, from memory: horizontal addressing for the send, vertical
     * back in a finally. The command to horizontal is inside the try, so a
     * chip that took it before the write failed is put back too. A failed
     * restore is thrown, naming it, with what the switch or the send threw (if
     * anything) kept as its previous.
     *
     * @param  list<array{0: int, 1: int}>  $spans
     */
    protected function transmitHorizontallyFrom(int $x, int $y, int $width, int $height, array $spans): void
    {
        $failure = null;

        try {
            $this->sendCommand(SSD1306OpCode::ADDRESS_MODE_REGISTER, [SSD1306AddressingMode::HORIZONTAL_ADDRESSING_MODE->value]);
            $this->transmitWindowFrom($x, $y, $width, $height, $spans);
        } catch (Throwable $e) {
            $failure = $e;
        } finally {
            try {
                $this->sendCommand(SSD1306OpCode::ADDRESS_MODE_REGISTER, [SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE->value]);
            } catch (Throwable $restore) {
                throw SSD1306Exception::addressingModeNotRestored(SSD1306AddressingMode::VERTICAL_ADDRESSING_MODE->name, $failure ?? $restore);
            }
        }

        if (! is_null($failure)) {
            throw $failure;
        }
    }

    /**
     * Page mode, from memory: per page, the sub-spans that cover that page's
     * width bytes (from offset page × width in the spans' bytes).
     *
     * @param  list<array{0: int, 1: int}>  $spans
     */
    protected function transmitPagesFrom(int $x, int $y, int $width, int $height, array $spans): void
    {
        $first_page = $y >> 3;
        $last_page = ($y + $height - 1) >> 3;
        $page = $first_page;
        $row = [];
        $room = max(1, $width);

        foreach ($spans as [$address, $length]) {
            while ($length > 0 && $page <= $last_page) {
                $take = min($length, $room);
                $row[] = [$address, $take];
                $address += $take;
                $length -= $take;
                $room -= $take;

                if ($room === 0) {
                    $this->setPagePosition($x, $page);
                    $this->transport()->dataFrom($row);
                    $page++;
                    $row = [];
                    $room = max(1, $width);
                }
            }
        }

        if ($row !== [] && $page <= $last_page) {
            $this->setPagePosition($x, $page);
            $this->transport()->dataFrom($row);
        }
    }

    /** Horizontal and vertical modes: one column/page window, one stream. */
    protected function transmitWindow(int $x, int $y, int $width, int $height, array $bytes): void
    {
        $this->setAddressWindow($x, $y, $width, $height);
        $this->transport()->data($bytes);
    }

    /** Page mode: the chip ignores the window, so place and send each page on its own. */
    protected function transmitPages(int $x, int $y, int $width, int $height, array $bytes): void
    {
        $first_page = $y >> 3;
        $last_page = ($y + $height - 1) >> 3;

        foreach (array_chunk($bytes, max(1, $width)) as $offset => $row) {
            if ($first_page + $offset > $last_page) {
                break;
            }

            $this->setPagePosition($x, $first_page + $offset);
            $this->transport()->data($row);
        }
    }

    /**
     * Rows of pages (page-major) → columns of pages (column-major), the order
     * the RAM pointer walks in vertical mode.
     *
     * @param  list<int>  $bytes
     * @return list<int>
     */
    protected function columnMajor(array $bytes, int $width): array
    {
        $rows = array_chunk($bytes, max(1, $width));
        $out = [];

        for ($column = 0; $column < $width; $column++) {
            foreach ($rows as $row) {
                if (isset($row[$column])) {
                    $out[] = $row[$column];
                }
            }
        }

        return $out;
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

    /** How transmit() wants its bytes packed. The same in every addressing mode. */
    public function formatSpec(): FormatSpec
    {
        return $this->format_spec;
    }

    public function setFormatSpec(FormatSpec $format_spec): void
    {
        $this->format_spec = $format_spec;
    }

    public function generateFormatSpec(): FormatSpec
    {
        return new FormatSpec(
            PixelFormat::MONO_VERTICAL_PAGE,
            BitDepth::B1,
            ScanDirection::TOP_TO_BOTTOM,
            BitOrder::LSB_FIRST,
            page_axis: PageAxis::VERTICAL,
        );
    }
}