<?php

namespace Tests\Support;

use SessionHandlerInterface;

/**
 * Test-only session handler for PHP 8.6.
 *
 * Laravel 10's built-in array/file handlers implement SessionHandlerInterface
 * without create_sid() and validateId(), which PHP 8.6 reports as warnings.
 * This handler keeps the same in-memory behavior and satisfies both methods.
 */
class InMemorySessionHandler implements SessionHandlerInterface
{
    /** @var array<string, array{data: string, time: int}> */
    protected array $storage = [];

    protected int $minutes;

    public function __construct($minutes = 120)
    {
        $this->minutes = (int) $minutes;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        if (! isset($this->storage[$id])) {
            return '';
        }

        $session = $this->storage[$id];

        if ($session['time'] < time() - ($this->minutes * 60)) {
            return '';
        }

        return $session['data'];
    }

    public function write(string $id, string $data): bool
    {
        $this->storage[$id] = [
            'data' => $data,
            'time' => time(),
        ];

        return true;
    }

    public function destroy(string $id): bool
    {
        unset($this->storage[$id]);

        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $expiration = time() - $max_lifetime;
        $deleted = 0;

        foreach ($this->storage as $id => $session) {
            if ($session['time'] < $expiration) {
                unset($this->storage[$id]);
                $deleted++;
            }
        }

        return $deleted;
    }

    public function create_sid(): string|false
    {
        return bin2hex(random_bytes(20));
    }

    public function validateId(string $id): bool
    {
        return isset($this->storage[$id]);
    }
}
