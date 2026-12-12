<?php

declare(strict_types=1);

namespace App\Shared;

/**
 * Pagination commune à l'API (meta) et aux écrans (liens page précédente / suivante).
 */
final readonly class Pagination
{
    public const int MAX_LIMIT = 100;

    public int $page;
    public int $limit;

    public function __construct(int $page, int $limit, public int $total = 0)
    {
        $this->page = max(1, $page);
        $this->limit = min(self::MAX_LIMIT, max(1, $limit));
    }

    public static function fromQuery(mixed $page, mixed $limit, int $defaultLimit = 25): self
    {
        return new self(
            is_numeric($page) ? (int) $page : 1,
            is_numeric($limit) ? (int) $limit : $defaultLimit,
        );
    }

    public function withTotal(int $total): self
    {
        return new self($this->page, $this->limit, $total);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }

    public function totalPages(): int
    {
        return max(1, (int) ceil($this->total / $this->limit));
    }

    public function hasNext(): bool
    {
        return $this->page < $this->totalPages();
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    /**
     * @return array{page: int, limit: int, total: int, totalPages: int}
     */
    public function meta(): array
    {
        return [
            'page' => $this->page,
            'limit' => $this->limit,
            'total' => $this->total,
            'totalPages' => $this->totalPages(),
        ];
    }
}
