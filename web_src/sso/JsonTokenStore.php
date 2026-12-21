<?php

declare(strict_types=1);

namespace App\SSO;

/** Broker token storage scoped to the current PHP session. */
final class JsonTokenStore implements \ArrayAccess
{
    public function __construct(private readonly string $directory)
    {
        if (session_status() !== PHP_SESSION_ACTIVE || session_id() === '') {
            throw new \RuntimeException('Start the PHP session before using SSO token storage.');
        }
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Cannot create SSO token directory.');
        }
    }

    private function path(): string
    {
        return rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . hash('sha256', session_id()) . '.json';
    }

    public function migrateFrom(string $previousSessionId): void
    {
        if ($previousSessionId === '' || $previousSessionId === session_id()) return;
        $previous = rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . hash('sha256', $previousSessionId) . '.json';
        if (!is_file($previous)) return;
        $tokens = json_decode((string)file_get_contents($previous), true);
        if (!is_array($tokens)) throw new \RuntimeException('Invalid previous SSO token file.');
        $this->write($tokens);
        unlink($previous);
    }

    private function read(): array
    {
        $path = $this->path();
        if (!is_file($path)) return [];
        $value = json_decode((string)file_get_contents($path), true);
        return is_array($value) ? $value : [];
    }

    private function write(array $tokens): void
    {
        $path = $this->path();
        $temp = tempnam($this->directory, 'sso-');
        if ($temp === false) throw new \RuntimeException('Cannot create temporary SSO token file.');
        try {
            if (file_put_contents($temp, json_encode($tokens, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
                throw new \RuntimeException('Cannot save SSO token.');
            }
            @chmod($temp, 0600);
            if (!rename($temp, $path)) throw new \RuntimeException('Cannot replace SSO token file.');
        } finally {
            if (is_file($temp)) unlink($temp);
        }
    }

    public function offsetExists(mixed $offset): bool { return isset($this->read()[(string)$offset]); }
    public function offsetGet(mixed $offset): mixed { return $this->read()[(string)$offset] ?? null; }
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $tokens = $this->read();
        $tokens[(string)$offset] = $value;
        $this->write($tokens);
    }
    public function offsetUnset(mixed $offset): void
    {
        $tokens = $this->read();
        unset($tokens[(string)$offset]);
        if ($tokens) $this->write($tokens);
        elseif (is_file($this->path())) unlink($this->path());
    }
}
