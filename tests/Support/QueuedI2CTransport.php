<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Tests\Support;

use DeptOfScrapyardRobotics\Displays\SSD1306\Transports\SSD1306I2CTransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\NutsAndBolts\TransactionRunner;
use Throwable;
use Voyager\Contracts\IOPools\Loop;
use Voyager\Contracts\IOPools\Promise;

/**
 * The I2C transport with the worker in the test's hands: a queued transaction waits until the test has the worker
 * run it on the bus, or fail before it could.
 */
final class QueuedI2CTransport extends SSD1306I2CTransport
{
    /** @var list<array{0: Transaction, 1: Promise}> the transactions no worker has run, oldest first */
    public array $queued = [];

    public function __construct(
        private readonly Loop $loop,
        FakeMemoryI2CTransport $bus,
        int $max_packet_size = 1024,
    ) {
        parent::__construct($bus, $max_packet_size);
    }

    protected function queue(Transaction $transaction): Promise
    {
        $this->queued[] = [$transaction, $promise = $this->loop->promise()];

        return $promise;
    }

    /** The worker runs the oldest transaction on the bus. */
    public function work(): void
    {
        [$transaction, $promise] = array_shift($this->queued);
        $promise->resolve(TransactionRunner::run($this->bus(), $transaction));
    }

    /** The worker could not run the oldest transaction. */
    public function fail(Throwable $why): void
    {
        array_shift($this->queued)[1]->reject($why);
    }
}
