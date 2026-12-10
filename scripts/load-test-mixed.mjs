#!/usr/bin/env node
/**
 * Uji beban campuran DIGIKIDZ Debug Arena (/api/arena): Scratch + Roblox Studio + Construct 3 sekaligus.
 *
 * Contoh:
 *   node scripts/load-test-mixed.mjs --url https://arena.contoh.id --key KUNCI_PANITIA
 *   node scripts/load-test-mixed.mjs --scratch 70 --roblox 20 --construct 20 --ramp 10
 *
 * Alur per peserta:
 *   Scratch : open, start, save x2 (.sb3), finish
 *   Roblox / Construct : open, start, unduh peta lomba, unggah latihan, unggah peta x2 (kunci jawaban), finish
 * Satu "panitia" ikut memanggil daftar peserta (list) tiap beberapa detik selama pengujian.
 *
 * Data uji memakai kode berawalan --prefix. Hapus sesudahnya, misalnya:
 *   DELETE FROM entries WHERE code LIKE 'LTxxxx%';  (dan folder storage/app/private/projects/<kode>)
 */
import { makeSb3, summarize } from "./load-test-500.mjs";

function parseArgs(argv) {
  const opts = {
    url: process.env.ARENA_URL || "http://127.0.0.1:8000",
    key: process.env.ARENA_ADMIN_KEY || "",
    scratch: 70,
    roblox: 20,
    construct: 20,
    ramp: 10,
    minutes: 30,
    listEvery: 3,
    prefix: "LT" + Date.now().toString(36).toUpperCase().slice(-4),
    sendOrigin: true,
  };
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    const n = argv[i + 1];
    if (a === "--url" && n) { opts.url = n; i++; }
    else if (a === "--key" && n) { opts.key = n; i++; }
    else if (a === "--scratch" && n) { opts.scratch = Number(n); i++; }
    else if (a === "--roblox" && n) { opts.roblox = Number(n); i++; }
    else if (a === "--construct" && n) { opts.construct = Number(n); i++; }
    else if (a === "--ramp" && n) { opts.ramp = Number(n); i++; }
    else if (a === "--minutes" && n) { opts.minutes = Number(n); i++; }
    else if (a === "--list-every" && n) { opts.listEvery = Number(n); i++; }
    else if (a === "--prefix" && n) { opts.prefix = n.toUpperCase(); i++; }
    else if (a === "--no-origin") { opts.sendOrigin = false; }
  }
  return opts;
}

const sleep = ms => new Promise(r => setTimeout(r, ms));

