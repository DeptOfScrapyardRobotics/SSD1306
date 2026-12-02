<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Transports;

use GeneralPurposeIO\Contracts\Digital\DigitalOutTransport;
use GeneralPurposeIO\Contracts\SPI\SPITransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\WritesFromMemory;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;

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

    protected function sendCommand(int $register, array $command_data = []): int
    {
        $this->dc->low();
        $payload = [$register, ...$command_data];

        return $this->checked(sprintf('command 0x%02X', $register), count($payload), $this->transport->write($payload));
    }

    protected function sendData(array|string $data = []): void
    {
        $this->dc->high();

        if (is_string($data)) {
            foreach (str_split($data, $this->max_packet_size) as $chunk) {
                $this->checked('data', strlen($chunk), $this->transport->write($chunk));
            }

            return;
        }

        foreach (array_chunk($data, $this->max_packet_size) as $chunk) {
            $this->checked('data', count($chunk), $this->transport->write($chunk));
        }
    }

    /** One packet from memory: DC high, then the span bytes in one write. */
    protected function sendDataFrom(array $spans): void
    {
        if (! $this->transport instanceof WritesFromMemory) {
            throw SSD1306Exception::busCannotSendFromMemory($this->transport::class, WritesFromMemory::class);
        }

        $this->dc->high();
        $this->checked('data', array_sum(array_column($spans, 1)), $this->transport->writeFrom($spans));
    }

    /** RES# low for at least 3 µs resets the chip; it is ready again once RES# is high. */
    public function reset(): void
    {
        $this->rst->high();
        usleep(3000);

        $this->rst->low();
        usleep(3000);

        $this->rst->high();
        usleep(3000);
    }

    /** SPI adapters split a long write into the bus's own message size. */
    protected function packetLimit(): int
    {
        return PHP_INT_MAX;
    }

    protected function closeMain(): void
    {
        $this->dc->close();
        $this->rst->close();
    }
}
