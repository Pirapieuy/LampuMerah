<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';

final class Car
{
    public $id;

    public $direction;

    public $position;

    public $color;

    public function __construct(string $id, string $direction, float $position, string $color)
    {
        $this->id        = $id;
        $this->direction = $direction;
        $this->position  = $position;
        $this->color     = $color;
    }

    public static function spawn(string $direction, int $serial): self
    {
        return new self(
            $direction . '_' . str_pad((string) $serial, 3, '0', STR_PAD_LEFT),
            $direction,
            0.0,
            CAR_COLORS[array_rand(CAR_COLORS)]
        );
    }

    public function atStopLine(): bool
    {
        return $this->position <= STOP_DISTANCE + 0.01;
    }

    public function hasCleared(): bool
    {
        return $this->position >= EXIT_DISTANCE;
    }

    public function toArray(): array
    {
        return [
            'id'        => $this->id,
            'direction' => $this->direction,
            'position'  => round($this->position, 2),
            'color'     => $this->color,
            'waiting'   => $this->atStopLine(),
        ];
    }

    public function toStorage(): array
    {
        return [
            'id' => $this->id,
            'd'  => $this->direction,
            'p'  => round($this->position, 3),
            'c'  => $this->color,
        ];
    }

    public static function fromStorage(array $row): self
    {
        return new self(
            (string) ($row['id'] ?? 'X_000'),
            (string) ($row['d'] ?? 'N'),
            (float) ($row['p'] ?? 0.0),
            (string) ($row['c'] ?? '#00e5ff')
        );
    }
}
