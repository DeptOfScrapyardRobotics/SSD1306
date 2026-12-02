<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support;

use GeneralPurposeIO\Contracts\NutsAndBolts\WritesFromMemory;
use GeneralPurposeIO\SPI\SPITransport;

/** An SPI bus that also sends spans of memory. It reads no memory: each write is recorded with the DC level, a send from memory as its [address, length] pairs. */
final class FakeMemorySPITransport extends SPITransport implements WritesFromMemory
{
    /** @var list<array{0: string, 1: list<int>|list<array{0: int, 1: int}>}> ['cmd'|'data'|'memory', bytes or spans] */
    public array $writes = [];

    public ?FakeOutputPin $dc = null;

    public function handle(): string
    {
        return 'fake';
    }

    public function read(int $len): array|false
    {
        return array_fill(0, $len, 0);
    }

    public function write(array|string $data): int
    {
        $bytes = is_array($data) ? array_values($data) : array_values(unpack('C*', $data));
        $this->writes[] = [$this->dc?->state ? 'data' : 'cmd', $bytes];

        return count($bytes);
    }

    public function writeFrom(array $spans): int
    {
        $this->writes[] = [$this->dc?->state ? 'memory' : 'memory-with-dc-low', $spans];

        return array_sum(array_column($spans, 1));
    }

    public function transfer(array|string $data): array|false
    {
        return false;
    }

    public function writeRead(array|string $bytes_to_write, int $bytes_to_read): array|false
    {
        return array_fill(0, $bytes_to_read, 0);
    }

    public function speed(int $hz): static
    {
        $this->hz = $hz;

        return $this;
    }

    public function clock(): ?int
    {
        return $this->hz;
    }

    protected function beginSelection(): void {}

    protected function endSelection(): void {}

    protected function release(): void {}
}
