<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support;

use GeneralPurposeIO\Contracts\I2C\WritesLeadFromMemory;
use GeneralPurposeIO\I2C\I2CTransport;

/**
 * An I2C bus that also sends a lead and spans of memory as one write. It reads no memory: a list write is recorded as
 * its bytes, a send from memory as ['lead' => bytes, 'spans' => [address, length] pairs], in the order they came. A
 * write whose number (0-based, both kinds and refused ones counted) is in $refuse answers -1, a NACK, and is not
 * recorded; with $refuse_memory every send from memory does.
 */
final class FakeMemoryI2CTransport extends I2CTransport implements WritesLeadFromMemory
{
    /** @var list<list<int>|array{lead: list<int>, spans: list<array{0: int, 1: int}>}> */
    public array $writes = [];

    /** @var list<int> */
    public array $refuse = [];

    public bool $refuse_memory = false;

    private int $attempts = 0;

    public function __construct(int $address = 0x3C)
    {
        parent::__construct($address);
    }

    /** Forget every write so far, refused ones included, so write numbers count from 0 again. */
    public function forget(): void
    {
        $this->writes = [];
        $this->attempts = 0;
    }

    public function handle(): string
    {
        return 'fake';
    }

    public function probe(): bool
    {
        return true;
    }

    public function read(int $len): array|false
    {
        return false;
    }

    public function write(array|string $data): int
    {
        if ($this->refused(false)) {
            return -1;
        }

        $bytes = is_array($data) ? array_values($data) : array_values(unpack('C*', $data));
        $this->writes[] = $bytes;

        return count($bytes);
    }

    public function writeLeadFrom(array|string $lead, array $spans): int
    {
        if ($this->refused(true)) {
            return -1;
        }

        $bytes = is_array($lead) ? array_values($lead) : array_values(unpack('C*', $lead) ?: []);
        $this->writes[] = ['lead' => $bytes, 'spans' => $spans];

        return count($bytes) + array_sum(array_column($spans, 1));
    }

    public function writeRead(array|string $bytes_to_write, int $bytes_to_read): array|false
    {
        return false;
    }

    public function bulkWrite(array|string $messages): array|false
    {
        return false;
    }

    private function refused(bool $memory): bool
    {
        $number = $this->attempts++;

        return in_array($number, $this->refuse, true) || ($memory && $this->refuse_memory);
    }

    protected function release(): void {}
}
