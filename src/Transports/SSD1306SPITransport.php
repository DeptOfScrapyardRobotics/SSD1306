<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Transports;

use GeneralPurposeIO\Contracts\Digital\DigitalOutTransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\SPI\SPITransport;

/** 4-wire SPI: DC low for commands, high for display RAM bytes; RST pulses the chip's reset on boot. */
class SSD1306SPITransport extends SSD1306DataTransport
{
    public function __construct(
        protected SPITransport $transport,
        protected DigitalOutTransport $dc,
        protected DigitalOutTransport $rst,
        int $max_packet_size = 1024
    ) {
        parent::__construct($max_packet_size);
    }

    public function close(): void
    {
        $this->dc->close();
        $this->rst->close();
    }

    protected function bus(): SPITransport
    {
        return $this->transport;
    }

    protected function frameCommands(Transaction $transaction, string $commands): void
    {
        $transaction->line($this->dc, false)->write($commands);
    }

    protected function frameData(Transaction $transaction, array $parts): void
    {
        $transaction->line($this->dc, true);

        foreach ($parts as $part) {
            is_string($part) ? $transaction->write($part) : $transaction->writeFrom(...$part);
        }
    }

    /** RES# low for at least 3 µs resets the chip; it is ready again once RES# is high. */
    protected function frameReset(Transaction $transaction): void
    {
        $transaction
            ->line($this->rst, true)->wait(3000)
            ->line($this->rst, false)->wait(3000)
            ->line($this->rst, true)->wait(3000);
    }

    /** SPI adapters split a long write into the bus's own message size. */
    protected function packetLimit(): int
    {
        return PHP_INT_MAX;
    }
}
