<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Transports;

use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use GeneralPurposeIO\Contracts\I2C\I2CTransport;
use GeneralPurposeIO\Contracts\I2C\WritesLeadFromMemory;

/** Control byte 0x00 before commands, 0x40 before display RAM bytes. */
class SSD1306I2CTransport extends SSD1306DataTransport
{
    public function __construct(
        protected I2CTransport $transport,
        int $max_packet_size = 1024
    ) {
        parent::__construct($max_packet_size);
    }

    protected function sendCommand(int $register, array $command_data = []): int
    {
        $payload = [0x00, $register, ...$command_data];

        return $this->checked(sprintf('command 0x%02X', $register), count($payload), $this->transport->write($payload));
    }

    protected function sendData(array|string $data = []): void
    {
        $bytes = is_string($data) ? array_values(unpack('C*', $data) ?: []) : array_values($data);

        foreach (array_chunk($bytes, $this->max_packet_size) as $chunk) {
            $packet = [0x40, ...$chunk];
            $this->checked('data', count($packet), $this->transport->write($packet));
        }
    }

    /** One packet from memory: the 0x40 control byte, then the span bytes, in one write. */
    protected function sendDataFrom(array $spans): void
    {
        if (! $this->transport instanceof WritesLeadFromMemory) {
            throw SSD1306Exception::busCannotSendFromMemory($this->transport::class, WritesLeadFromMemory::class);
        }

        $expected = 1 + array_sum(array_column($spans, 1));
        $this->checked('data', $expected, $this->transport->writeLeadFrom("\x40", $spans));
    }

    /** gpio/i2c takes 8192 bytes per message; the control byte rides in front of each packet. */
    protected function packetLimit(): int
    {
        return 8191;
    }

    protected function closeMain(): void
    {
        //
    }
}
