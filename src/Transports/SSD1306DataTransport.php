<?php

namespace DeptOfScrapyardRobotics\Displays\SSD1306\Transports;

use Closure;
use DeptOfScrapyardRobotics\Displays\SSD1306\SSD1306Exception;
use GeneralPurposeIO\Contracts\Core\GPIOLevelException;
use GeneralPurposeIO\Contracts\IntegratedCircuits\DataCommander;
use GeneralPurposeIO\Contracts\NutsAndBolts\GPIOTransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\NutsAndBolts\TransactionOutcome;
use GeneralPurposeIO\NutsAndBolts\TransactionRunner;
use Throwable;
use Voyager\Contracts\IOPools\Promise;

/**
 * Commands and display RAM bytes to the panel, recorded into a transaction and run on the bus. Each call outside
 * batch() is a transaction of its own. offloaded() records one the same way and has a worker run it, on a bus that
 * queues jobs. Every one is checked: what the bus refuses (a NACK, a bus error) throws, so a
 * missing or unpowered I2C panel fails boot instead of booting silently.
 */
abstract class SSD1306DataTransport implements DataCommander
{
    private ?Transaction $transaction = null;

    /** Commands recorded since the last data: the chip takes any number of them in a row. */
    private string $commands = '';

    /** @var list<int> their opcodes */
    private array $opcodes = [];

    /** @var array<int, string> what each part of the transaction is, by the position of its first segment */
    private array $names = [];

    public function __construct(
        protected int $max_packet_size
    ) {
        $this->maxPacketSize($max_packet_size);
    }

    abstract protected function bus(): GPIOTransport;

    /** The command bytes, framed for this bus. */
    abstract protected function frameCommands(Transaction $transaction, string $commands): void;

    /**
     * One packet of display RAM bytes, framed for this bus.
     *
     * @param  non-empty-list<string|array{0: int, 1: int}>  $parts  bytes, or [address, length]
     */
    abstract protected function frameData(Transaction $transaction, array $parts): void;

    abstract protected function frameReset(Transaction $transaction): void;

    /** The largest data packet this bus takes in one write. */
    abstract protected function packetLimit(): int;

    abstract public function close(): void;

    /**
     * Everything sent inside $body as one transaction, run when $body returns. Nothing is sent when $body throws. A
     * batch inside a batch joins it.
     *
     * @param  Closure(): void  $body
     *
     * @throws SSD1306Exception when the bus refuses a part of it, or cannot perform one
     */
    public function batch(Closure $body): void
    {
        if (! is_null($this->transaction)) {
            $body();

            return;
        }

        [$transaction, $names] = $this->recorded($body);
        $this->run($transaction, $names);
    }

    /** Whether this bus can carry a transaction out off the calling thread. */
    public function offloads(): bool
    {
        return false;
    }

    /**
     * Everything sent inside $body as one transaction, queued on the bus and carried out off the calling thread.
     * The promise settles with null when it has run, and rejects with the SSD1306Exception batch() would have
     * thrown. Memory the transaction names must stay valid until the promise settles.
     *
     * @param  Closure(): void  $body
     * @return Promise<null>
     *
     * @throws SSD1306Exception when this bus cannot, or when called inside a batch
     */
    public function offloaded(Closure $body): Promise
    {
        if (! $this->offloads()) {
            throw SSD1306Exception::busCannotOffload($this->bus()::class);
        }

        if (! is_null($this->transaction)) {
            throw SSD1306Exception::offloadInsideBatch();
        }

        [$transaction, $names] = $this->recorded($body);

        return $this->runOffThread($transaction, $names);
    }

    /**
     * Records what $body sends as a transaction, and runs none of it.
     *
     * @param  Closure(): void  $body
     * @return array{0: Transaction, 1: array<int, string>} the transaction, and what each part of it is
     */
    private function recorded(Closure $body): array
    {
        $transaction = $this->transaction = new Transaction;

        try {
            $body();
            $this->endCommands();
            $names = $this->names;
        } finally {
            $this->transaction = null;
            $this->commands = '';
            $this->opcodes = [];
            $this->names = [];
        }

        return [$transaction, $names];
    }

