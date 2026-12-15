<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Simulation.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Accel-Buffering: no');

try {
    $simulation = new Simulation(DATA_FILE);
    $state      = $simulation->tick();
    echo json_encode($state, JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error' => $e->getMessage(),
        'type'  => get_class($e),
    ]);
}
