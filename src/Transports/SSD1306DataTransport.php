<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Transports;

use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use GeneralPurposeIO\Contracts\IntegratedCircuits\DataCommander;

/**
 * Commands and display RAM bytes to the panel. Every write is checked: a short or failed write (a NACK, a bus
 * error) throws, so a missing or unpowered I2C panel fails boot instead of booting silently.
 */
abstract class SSD1306DataTransport implements DataCommander
{
    public function __construct(
        protected int $max_packet_size
    ) {
        $this->maxPacketSize($max_packet_size);
    }

    abstract protected function closeMain(): void;
    abstract protected function sendData(array|string $data = []): void;
    /** @param  list<array{0: int, 1: int}>  $spans  one packet: [address, length] pairs of at most max_packet_size bytes in all */
    abstract protected function sendDataFrom(array $spans): void;
    abstract protected function sendCommand(int $register, array $command_data = []): int;

    /** The largest data packet this bus takes in one write. */
    abstract protected function packetLimit(): int;

    public function command(int $register, array $command_data = []): int
    {
        return $this->sendCommand($register, $command_data);
    }

    public function data(array|string $data = []): void
    {
        $this->sendData($data);
    }

    /**
     * Display RAM bytes read at [address, length] spans, in order, sent in
     * packets of at most max_packet_size bytes, as data() sends a list. The
     * spans are cut at packet boundaries by address; no byte passes through
     * PHP. The memory must stay valid until this returns.
     *
     * @param  list<array{0: int, 1: int}>  $spans
     *
     * @throws SSD1306Exception when the bus cannot send from memory, or wrote fewer bytes than asked
     */
    public function dataFrom(array $spans): void
    {
        foreach ($this->packets($spans) as $packet) {
            $this->sendDataFrom($packet);
        }
    }

    /**
     * The spans regrouped into packets of at most max_packet_size bytes each,
     * a span that crosses a boundary cut in two at that address.
     *
     * @param  list<array{0: int, 1: int}>  $spans
     * @return list<list<array{0: int, 1: int}>>
     */
    protected function packets(array $spans): array
    {
        $packets = [];
        $packet = [];
        $room = $this->max_packet_size;

        foreach ($spans as [$address, $length]) {
            while ($length > 0) {
                $take = min($length, $room);
                $packet[] = [$address, $take];
                $address += $take;
                $length -= $take;
                $room -= $take;

                if ($room === 0) {
                    $packets[] = $packet;
                    $packet = [];
                    $room = $this->max_packet_size;
                }
            }
        }

        if ($packet !== []) {
            $packets[] = $packet;
        }

        return $packets;
    }

    /** Data bytes per write; transmit() splits a frame into packets of at most this many. */
    public function maxPacketSize(int $size): static
    {
        if ($size < 1 || $size > $this->packetLimit()) {
            throw SSD1306Exception::invalidPacketSize($size, $this->packetLimit());
        }

        $this->max_packet_size = $size;

        return $this;
    }

    public function reset(): void {}

    public function close(): void
    {
        $this->closeMain();
    }

    /** @throws SSD1306Exception when the bus wrote fewer bytes than asked */
    protected function checked(string $what, int $expected, int $written): int
    {
        if ($written !== $expected) {
            throw SSD1306Exception::writeFailed($what, $expected, $written);
        }

        return $written;
    }
}