async function main() {
  const opts = parseArgs(process.argv.slice(2));
  if (!opts.key) {
    console.error("Isi kunci panitia: --key KUNCI atau env ARENA_ADMIN_KEY.");
    process.exit(2);
  }
  const base = opts.url.replace(/\/$/, "");
  const endpoint = `${base}/api/arena`;
  const origin = opts.sendOrigin ? { Origin: new URL(base).origin } : {};
  const adminHeader = { "x-arena-key": opts.key };

  const stats = {};
  const statuses = new Map();
  const errors = [];
  const done = { scratch: 0, roblox: 0, construct: 0 };
  const failed = { scratch: 0, roblox: 0, construct: 0 };

  function record(track, action, ms) {
    const k = `${track}/${action}`;
    (stats[k] ||= []).push(ms);
  }

  async function call(track, action, { json, bytes, type, headers = {}, expect = "json" }) {
    const t0 = performance.now();
    let res;
    try {
      res = await fetch(endpoint, {
        method: "POST",
        headers: { ...origin, "Content-Type": type || "application/json", ...headers },
        body: bytes ?? JSON.stringify(json),
      });
      const data = expect === "bytes" ? Buffer.from(await res.arrayBuffer()) : await res.json().catch(() => null);
      record(track, action, performance.now() - t0);
      statuses.set(String(res.status), (statuses.get(String(res.status)) || 0) + 1);
      if (!res.ok) throw new Error(`HTTP ${res.status}: ${data?.error || res.statusText}`);
      return data;
    } catch (e) {
      if (!res) {
        record(track, action, performance.now() - t0);
        statuses.set("NETWORK_ERR", (statuses.get("NETWORK_ERR") || 0) + 1);
      }
      throw e;
    }
  }

  const plan = [
    ["scratch", opts.scratch, "S"],
    ["roblox", opts.roblox, "R"],
    ["construct", opts.construct, "C"],
  ];
  const people = [];
  for (const [track, count, tag] of plan) {
    for (let i = 1; i <= count; i++) people.push({ track, code: `${opts.prefix}_${tag}${String(i).padStart(3, "0")}` });
  }

  console.log(`Target      : ${endpoint}`);
  console.log(`Skenario    : ${opts.scratch} Scratch + ${opts.roblox} Roblox + ${opts.construct} Construct = ${people.length} peserta`);
  console.log(`Ramp        : ${opts.ramp} detik (peserta mulai bertahap), panitia list tiap ${opts.listEvery} detik`);
  console.log(`Prefix kode : ${opts.prefix}_*\n`);

  console.log("1/4 Membuat peserta lewat API panitia...");
  for (const [track, count, tag] of plan) {
    if (!count) continue;
    const roster = people.filter(p => p.track === track).map((p, i) => `Peserta ${tag}${i + 1}\t${p.code}`).join("\n");
    await call("admin", "issue", { json: { action: "issue", roster, minutes: opts.minutes, track }, headers: adminHeader });
  }

  console.log("2/4 Menyiapkan berkas uji (kunci jawaban dari server)...");
  const sb3 = [makeSb3(0), makeSb3(1)];
  const solutions = {};
  for (const track of ["roblox", "construct"]) {
    if (!plan.find(p => p[0] === track)[1]) continue;
    const res = await fetch(endpoint, { method: "POST", headers: { ...origin, "Content-Type": "application/json", ...adminHeader }, body: JSON.stringify({ action: "solution", track }) });
    if (!res.ok) throw new Error(`Gagal mengambil kunci ${track}: HTTP ${res.status}`);
    solutions[track] = Buffer.from(await res.arrayBuffer());
    console.log(`    kunci ${track}: ${(solutions[track].length / 1024).toFixed(0)} KB`);
  }

  async function runScratch(p) {
    await call("scratch", "open", { json: { action: "open", code: p.code } });
    let rev = (await call("scratch", "start", { json: { action: "start", code: p.code } })).revision;
    for (let s = 0; s < 2; s++) {
      const saved = await call("scratch", "save", {
        bytes: sb3[s % 2], type: "application/x.scratch.sb3",
        headers: { "x-participant-code": p.code, "x-mission": String(s % 2), "x-revision": String(rev) },
      });
      rev = saved.revision;
      await sleep(200);
    }
    await call("scratch", "finish", { json: { action: "finish", code: p.code, revision: rev } });
  }

  async function runFile(p) {
    const t = p.track;
    const up = (id, bytes, rev) => call(t, id < 0 ? "practice" : "upload", {
      bytes, type: "application/x.arena.file",
      headers: { "x-participant-code": p.code, "x-mission": String(id), ...(rev === undefined ? {} : { "x-revision": String(rev) }) },
    });
    await call(t, "open", { json: { action: "open", code: p.code } });
    const practiceStarter = await call(t, "starter", { json: { action: "starter", code: p.code, id: -1 }, expect: "bytes" });
    await up(-1, practiceStarter);
    let rev = (await call(t, "start", { json: { action: "start", code: p.code } })).revision;
    await call(t, "starter", { json: { action: "starter", code: p.code, id: 0 }, expect: "bytes" });
    for (let s = 0; s < 2; s++) {
      rev = (await up(0, solutions[t], rev)).revision;
      await sleep(200);
    }
    await call(t, "finish", { json: { action: "finish", code: p.code, revision: rev } });
  }

  console.log(`3/4 Menjalankan ${people.length} peserta...`);
  let running = true;
  const adminLoop = (async () => {
    while (running) {
      try { await call("admin", "list", { json: { action: "list" }, headers: adminHeader }); } catch (e) { if (errors.length < 15) errors.push(`panitia list: ${e.message}`); }
      await sleep(opts.listEvery * 1000);
    }
  })();

  const t0 = performance.now();
  await Promise.all(people.map(async (p, i) => {
    await sleep((i / people.length) * opts.ramp * 1000 * Math.random() * 2);
    try {
      await (p.track === "scratch" ? runScratch(p) : runFile(p));
      done[p.track]++;
    } catch (e) {
      failed[p.track]++;
      if (errors.length < 15) errors.push(`${p.code} (${p.track}): ${e.message}`);
    }
  }));
  const total = (performance.now() - t0) / 1000;
  running = false;
  await adminLoop;

  const requests = [...statuses.values()].reduce((a, b) => a + b, 0);
  console.log("\n4/4 Ringkasan");
  console.log("========================================");
  for (const t of ["scratch", "roblox", "construct"]) console.log(`${t.padEnd(10)}: selesai ${done[t]}, gagal ${failed[t]}`);
  console.log(`Total waktu : ${total.toFixed(1)} dtk, ${requests} permintaan (${(requests / total).toFixed(1)} req/dtk)`);
  console.log("Status HTTP :", Object.fromEntries(statuses));
  console.log("\nLatensi (ms):");
  for (const [k, v] of Object.entries(stats).sort(([a], [b]) => a.localeCompare(b))) {
    const s = summarize(v);
    console.log(`  ${k.padEnd(20)} n=${String(s.count).padEnd(4)} avg=${String(s.avg).padEnd(6)} p50=${String(s.p50).padEnd(6)} p95=${String(s.p95).padEnd(6)} max=${s.max}`);
  }
  if (errors.length) {
    console.log("\nContoh error:");
    for (const e of errors) console.log(`  - ${e}`);
  }
  if (Object.values(failed).some(Boolean)) process.exitCode = 1;
}

main().catch(e => { console.error("Uji beban dihentikan:", e); process.exit(1); });
