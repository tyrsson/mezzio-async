#!/usr/bin/env node
// Reads a k6 JSON output and reports the best 10 second window of the load phase, following the
// protocol in Laravel's benchmark README: pick the window with the most requests where nothing
// failed, and compute percentiles from that window's http_req_duration samples.
//
//   node analyse.js results/<run>.json.gz
//
// The gzip check is reported but does not gate the window: see README.md, deviation 7.

const fs = require('node:fs');
const zlib = require('node:zlib');
const readline = require('node:readline');

const WINDOW_SECONDS = 10;
const PAYLOAD_CHECKS = new Set(['valid full feed page', 'correct chirp detail']);

async function main(file) {
  const input = fs.createReadStream(file).pipe(zlib.createGunzip());
  const lines = readline.createInterface({ input, crlfDelay: Infinity });

  const windows = new Map();

  const bucketFor = (time) => {
    const seconds = Math.floor(Date.parse(time) / 1000);
    return seconds - (seconds % WINDOW_SECONDS);
  };

  const windowFor = (time) => {
    const key = bucketFor(time);
    let window = windows.get(key);
    if (!window) {
      window = { requests: 0, failures: 0, gzipFailures: 0, durations: [], dropped: 0 };
      windows.set(key, window);
    }
    return window;
  };

  for await (const line of lines) {
    if (line === '') continue;
    const point = JSON.parse(line);
    if (point.type !== 'Point') continue;

    const tags = point.data.tags || {};
    if (tags.phase !== 'load') continue;

    const window = windowFor(point.data.time);

    if (point.metric === 'http_reqs') {
      window.requests += 1;
      continue;
    }
    if (point.metric === 'http_req_duration') {
      window.durations.push(point.data.value);
      continue;
    }
    if (point.metric === 'http_req_failed') {
      if (point.data.value === 1) window.failures += 1;
      continue;
    }
    if (point.metric === 'checks') {
      if (point.data.value === 1) continue;
      if (tags.check === 'gzip response encoding') {
        window.gzipFailures += 1;
      } else if (PAYLOAD_CHECKS.has(tags.check)) {
        // A payload failure is a failure of the run, not of the window's traffic.
        window.failures += 1;
      }
    }
  }

  const usable = [...windows.entries()].filter(([, w]) => w.requests > 0);

  if (usable.length === 0) {
    console.error(`No load-phase samples in ${file}`);
    process.exit(1);
  }

  const clean = usable.filter(([, w]) => w.failures === 0);
  const candidates = clean.length > 0 ? clean : usable;

  // Most requests in the window; ties broken by a lower p99 so the choice is deterministic.
  candidates.sort((a, b) => b[1].requests - a[1].requests || percentile(a[1].durations, 99) - percentile(b[1].durations, 99));
  const [start, best] = candidates[0];

  const result = {
    file,
    window_start: new Date(start * 1000).toISOString(),
    clean_window_found: clean.length > 0,
    requests: best.requests,
    requests_per_second: round(best.requests / WINDOW_SECONDS, 1),
    failures: best.failures,
    gzip_check_failures: best.gzipFailures,
    median_ms: round(percentile(best.durations, 50), 2),
    p95_ms: round(percentile(best.durations, 95), 2),
    p99_ms: round(percentile(best.durations, 99), 2),
    samples_in_window: best.durations.length,
  };

  console.log(JSON.stringify(result, null, 2));
}

// Linear interpolation at position (n - 1) * p / 100, which is how Laravel's README computes them.
function percentile(values, p) {
  if (values.length === 0) return 0;
  const sorted = [...values].sort((a, b) => a - b);
  const position = ((sorted.length - 1) * p) / 100;
  const lower = Math.floor(position);
  const upper = Math.ceil(position);
  if (lower === upper) return sorted[lower];
  return sorted[lower] + (sorted[upper] - sorted[lower]) * (position - lower);
}

function round(value, places) {
  const factor = 10 ** places;
  return Math.round(value * factor) / factor;
}

main(process.argv[2]).catch((error) => {
  console.error(error);
  process.exit(1);
});
