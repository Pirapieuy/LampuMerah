<?php

declare(strict_types=1);

require_once __DIR__ . '/src/config.php';
require_once __DIR__ . '/src/TrafficLight.php';

$bootstrap = [
    'stageSize'    => STAGE_SIZE,
    'carLength'    => CAR_LENGTH,
    'lanes'        => LANE_GEOMETRY,
    'order'        => PHASE_ORDER,
    'labels'       => DIRECTION_LABELS,
    'headings'     => DIRECTION_HEADINGS,
    'axes'         => DIRECTION_AXES,
    'timings'      => [
        'green'  => GREEN_DURATION,
        'yellow' => YELLOW_DURATION,
        'red'    => RED_DURATION,
        'slot'   => SLOT_DURATION,
        'cycle'  => CYCLE_DURATION,
    ],
    'pollInterval' => POLL_INTERVAL_MS,
    'dataUrl'      => 'api/state.php',
];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Neon Junction &mdash; PHP Traffic Light Simulation</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app">

    <nav class="mode-switch" aria-label="Pilih mode simulasi">
        <span class="mode-switch__label">MODE SIMULASI</span>
        <button class="mode-switch__button is-active" type="button" data-mode="cars" aria-pressed="true">Mode 1 · Dengan mobil</button>
        <button class="mode-switch__button" type="button" data-mode="empty" aria-pressed="false">Mode 2 · Tanpa mobil</button>
    </nav>

    <main class="viewport" id="viewport">
        <div class="stage" id="stage">
            <div class="stage__grid"></div>

            <div class="road road--vertical"></div>
            <div class="road road--horizontal"></div>
            <div class="junction"></div>

            <div class="lane-dash lane-dash--vertical"></div>
            <div class="lane-dash lane-dash--horizontal"></div>

            <div class="edge edge--left"></div>
            <div class="edge edge--right"></div>
            <div class="edge edge--top"></div>
            <div class="edge edge--bottom"></div>

            <?php foreach (CROSSWALK_GEOMETRY as $key => $cw): ?>
                <div class="crosswalk crosswalk--<?= strtolower($key) ?>"></div>
            <?php endforeach; ?>

            <?php foreach (STOP_LINE_GEOMETRY as $key => $line): ?>
                <div class="stopline stopline--<?= strtolower($key) ?>"></div>
            <?php endforeach; ?>

            <?php foreach (SIGNAL_GEOMETRY as $key => $sig): ?>
                <div class="signal signal--<?= strtolower($key) ?>" data-dir="<?= $key ?>">
                    <span class="led led--red" data-led="red"></span>
                    <span class="led led--yellow" data-led="yellow"></span>
                    <span class="led led--green" data-led="green"></span>
                </div>
            <?php endforeach; ?>

            <div class="beacon" id="beacon"></div>
            <div class="cars" id="cars"></div>
        </div>
    </main>
</div>

<script>window.TRAFFIC_CONFIG = <?= json_encode($bootstrap, JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="assets/js/traffic.js"></script>
</body>
</html>
