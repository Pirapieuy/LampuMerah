(function () {
    'use strict';

    var CFG = window.TRAFFIC_CONFIG || {};
    var LANES = CFG.lanes || {};
    var POLL_MS = CFG.pollInterval || 200;
    var HALF_LEN = (CFG.carLength || 40) / 2;
    var DATA_URL = CFG.dataUrl || 'api/state.php';

    var DIRECTIONS = ['N', 'S', 'E', 'W'];
    var ORDER = CFG.order || ['N', 'E', 'S', 'W'];
    var LABELS = CFG.labels || { N: 'NORTHBOUND', S: 'SOUTHBOUND', E: 'EASTBOUND', W: 'WESTBOUND' };
    var PHASE_COLOR = { green: '#35ff9e', yellow: '#ffc53d', red: '#ff3b5c' };

    var stage = document.getElementById('stage');
    var viewport = document.getElementById('viewport');
    var carsLayer = document.getElementById('cars');
    var modeButtons = document.querySelectorAll('.mode-switch__button');
    var laneGrid = document.getElementById('laneGrid');
    var ring = document.getElementById('ring');
    var phaseCard = document.getElementById('phaseCard');
    var phaseName = document.getElementById('phaseName');
    var phaseSeconds = document.getElementById('phaseSeconds');
    var phaseAxis = document.getElementById('phaseAxis');
    var otherAxis = document.getElementById('otherAxis');
    var totalCars = document.getElementById('totalCars');
    var latencyOut = document.getElementById('latency');
    var statusBox = document.getElementById('status');
    var statusText = document.getElementById('statusText');
    var orderBox = document.getElementById('order');

    var signalLeds = {};
    var laneChips = {};
    var orderChips = {};
    var nodes = new Map();

    var current = new Map();
    var previous = null;
    var hasState = false;
    var receivedAt = 0;
    var window_ = POLL_MS;
    var hud = { phase: 'red', elapsed: 0, duration: 8, remaining: 8, nextIn: 0 };
    var simulationMode = localStorage.getItem('traffic-mode') === 'empty' ? 'empty' : 'cars';

    function setMode(mode) {
        simulationMode = mode === 'empty' ? 'empty' : 'cars';
        stage.classList.toggle('stage--no-cars', simulationMode === 'empty');
        modeButtons.forEach(function (button) {
            var active = button.dataset.mode === simulationMode;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        try { localStorage.setItem('traffic-mode', simulationMode); } catch (error) { /* Storage may be unavailable. */ }
    }

    modeButtons.forEach(function (button) {
        button.addEventListener('click', function () { setMode(button.dataset.mode); });
    });
    setMode(simulationMode);

    DIRECTIONS.forEach(function (dir) {
        var sig = document.querySelector('.signal[data-dir="' + dir + '"]');
        var leds = {};
        Array.prototype.forEach.call(sig.querySelectorAll('.led'), function (led) {
            leds[led.dataset.led] = led;
        });
        signalLeds[dir] = leds;

        if (laneGrid) {
            var chip = document.createElement('div');
            chip.className = 'lane';
            chip.innerHTML =
                '<i class="lane__led"></i>' +
                '<span class="lane__dir">' + dir + '</span>' +
                '<span class="lane__name">' + LABELS[dir] + '</span>' +
                '<b class="lane__count digit">0</b>';
            laneGrid.appendChild(chip);
            laneChips[dir] = {
                row: chip,
                led: chip.querySelector('.lane__led'),
                count: chip.querySelector('.lane__count')
            };
        }
    });

    if (orderBox) ORDER.forEach(function (dir, i) {
        var chip = document.createElement('span');
        chip.className = 'order__step';
        chip.textContent = dir;
        chip.title = LABELS[dir];
        orderBox.appendChild(chip);
        if (i < ORDER.length - 1) {
            var arrow = document.createElement('span');
            arrow.className = 'order__arrow';
            arrow.textContent = '›';
            orderBox.appendChild(arrow);
        }
        orderChips[dir] = chip;
    });

    function rgba(hex, alpha) {
        var n = parseInt(hex.slice(1), 16);
        return 'rgba(' + ((n >> 16) & 255) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + alpha + ')';
    }

    function place(el, dir, position) {
        var lane = LANES[dir];
        if (!lane) { return; }
        var center = lane.base + lane.sign * position - lane.sign * HALF_LEN;
        var x = lane.axis === 'x' ? center : lane.cross;
        var y = lane.axis === 'y' ? center : lane.cross;
        el.style.transform = 'translate3d(' + x + 'px,' + y + 'px,0) translate(-50%,-50%)';
    }

    function buildCar(car) {
        var lane = LANES[car.direction];
        var el = document.createElement('div');
        el.className = 'car car--' + car.direction.toLowerCase();
        el.style.width = lane.w + 'px';
        el.style.height = lane.h + 'px';
        el.style.setProperty('--body', car.color);
        el.style.setProperty('--glow', rgba(car.color, 0.55));
        el.appendChild(document.createElement('span')).className = 'car__tail';
        carsLayer.appendChild(el);
        nodes.set(car.id, el);
        return el;
    }

    function applyState(data) {
        var now = performance.now();
        window_ = hasState ? Math.max(80, now - receivedAt) : POLL_MS;
        receivedAt = now;
        hasState = true;

        previous = current;
        current = new Map();

        data.cars.forEach(function (car) {
            var existed = nodes.has(car.id);
            var el = existed ? nodes.get(car.id) : buildCar(car);
            if (!existed) { place(el, car.direction, car.position); }
            el.classList.toggle('is-waiting', car.waiting === true);
            current.set(car.id, car);
        });

        nodes.forEach(function (el, id) {
            if (!current.has(id)) {
                el.remove();
                nodes.delete(id);
            }
        });

        DIRECTIONS.forEach(function (dir) {
            var phase = data.lights[dir];
            var leds = signalLeds[dir];
            ['red', 'yellow', 'green'].forEach(function (name) {
                leds[name].classList.toggle('is-on', name === phase);
            });
            if (laneChips[dir]) {
                laneChips[dir].led.className = 'lane__led is-' + phase;
                laneChips[dir].count.textContent = data.counts[dir];
                laneChips[dir].row.classList.toggle('is-active', data.active.direction === dir);
            }
        });

        ORDER.forEach(function (dir) {
            if (orderChips[dir]) {
                orderChips[dir].classList.toggle('is-active', data.active.direction === dir);
                orderChips[dir].classList.toggle('is-next', data.active.next === dir);
            }
        });

        stage.dataset.axis = data.active.axis;
        stage.dataset.phase = data.active.phase;
        stage.dataset.lane = data.active.direction;

        hud.phase = data.active.phase;
        hud.elapsed = data.active.elapsed;
        hud.duration = data.active.duration;
        hud.remaining = data.active.remaining;
        hud.nextIn = data.active.nextIn;
        hud.nextLabel = data.active.nextLabel;

        var color = PHASE_COLOR[hud.phase] || PHASE_COLOR.red;
        if (phaseCard) phaseCard.style.setProperty('--accent', color);
        stage.style.setProperty('--accent', color);
        stage.style.setProperty('--active-glow', rgba(color, 0.5));
        if (phaseName) {
            phaseName.textContent = hud.phase;
            phaseName.style.color = color;
        }
        if (phaseAxis) {
            phaseAxis.textContent = data.active.label;
            phaseAxis.title = data.active.heading;
        }
        if (otherAxis) otherAxis.textContent = data.active.nextLabel + ' · ' + data.active.nextIn.toFixed(1) + 's';
        if (totalCars) totalCars.textContent = data.total;
        if (latencyOut) latencyOut.textContent = Math.round(lastLatency) + 'ms';
    }

    var lastLatency = 0;

    function setStatus(kind, text) {
        if (statusBox) statusBox.dataset.state = kind;
        if (statusText) statusText.textContent = text;
    }

    function poll() {
        var t0 = performance.now();
        fetch(DATA_URL, { cache: 'no-store' })
            .then(function (res) {
                if (!res.ok) { throw new Error('HTTP ' + res.status); }
                return res.json();
            })
            .then(function (data) {
                lastLatency = performance.now() - t0;
                applyState(data);
                setStatus('live', 'LIVE LINK · PHP');
            })
            .catch(function () {
                setStatus('error', 'LINK DEGRADED · HOLDING STATE');
            });
    }

    function frame(now) {
        var drift = Math.max(0, (now - receivedAt) / 1000);
        var p = Math.max(0, Math.min(1, (hud.elapsed + drift) / hud.duration));
        var secs = Math.max(0, hud.remaining - drift);

        if (ring) ring.style.setProperty('--p', p.toFixed(4));
        if (phaseSeconds) phaseSeconds.textContent = secs.toFixed(1);
        if (hud.nextLabel && otherAxis) {
            otherAxis.textContent = hud.nextLabel + ' · ' + Math.max(0, hud.nextIn - drift).toFixed(1) + 's';
        }

        var alpha = Math.max(0, Math.min(1, (now - receivedAt) / window_));
        current.forEach(function (car, id) {
            var el = nodes.get(id);
            if (!el) { return; }
            var from = previous && previous.has(id) ? previous.get(id).position : null;
            var pos = from === null ? car.position : from + (car.position - from) * alpha;
            place(el, car.direction, pos);
        });

        requestAnimationFrame(frame);
    }

    function fit() {
        var scale = Math.min(1, (viewport.clientWidth - 24) / 720, (viewport.clientHeight - 24) / 720);
        stage.style.transform = 'translate(-50%,-50%) scale(' + scale.toFixed(4) + ')';
    }

    window.addEventListener('resize', fit);
    fit();
    poll();
    setInterval(poll, POLL_MS);
    requestAnimationFrame(frame);
})();
