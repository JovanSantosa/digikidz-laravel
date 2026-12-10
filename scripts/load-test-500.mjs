#!/usr/bin/env node
/**
 * Load test script for DIGIKIDZ Debug Arena (/api/arena).
 *
 * Usage:
 *   node scripts/load-test-500.mjs --url http://127.0.0.1:8000 --key panitia-lokal-digikidz
 */
import { readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";
import { zipSync, strToU8 } from "fflate";

const rootDir = fileURLToPath(new URL("../", import.meta.url));
const costumes = JSON.parse(readFileSync(path.join(rootDir, "resources/js/lib/costumes.json"), "utf8"));

function parseArgs(argv) {
  const opts = {
    url: process.env.ARENA_URL || "http://127.0.0.1:8000",
    key: process.env.ARENA_ADMIN_KEY || "panitia-lokal-digikidz",
    users: 500,
    concurrency: 500,
    saves: 2,
    minutes: 30,
    prefix: "LT" + Date.now().toString(36).toUpperCase().slice(-4),
    sendOrigin: true,
  };
  for (let i = 0; i < argv.length; i++) {
    const arg = argv[i];
    const next = argv[i + 1];
    if (arg === "--url" && next) { opts.url = next; i++; }
    else if (arg === "--key" && next) { opts.key = next; i++; }
    else if (arg === "--users" && next) { opts.users = Number(next); i++; }
    else if (arg === "--concurrency" && next) { opts.concurrency = Number(next); i++; }
    else if (arg === "--saves" && next) { opts.saves = Number(next); i++; }
    else if (arg === "--minutes" && next) { opts.minutes = Number(next); i++; }
    else if (arg === "--prefix" && next) { opts.prefix = next.toUpperCase(); i++; }
    else if (arg === "--no-origin") { opts.sendOrigin = false; }
  }
  return opts;
}

export function makeSb3(missionId) {
  const isM0 = missionId === 0;
  const title = isM0 ? "Robot tersesat" : "Koin kosmik";
  const spriteFile = isM0 ? "robot-sprite.png" : "coin-sprite.png";

  const files = {};
  function addCostume(file, name, cx, cy) {
    const ext = file.split(".").pop();
    const assetId = costumes[file];
    const md5ext = `${assetId}.${ext}`;
    files[md5ext] = new Uint8Array(readFileSync(path.join(rootDir, "public/art", file)));
    return {
      assetId,
      name,
      md5ext,
      dataFormat: ext,
      bitmapResolution: 1,
      rotationCenterX: cx,
      rotationCenterY: cy,
    };
  }

  const bg = addCostume("backdrop.svg", "Arena", 240, 180);
  const actor = addCostume(spriteFile, title, 38, 39);

  const blocks = isM0
    ? {
        b1: { opcode: "event_whenkeypressed", next: "b2", parent: null, inputs: {}, fields: { KEY_OPTION: ["right arrow", null] }, shadow: false, topLevel: true, x: 36, y: 42 },
        b2: { opcode: "motion_changexby", next: null, parent: "b1", inputs: { DX: [1, [4, "10"]] }, fields: {}, shadow: false, topLevel: false },
      }
    : {
        b1: { opcode: "event_whenkeypressed", next: "b2", parent: null, inputs: {}, fields: { KEY_OPTION: ["space", null] }, shadow: false, topLevel: true, x: 36, y: 42 },
        b2: { opcode: "data_changevariableby", next: null, parent: "b1", inputs: { VALUE: [1, [4, "5"]] }, fields: { VARIABLE: ["skor", "arena-score"] }, shadow: false, topLevel: false },
      };

  const base = { variables: {}, lists: {}, broadcasts: {}, blocks: {}, comments: {}, currentCostume: 0, sounds: [], volume: 100 };
  const monitors = isM0
    ? []
    : [{
        id: "arena-score",
        mode: "default",
        opcode: "data_variable",
        params: { VARIABLE: "skor" },
        spriteName: null,
        value: 0,
        width: 0,
        height: 0,
        x: 8,
        y: 8,
        visible: true,
        sliderMin: 0,
        sliderMax: 100,
        isDiscrete: true,
      }];

  const project = {
    targets: [
      {
        ...base,
        isStage: true,
        name: "Stage",
        variables: { "arena-score": ["skor", 0], "arena-energy": ["energi", 3] },
        costumes: [bg],
        layerOrder: 0,
        tempo: 60,
        videoTransparency: 50,
        videoState: "on",
        textToSpeechLanguage: null,
      },
      {
        ...base,
        isStage: false,
        name: title,
        blocks,
        costumes: [actor],
        layerOrder: 1,
        visible: true,
        x: 0,
        y: 0,
        size: 100,
        direction: 90,
        draggable: false,
        rotationStyle: "all around",
      },
    ],
    monitors,
    extensions: [],
    meta: { semver: "3.0.0", vm: "0.2.0", agent: "DIGIKIDZ Debug Arena" },
  };
  files["project.json"] = strToU8(JSON.stringify(project));
  return zipSync(files);
}

function percentile(sorted, p) {
  if (!sorted.length) return 0;
  const idx = Math.min(sorted.length - 1, Math.floor((p / 100) * sorted.length));
  return sorted[idx];
}

export function summarize(values) {
  if (!values.length) return { count: 0, min: 0, avg: 0, p50: 0, p95: 0, p99: 0, max: 0 };
  const sorted = [...values].sort((a, b) => a - b);
  const sum = sorted.reduce((acc, v) => acc + v, 0);
  return {
    count: sorted.length,
    min: Math.round(sorted[0]),
    avg: Math.round(sum / sorted.length),
    p50: Math.round(percentile(sorted, 50)),
    p95: Math.round(percentile(sorted, 95)),
    p99: Math.round(percentile(sorted, 99)),
    max: Math.round(sorted[sorted.length - 1]),
  };
}

async function main() {
  const opts = parseArgs(process.argv.slice(2));
  const baseUrl = opts.url.replace(/\/$/, "");
  const endpoint = `${baseUrl}/api/arena`;
  const originHeader = opts.sendOrigin ? { Origin: new URL(baseUrl).origin } : {};

  console.log(`Target      : ${endpoint}`);
  console.log(`Users       : ${opts.users}`);
  console.log(`Concurrency : ${opts.concurrency}`);
  console.log(`Saves/user  : ${opts.saves} (.sb3 binary uploads)`);
  console.log(`Code prefix : ${opts.prefix}_*`);
  console.log("");

  const stats = {
    latencies: { open: [], start: [], save: [], finish: [] },
    statuses: new Map(),
    errors: [],
    completedUsers: 0,
    failedUsers: 0,
  };

  function recordStatus(status) {
    const key = String(status);
    stats.statuses.set(key, (stats.statuses.get(key) || 0) + 1);
  }

  async function timedPost(actionName, body, extraHeaders = {}, isBinary = false) {
    const startedAt = performance.now();
    try {
      const res = await fetch(endpoint, {
        method: "POST",
        headers: {
          ...originHeader,
          ...(isBinary
            ? { "Content-Type": "application/x.scratch.sb3" }
            : { "Content-Type": "application/json" }),
          ...extraHeaders,
        },
        body: isBinary ? body : JSON.stringify(body),
      });
      const elapsed = performance.now() - startedAt;
      recordStatus(res.status);
      if (actionName in stats.latencies) stats.latencies[actionName].push(elapsed);
      const data = isBinary || actionName !== "download" ? await res.json().catch(() => null) : await res.arrayBuffer();
      if (!res.ok) {
        throw new Error(`HTTP ${res.status}: ${data?.error || res.statusText}`);
      }
      return data;
    } catch (err) {
      const elapsed = performance.now() - startedAt;
      if (!String(err.message).startsWith("HTTP ")) {
        recordStatus("NETWORK_ERR");
        if (actionName in stats.latencies) stats.latencies[actionName].push(elapsed);
      }
      throw err;
    }
  }

  const codes = Array.from({ length: opts.users }, (_, i) => `${opts.prefix}_${String(i + 1).padStart(4, "0")}`);
  console.log("1/4 Registering virtual participants via Panitia API...");
  const issueStart = performance.now();
  for (let i = 0; i < codes.length; i += 100) {
    const batch = codes.slice(i, i + 100);
    const roster = batch.map((code, idx) => `Peserta Uji ${i + idx + 1}\t${code}`).join("\n");
    await timedPost("issue", { action: "issue", roster, minutes: opts.minutes }, { "x-arena-key": opts.key });
  }
  console.log(`    Registered ${codes.length} users in ${Math.round(performance.now() - issueStart)} ms.`);

  const sb3Payloads = [makeSb3(0), makeSb3(1)];

  console.log(`2/4 Running ${opts.users} users (max ${opts.concurrency} concurrent)...`);
  let cursor = 0;
  const runStart = performance.now();

  async function runSingleUser(code) {
    try {
      await timedPost("open", { action: "open", code });
      const started = await timedPost("start", { action: "start", code });
      let revision = started.revision;

      for (let s = 0; s < opts.saves; s++) {
        const missionId = s % 2;
        const saved = await timedPost(
          "save",
          sb3Payloads[missionId],
          {
            "x-participant-code": code,
            "x-mission": String(missionId),
            "x-revision": String(revision),
          },
          true
        );
        revision = saved.revision;
      }

      await timedPost("finish", { action: "finish", code, revision });
      stats.completedUsers++;
    } catch (err) {
      stats.failedUsers++;
      if (stats.errors.length < 15) {
        stats.errors.push(`${code}: ${err.message}`);
      }
    }
  }

  const workerCount = Math.max(1, Math.min(opts.concurrency, codes.length));
  await Promise.all(
    Array.from({ length: workerCount }, async () => {
      while (cursor < codes.length) {
        const idx = cursor++;
        await runSingleUser(codes[idx]);
      }
    })
  );

  const totalRunMs = performance.now() - runStart;

  console.log("3/4 Checking Panitia list & sample .sb3 download...");
  const listData = await timedPost("list", { action: "list" }, { "x-arena-key": opts.key });
  const sample = listData.entries.find(e => e.code.startsWith(opts.prefix + "_") && e.sb3Missions?.length);
  if (sample) {
    await timedPost("download", { action: "download", code: sample.code, id: sample.sb3Missions[0] }, { "x-arena-key": opts.key });
  }

  const totalRequests = Array.from(stats.statuses.values()).reduce((a, b) => a + b, 0);
  console.log("");
  console.log("4/4 Load Test Summary");
  console.log("========================================");
  console.log(`Completed users : ${stats.completedUsers} / ${opts.users}`);
  console.log(`Failed users    : ${stats.failedUsers}`);
  console.log(`Total run time  : ${(totalRunMs / 1000).toFixed(2)} s`);
  console.log(`Throughput      : ${(totalRequests / (totalRunMs / 1000)).toFixed(1)} req/s`);
  console.log("HTTP statuses   :", Object.fromEntries(stats.statuses.entries()));
  console.log("");
  console.log("Latency per action (ms):");
  for (const [name, vals] of Object.entries(stats.latencies)) {
    const s = summarize(vals);
    console.log(`  ${name.padEnd(7)} count=${String(s.count).padEnd(4)} min=${s.min} avg=${s.avg} p50=${s.p50} p95=${s.p95} p99=${s.p99} max=${s.max}`);
  }
  if (stats.errors.length) {
    console.log("");
    console.log("Sample errors (up to 15):");
    for (const e of stats.errors) console.log(`  - ${e}`);
  }

  if (stats.failedUsers > 0) process.exitCode = 1;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  main().catch(err => {
    console.error("Load test aborted:", err);
    process.exit(1);
  });
}
