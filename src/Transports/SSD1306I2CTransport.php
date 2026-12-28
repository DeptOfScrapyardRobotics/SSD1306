<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Transports;

use GeneralPurposeIO\Contracts\I2C\I2CMessageLimit;
use GeneralPurposeIO\Contracts\I2C\I2CTransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\NutsAndBolts\TransactionJob;
use Voyager\Contracts\IOPools\Promise;

/** A message starts with a control byte that says what the rest is: 0x00 for commands, 0x40 for display RAM bytes. */
class SSD1306I2CTransport extends SSD1306DataTransport
{
    public function __construct(
        protected I2CTransport $transport,
        int $max_packet_size = 1024
    ) {
        parent::__construct($max_packet_size);
    }

    public function close(): void {}

    protected function bus(): I2CTransport
    {
        return $this->transport;
    }

    /** The bus queues jobs for a worker through via(), one slave at a time. */
    public function offloads(): bool
    {
        return true;
    }

    /** The slave's own queue keeps this in order with every other send to the panel, blocking ones included. */
    protected function queue(Transaction $transaction): Promise
    {
        return $this->transport->via()->run(TransactionJob::here($transaction));
    }

    protected function frameCommands(Transaction $transaction, string $commands): void
    {
        $this->message($transaction, "\x00".$commands);
    }

    protected function frameData(Transaction $transaction, array $parts): void
    {
        is_string($parts[0])
            ? $this->message($transaction, "\x40".$parts[0])
            : $this->message($transaction, "\x40", $parts);
    }

    /** The bus has no reset line. */
    protected function frameReset(Transaction $transaction): void {}

    /** One I2C message less its control byte. */
    protected function packetLimit(): int
    {
        return I2CMessageLimit::BYTES->value - 1;
    }

    /** @param  list<array{0: int, 1: int}>  $spans */
    private function message(Transaction $transaction, string $bytes, array $spans = []): void
    {
        if (! $transaction->isEmpty()) {
            $transaction->release();
        }

        $transaction->write($bytes);

        foreach ($spans as [$address, $length]) {
            $transaction->writeFrom($address, $length);
        }
    }
}
