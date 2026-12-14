<?php

declare(strict_types=1);

namespace AtlasDemo;

/**
 * A tiny JSON-file message store (good enough for PHP's built-in server).
 */
final class MessageStore
{
    public function __construct(private string $file)
    {
    }

    /** @return array<string, array<string, mixed>> */
    private function load(): array
    {
        if (!is_file($this->file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($this->file), true);
        return is_array($data) ? $data : [];
    }

    /** @param array<string, mixed> $message */
    public function save(array $message): void
    {
        $all = $this->load();
        $all[$message['id']] = $message;
        file_put_contents($this->file, json_encode($all), LOCK_EX);
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return $this->load()[$id] ?? null;
    }

    public function nextId(): string
    {
        return (string) (count($this->load()) + 1);
    }
}