    /** @return int the bytes recorded or sent: the command and its data */
    public function command(int $register, array $command_data = []): int
    {
        $bytes = pack('C*', $register, ...$command_data);

        $this->batch(function () use ($register, $bytes): void {
            $this->commands .= $bytes;
            $this->opcodes[] = $register;
        });

        return strlen($bytes);
    }

    public function data(array|string $data = []): void
    {
        $bytes = is_array($data) ? pack('C*', ...$data) : $data;

        if ($bytes !== '') {
            $this->packets(array_map(fn (string $packet): array => [$packet], str_split($bytes, $this->max_packet_size)));
        }
    }

    /**
     * Display RAM bytes at [address, length] spans, in order, in packets of at most max_packet_size bytes. Spans are
     * cut at packet boundaries by address, and no byte passes through PHP. The memory must stay valid until the
     * transaction has run.
     *
     * @param  list<array{0: int, 1: int}>  $spans
     *
     * @throws SSD1306Exception when the bus cannot send from memory, or refused a packet
     */
    public function dataFrom(array $spans): void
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

        $this->packets($packet === [] ? $packets : [...$packets, $packet]);
    }

    /** Data bytes per packet; a longer send is cut into packets of at most this many. */
    public function maxPacketSize(int $size): static
    {
        if ($size < 1 || $size > $this->packetLimit()) {
            throw SSD1306Exception::invalidPacketSize($size, $this->packetLimit());
        }

        $this->max_packet_size = $size;

        return $this;
    }

    public function reset(): void
    {
        $this->batch(fn () => $this->record('reset', $this->frameReset(...)));
    }

    /** @param  list<non-empty-list<string|array{0: int, 1: int}>>  $packets */
    private function packets(array $packets): void
    {
        $this->batch(function () use ($packets): void {
            foreach ($packets as $packet) {
                $this->record('data', fn (Transaction $transaction) => $this->frameData($transaction, $packet));
            }
        });
    }

    /** @param  Closure(Transaction): void  $frame */
    private function record(string $name, Closure $frame): void
    {
        $this->endCommands();
        $this->names[count($this->transaction->segments())] = $name;
        $frame($this->transaction);
    }

    private function endCommands(): void
    {
        if ($this->commands === '') {
            return;
        }

        $this->names[count($this->transaction->segments())] = 'command '.implode(', ', array_map(fn (int $opcode): string => sprintf('0x%02X', $opcode), $this->opcodes));
        $this->frameCommands($this->transaction, $this->commands);
        $this->commands = '';
        $this->opcodes = [];
    }

    /**
     * Queues the transaction on the bus as a job for a worker. A subclass whose bus has via() overrides this.
     *
     * @return Promise<TransactionOutcome>
     */
    protected function queue(Transaction $transaction): Promise
    {
        throw SSD1306Exception::busCannotOffload($this->bus()::class);
    }

    /** @param  array<int, string>  $names */
    private function run(Transaction $transaction, array $names): void
    {
        if ($transaction->isEmpty()) {
            return;
        }

        try {
            $outcome = TransactionRunner::run($this->bus(), $transaction);
        } catch (GPIOLevelException $refusal) {
            throw SSD1306Exception::busCannotSend($this->bus()::class, $refusal);
        }

        $this->ensureCompleted($outcome, $names);
    }

    /**
     * @param  array<int, string>  $names
     * @return Promise<null>
     */
    private function runOffThread(Transaction $transaction, array $names): Promise
    {
        $bus = $this->bus()::class;

        return $this->queue($transaction)->then(
            function (TransactionOutcome $outcome) use ($names): null {
                $this->ensureCompleted($outcome, $names);

                return null;
            },
            fn (Throwable $refusal) => throw ($refusal instanceof GPIOLevelException ? SSD1306Exception::busCannotSend($bus, $refusal) : $refusal),
        );
    }

    /**
     * @param  array<int, string>  $names
     *
     * @throws SSD1306Exception naming the part of the transaction the bus stopped at
     */
    private function ensureCompleted(TransactionOutcome $outcome, array $names): void
    {
        if (! $outcome->completed) {
            $before = array_filter($names, fn (int $at): bool => $at <= $outcome->failed_at, ARRAY_FILTER_USE_KEY);

            throw SSD1306Exception::writeFailed($before[array_key_last($before)]);
        }
    }
}
