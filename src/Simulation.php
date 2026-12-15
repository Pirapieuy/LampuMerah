<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/Car.php';
require_once __DIR__ . '/TrafficLight.php';

final class Simulation
{
    private $file;

    private $light;

    private $handle = null;

    private $locked = true;

    private $cars = [];

    private $lastSpawn = ['N' => 0.0, 'S' => 0.0, 'E' => 0.0, 'W' => 0.0];

    private $counters = ['N' => 0, 'S' => 0, 'E' => 0, 'W' => 0];

    private $lastUpdate = 0.0;

    public function __construct(?string $file = null)
    {
        $this->file = $file ?? DATA_FILE;
        $this->light = new TrafficLight($this->alignedCycleStart());
    }

    public function tick(?float $now = null): array
    {
        $now = $now ?? microtime(true);

        $this->open();
        $this->hydrate($this->read(), $now);

        $elapsed = $this->locked ? min(MAX_TIMESTEP, max(0.0, $now - $this->lastUpdate)) : 0.0;
        if ($elapsed > 0.0) {
            $this->advance($elapsed, $now);
            $this->spawn($now);
        }

        if ($this->locked) {
            $this->persist($now);
            $this->close();
        } else {
            $this->release();
        }

        return $this->payload($now);
    }

    private function alignedCycleStart(): float
    {
        // Anchor cycle zero to the Unix epoch so sequence position is stable
        // across requests and always begins with the first configured phase.
        return 0.0;
    }

