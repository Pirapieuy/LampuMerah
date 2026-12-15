<?php

declare(strict_types=1);

const GREEN_DURATION  = 8.0;
const YELLOW_DURATION = 3.0;

const PHASE_ORDER     = ['E', 'S', 'W', 'N'];
const PHASE_COUNT     = 4;
const SLOT_DURATION   = GREEN_DURATION + YELLOW_DURATION;
// Each direction gets green + yellow in sequence; all other directions stay red.
const RED_DURATION    = SLOT_DURATION * (PHASE_COUNT - 1);
const CYCLE_DURATION  = SLOT_DURATION * PHASE_COUNT;

const PHASE_OFFSETS = [
    'E' => 0.0,
    'S' => SLOT_DURATION,
    'W' => SLOT_DURATION * 2.0,
    'N' => SLOT_DURATION * 3.0,
];

const STAGE_SIZE     = 720.0;
const STAGE_CENTER   = STAGE_SIZE / 2.0;              // 360
const LANE_WIDTH     = 60.0;                          // one lane per direction
const ROAD_WIDTH     = LANE_WIDTH * 2.0;              // one lane per direction, both ways
const INTERSECTION_HALF = ROAD_WIDTH / 2.0;            // 60

const CAR_SPEED           = 120.0;  // pixels per second
const CAR_SPAWN_INTERVAL  = 3.5;    // minimum seconds between spawns on one lane
const MAX_CARS_PER_LANE   = 6;      // hard safety cap
const QUEUE_LIMIT         = 3;      // soft cap: cars waiting before the stop line
const SPAWN_CLEARANCE     = 40.0;   // keep the spawn point empty
const CAR_LENGTH          = 40.0;
const CAR_WIDTH           = 20.0;
const CAR_GAP             = 12.0;   // bumper to bumper gap
const STOP_GAP            = 18.0;   // stop line clearance ahead of the intersection

const SPAWN_MARGIN   = 50.0;   // cars appear this far off-stage
const RUNWAY_TO_CENTER = STAGE_CENTER + SPAWN_MARGIN;                        // 410
const STOP_DISTANCE    = RUNWAY_TO_CENTER - (INTERSECTION_HALF + STOP_GAP);  // 332
const EXIT_DISTANCE    = RUNWAY_TO_CENTER + STAGE_CENTER + SPAWN_MARGIN;     // 820

const MAX_TIMESTEP     = 1.0;      // never fast-forward more than a second per tick
const POLL_INTERVAL_MS = 200;
const LOCK_RETRIES     = 24;
const LOCK_RETRY_US    = 5000;

const CAR_COLORS = [
    '#00e5ff', '#ff2d95', '#a855f7', '#39ff14',
    '#ffd60a', '#ff7a18', '#ffffff', '#00ffa3',
];

const DIRECTIONS = ['N', 'S', 'E', 'W'];

const DIRECTION_LABELS = [
    'N' => 'NORTHBOUND',
    'S' => 'SOUTHBOUND',
    'E' => 'EASTBOUND',
    'W' => 'WESTBOUND',
];

const DIRECTION_HEADINGS = [
    'N' => 'HEADING SOUTH',
    'S' => 'HEADING NORTH',
    'E' => 'HEADING WEST',
    'W' => 'HEADING EAST',
];

const DIRECTION_AXES = [
    'N' => 'ns',
    'S' => 'ns',
    'E' => 'ew',
    'W' => 'ew',
];

const LANE_GEOMETRY = [
    'N' => ['axis' => 'y', 'sign' => 1,  'base' => -SPAWN_MARGIN,              'cross' => STAGE_CENTER - LANE_WIDTH / 2.0, 'w' => CAR_WIDTH,  'h' => CAR_LENGTH],
    'S' => ['axis' => 'y', 'sign' => -1, 'base' => STAGE_SIZE + SPAWN_MARGIN,  'cross' => STAGE_CENTER + LANE_WIDTH / 2.0, 'w' => CAR_WIDTH,  'h' => CAR_LENGTH],
    'E' => ['axis' => 'x', 'sign' => -1, 'base' => STAGE_SIZE + SPAWN_MARGIN,  'cross' => STAGE_CENTER - LANE_WIDTH / 2.0, 'w' => CAR_LENGTH, 'h' => CAR_WIDTH],
    'W' => ['axis' => 'x', 'sign' => 1,  'base' => -SPAWN_MARGIN,              'cross' => STAGE_CENTER + LANE_WIDTH / 2.0, 'w' => CAR_LENGTH, 'h' => CAR_WIDTH],
];

const SIGNAL_GEOMETRY = [
    'N' => ['x' => STAGE_CENTER - ROAD_WIDTH / 2.0 - 26.0, 'y' => 246.0],
    'S' => ['x' => STAGE_CENTER + ROAD_WIDTH / 2.0 + 26.0, 'y' => STAGE_SIZE - 246.0],
    'E' => ['x' => STAGE_SIZE - 246.0, 'y' => STAGE_CENTER - ROAD_WIDTH / 2.0 - 26.0],
    'W' => ['x' => 246.0, 'y' => STAGE_CENTER + ROAD_WIDTH / 2.0 + 26.0],
];

const STOP_LINE_GEOMETRY = [
    'N' => ['x' => STAGE_CENTER - LANE_WIDTH, 'y' => -SPAWN_MARGIN + STOP_DISTANCE - 5.0, 'w' => LANE_WIDTH, 'h' => 5.0],
    'S' => ['x' => STAGE_CENTER, 'y' => STAGE_SIZE + SPAWN_MARGIN - STOP_DISTANCE,        'w' => LANE_WIDTH, 'h' => 5.0],
    'E' => ['x' => STAGE_SIZE + SPAWN_MARGIN - STOP_DISTANCE, 'y' => STAGE_CENTER - LANE_WIDTH, 'w' => 5.0, 'h' => LANE_WIDTH],
    'W' => ['x' => -SPAWN_MARGIN + STOP_DISTANCE - 5.0, 'y' => STAGE_CENTER,               'w' => 5.0, 'h' => LANE_WIDTH],
];

const CROSSWALK_GEOMETRY = [
    'N' => ['x' => STAGE_CENTER - ROAD_WIDTH / 2.0, 'y' => STAGE_CENTER - ROAD_WIDTH / 2.0 - 16.0, 'w' => ROAD_WIDTH, 'h' => 14.0, 'dir' => 'y'],
    'S' => ['x' => STAGE_CENTER - ROAD_WIDTH / 2.0, 'y' => STAGE_CENTER + ROAD_WIDTH / 2.0 + 2.0,  'w' => ROAD_WIDTH, 'h' => 14.0, 'dir' => 'y'],
    'E' => ['x' => STAGE_CENTER + ROAD_WIDTH / 2.0 + 2.0,  'y' => STAGE_CENTER - ROAD_WIDTH / 2.0, 'w' => 14.0, 'h' => ROAD_WIDTH, 'dir' => 'x'],
    'W' => ['x' => STAGE_CENTER - ROAD_WIDTH / 2.0 - 16.0, 'y' => STAGE_CENTER - ROAD_WIDTH / 2.0, 'w' => 14.0, 'h' => ROAD_WIDTH, 'dir' => 'x'],
];

const DATA_DIR  = __DIR__ . '/../data';
const DATA_FILE = DATA_DIR . '/simulation.json';
