<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';

final class TrafficLight
{
    public const PHASE_GREEN  = 'green';
    public const PHASE_YELLOW = 'yellow';
    public const PHASE_RED    = 'red';

    private $cycleStart;

    public function __construct(float $cycleStart)
    {
        $this->cycleStart = $cycleStart;
    }

    public function cycleStart(): float
    {
        return $this->cycleStart;
    }

    public function cycleTime(float $now): float
    {
        $t = fmod($now - $this->cycleStart, CYCLE_DURATION);
        if ($t < 0.0) {
            $t += CYCLE_DURATION;
        }

        return $t;
    }

    public function phaseInfo(string $direction, ?float $now = null): array
    {
        $offset = PHASE_OFFSETS[$direction] ?? 0.0;
        $t = fmod($this->cycleTime($now ?? microtime(true)) - $offset, CYCLE_DURATION);
        if ($t < 0.0) {
            $t += CYCLE_DURATION;
        }

        if ($t < GREEN_DURATION) {
            $name = self::PHASE_GREEN;
            $elapsed = $t;
            $duration = GREEN_DURATION;
        } elseif ($t < SLOT_DURATION) {
            $name = self::PHASE_YELLOW;
            $elapsed = $t - GREEN_DURATION;
            $duration = YELLOW_DURATION;
        } else {
            $name = self::PHASE_RED;
            $elapsed = $t - SLOT_DURATION;
            $duration = RED_DURATION;
        }

        $index = array_search($direction, PHASE_ORDER, true);
        $next = PHASE_ORDER[(((int) $index) + 1) % PHASE_COUNT];

        return [
            'name'      => $name,
            'direction' => $direction,
            'elapsed'   => $elapsed,
            'remaining' => max(0.0, $duration - $elapsed),
            'duration'  => $duration,
            'progress'  => $duration > 0.0 ? $elapsed / $duration : 1.0,
            'next'      => $next,
        ];
    }

    public function getPhase(string $direction, ?float $now = null): string
    {
        return $this->phaseInfo($direction, $now)['name'];
    }

    public function getTimeInPhase(string $direction, ?float $now = null): float
    {
        return $this->phaseInfo($direction, $now)['elapsed'];
    }

    public function getTimeUntilNextChange(string $direction, ?float $now = null): float
    {
        return $this->phaseInfo($direction, $now)['remaining'];
    }

    public function isGreen(string $direction, ?float $now = null): bool
    {
        return $this->getPhase($direction, $now) === self::PHASE_GREEN;
    }

    public function getPhases(?float $now = null): array
    {
        $now = $now ?? microtime(true);
        $out = [];
        foreach (DIRECTIONS as $dir) {
            $out[$dir] = $this->getPhase($dir, $now);
        }

        return $out;
    }

    /**
     * The single lane that currently owns the intersection.
     * Slots never overlap, so at most one direction is off red at any moment.
     */
    public function active(?float $now = null): array
    {
        $now = $now ?? microtime(true);
        foreach (PHASE_ORDER as $dir) {
            $info = $this->phaseInfo($dir, $now);
            if ($info['name'] !== self::PHASE_RED) {
                return $info;
            }
        }

        return $this->phaseInfo(PHASE_ORDER[0], $now);
    }

    /** Seconds until the next lane in the sequence turns green. */
    public function untilNextSlot(array $active): float
    {
        return $active['name'] === self::PHASE_GREEN
            ? max(0.0, GREEN_DURATION - $active['elapsed'])
            : max(0.0, SLOT_DURATION - GREEN_DURATION - $active['elapsed']);
    }
}