    private function open(): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }

        $handle = @fopen($this->file, 'c+b');
        if ($handle === false) {
            $this->locked = false;
            $this->handle = null;
            $this->lastUpdate = microtime(true);

            return;
        }

        $this->handle = $handle;
        $this->locked = false;

        for ($i = 0; $i < LOCK_RETRIES; $i++) {
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                $this->locked = true;
                return;
            }
            usleep(LOCK_RETRY_US);
        }
    }

    private function read(): array
    {
        if ($this->handle === null) {
            return [];
        }

        rewind($this->handle);
        $raw = stream_get_contents($this->handle);
        if ($raw === false || $raw === '') {
            return [];
        }

        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    private function persist(float $now): void
    {
        if ($this->handle === null) {
            return;
        }

        $rows = [];
        foreach ($this->cars as $car) {
            $rows[] = $car->toStorage();
        }

        $payload = json_encode([
            'cycleStart' => $this->light->cycleStart(),
            'lastUpdate' => $now,
            'counters'   => $this->counters,
            'lastSpawn'  => $this->lastSpawn,
            'cars'       => $rows,
        ]);

        rewind($this->handle);
        ftruncate($this->handle, 0);
        fwrite($this->handle, $payload);
        fflush($this->handle);
    }

    private function release(): void
    {
        if ($this->handle !== null) {
            @flock($this->handle, LOCK_UN);
            @fclose($this->handle);
            $this->handle = null;
        }
    }

    private function close(): void
    {
        $this->release();
    }

    private function hydrate(array $data, float $now): void
    {
        $cycleStart = isset($data['cycleStart']) ? (float) $data['cycleStart'] : null;
        if ($cycleStart === null || $cycleStart <= 0.0) {
            $cycleStart = floor($now / CYCLE_DURATION) * CYCLE_DURATION;
        }
        $this->light = new TrafficLight($cycleStart);

        $lastUpdate = isset($data['lastUpdate']) ? (float) $data['lastUpdate'] : $now;
        $this->lastUpdate = ($lastUpdate > 0.0 && $lastUpdate <= $now + 1.0) ? $lastUpdate : $now;

        foreach (DIRECTIONS as $dir) {
            $this->counters[$dir]  = (int) ($data['counters'][$dir] ?? 0);
            $this->lastSpawn[$dir] = (float) ($data['lastSpawn'][$dir] ?? 0.0);
        }

        $this->cars = [];
        foreach ((array) ($data['cars'] ?? []) as $row) {
            if (is_array($row)) {
                $this->cars[] = Car::fromStorage($row);
            }
        }
    }

    private function advance(float $elapsed, float $now): void
    {
        $step = CAR_SPEED * $elapsed;

        foreach (DIRECTIONS as $dir) {
            $green = $this->light->isGreen($dir, $now);

            $lane = [];
            foreach ($this->cars as $car) {
                if ($car->direction === $dir) {
                    $lane[] = $car;
                }
            }
            if ($lane === []) {
                continue;
            }

            usort($lane, function (Car $a, Car $b) {
                return $b->position <=> $a->position;
            });

            $ahead = null;
            foreach ($lane as $car) {
                $limit = EXIT_DISTANCE;
                if (!$green && $car->position <= STOP_DISTANCE) {
                    $limit = STOP_DISTANCE;
                }
                if ($ahead !== null) {
                    $limit = min($limit, $ahead->position - CAR_GAP);
                }

                $next = min($car->position + $step, $limit);
                if ($next < $car->position) {
                    $next = $car->position;
                }
                $car->position = $next;
                $ahead = $car;
            }
        }

        $this->cars = array_values(array_filter($this->cars, function (Car $car) {
            return !$car->hasCleared();
        }));
    }

    private function spawn(float $now): void
    {
        foreach (DIRECTIONS as $dir) {
            if ($now - $this->lastSpawn[$dir] < CAR_SPAWN_INTERVAL) {
                continue;
            }

            $count  = 0;
            $queued = 0;
            $rearmost = null;

            foreach ($this->cars as $car) {
                if ($car->direction !== $dir) {
                    continue;
                }
                $count++;
                if ($car->atStopLine()) {
                    $queued++;
                }
                if ($rearmost === null || $car->position < $rearmost) {
                    $rearmost = $car->position;
                }
            }

            if ($count >= MAX_CARS_PER_LANE || $queued >= QUEUE_LIMIT) {
                continue;
            }
            if ($rearmost !== null && $rearmost < SPAWN_CLEARANCE) {
                continue;
            }

            $this->counters[$dir]++;
            $this->cars[] = Car::spawn($dir, $this->counters[$dir]);
            $this->lastSpawn[$dir] = $now;
        }
    }

    public function payload(float $now): array
    {
        $lights  = $this->light->getPhases($now);
        $phases  = [];
        $counts  = ['N' => 0, 'S' => 0, 'E' => 0, 'W' => 0];
        $waiting = ['N' => 0, 'S' => 0, 'E' => 0, 'W' => 0];
        $cars    = [];

        foreach (DIRECTIONS as $dir) {
            $phases[$dir] = $this->light->phaseInfo($dir, $now);
        }

        foreach ($this->cars as $car) {
            $counts[$car->direction]++;
            if ($car->atStopLine()) {
                $waiting[$car->direction]++;
            }
            $cars[] = $car->toArray();
        }

        $active = $this->light->active($now);
        $dir    = $active['direction'];

        return [
            'ts'            => round($now, 3),
            'cycleStart'    => $this->light->cycleStart(),
            'cycleDuration' => (int) CYCLE_DURATION,
            'slotDuration'  => SLOT_DURATION,
            'order'         => PHASE_ORDER,
            'lights'        => $lights,
            'phases'        => $phases,
            'active'        => [
                'direction' => $dir,
                'label'     => DIRECTION_LABELS[$dir],
                'heading'   => DIRECTION_HEADINGS[$dir],
                'axis'      => DIRECTION_AXES[$dir],
                'phase'     => $active['name'],
                'elapsed'   => round($active['elapsed'], 2),
                'remaining' => round($active['remaining'], 2),
                'duration'  => $active['duration'],
                'progress'  => round($active['progress'], 4),
                'next'      => $active['next'],
                'nextLabel' => DIRECTION_LABELS[$active['next']],
                'nextIn'    => round($this->light->untilNextSlot($active), 2),
            ],
            'cars'          => $cars,
            'counts'        => $counts,
            'waiting'       => $waiting,
            'total'         => count($cars),
            'stale'         => !$this->locked,
        ];
    }
}
