<?php

declare(strict_types=1);

namespace armorshard\pmholograms;

use Ramsey\Uuid\UuidInterface;

/**
 * @internal
 */
final class PageViewerMap {
    /** @var array<string, int> */
    private array $viewers = [];

    public function __construct() {}

    public function get(UuidInterface $uuid): int {
        return $this->viewers[$uuid->getBytes()] ?? 0;
    }

    public function set(UuidInterface $uuid, int $page): void {
        $this->viewers[$uuid->getBytes()] = $page;
    }

    /**
     * @return array<string, int>
     */
    public function getViewers(): array {
        return $this->viewers;
    }

    public function clear(): void {
        $this->viewers = [];
    }
}
