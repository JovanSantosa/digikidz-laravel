/*
 Penilai soal skenario Scratch (misi 6-10). Dipanggil dari PHP: `node vm-judge.cjs <id misi>`,
 project.json dibaca dari stdin, hasilnya satu baris JSON di stdout: {"ok":true|false,"note":"..."}.
 Proyek dijalankan dengan mesin Scratch resmi (scratch-vm) tanpa layar, memakai jam virtual
 supaya "tunggu 1 detik" selesai seketika dan hasilnya selalu sama.
*/
"use strict";
const out = line => process.stdout.write(JSON.stringify(line) + "\n");
console.log = console.warn = console.error = console.info = () => {};

const ORIGIN = 1_700_000_000_000;
let virtual = ORIGIN;
Date.now = () => virtual;
try { performance.now = () => virtual - ORIGIN; } catch (e) { /* abaikan */ }
let seed = 20240607;
Math.random = () => { seed = (seed + 0x6D2B79F5) | 0; let t = Math.imul(seed ^ (seed >>> 15), 1 | seed); t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t; return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };

const VM = require("scratch-vm");
const STEP = 33;

class Fail extends Error {}
const must = (cond, note) => { if (!cond) throw new Fail(note); };
const norm = s => String(s ?? "").trim().toLowerCase();

/** PHP mengubah objek kosong {} menjadi [] saat dikirim ulang; kembalikan seperti semula. */
function restoreObjects(project) {
 const objectify = v => (Array.isArray(v) && v.length === 0 ? {} : v);
 for (const t of project.targets || []) {
  for (const key of ["variables", "lists", "broadcasts", "blocks", "comments"]) t[key] = objectify(t[key] ?? {});
  for (const block of Object.values(t.blocks)) {
   if (block && typeof block === "object" && !Array.isArray(block)) { block.inputs = objectify(block.inputs ?? {}); block.fields = objectify(block.fields ?? {}); }
  }
 }
 return project;
}

async function boot(project) {
 const vm = new VM();
 await vm.loadProject(JSON.stringify(project));
 // satu putaran skrip per langkah, seperti satu frame di Scratch asli

 vm.runtime.currentStepTime = STEP;
 let passes = 0;
 vm.runtime.sequencer.timer = { start() { passes = 0; }, timeElapsed() { return passes++ === 0 ? 0 : Infinity; } };
 const sprite = vm.runtime.targets.find(t => !t.isStage);
 must(sprite, "Proyek tidak punya sprite.");
 Object.getPrototypeOf(sprite).isTouchingSprite = function (name) {
  if (!this.visible) return false;
  const first = this.runtime.getSpriteTargetByName(String(name));
  if (!first) return false;
  const side = t => 48 * t.size / 100;
  return first.sprite.clones.some(c => c !== this && c.visible
   && Math.abs(c.x - this.x) < (side(c) + side(this)) / 2
   && Math.abs(c.y - this.y) < (side(c) + side(this)) / 2);
 };
 const world = {
  vm,
  stage: vm.runtime.getTargetForStage(),
  sprite: name => {
   const t = vm.runtime.targets.find(x => !x.isStage && x.isOriginal && norm(x.sprite.name) === norm(name));
   must(t, `Sprite "${name}" tidak ditemukan. Jangan hapus atau ganti nama sprite.`);
   return t;
  },
  variable: name => {
   for (const t of [world.stage, ...vm.runtime.targets]) {
    const found = Object.values(t.variables).find(v => norm(v.name) === norm(name));
    if (found) return found;
   }
   throw new Fail(`Variabel "${name}" tidak ditemukan.`);
  },
  flag() { vm.greenFlag(); },
  step() { virtual += STEP; vm.runtime._step(); },
  until(test, seconds) { const n = Math.ceil(seconds * 1000 / STEP); for (let i = 0; i < n; i++) { world.step(); if (test()) return true; } return false; },
  run(seconds, each) { const n = Math.ceil(seconds * 1000 / STEP); for (let i = 0; i < n; i++) { world.step(); if (each) each(i); } },
  click(name) { vm.runtime.startHats("event_whenthisspriteclicked", null, world.sprite(name)); },
  put(name, x, y) { world.sprite(name).setXY(x, y); },
  at(name, other) { const o = world.sprite(other); world.sprite(name).setXY(o.x, o.y); },
  costume: t => t.getCostumes()[t.currentCostume]?.name,
  value: name => Number(world.variable(name).value),
  press(key) { vm.postIOData("keyboard", { key, isDown: true }); world.run(0.1); vm.postIOData("keyboard", { key, isDown: false }); world.run(0.1); },
 };
 return world;
}

function hasBlock(project, ...opcodes) {
 const seen = new Set();
 for (const t of project.targets || []) for (const b of Object.values(t.blocks || {})) if (b && b.opcode) seen.add(b.opcode);
 return opcodes.every(o => seen.has(o));
}

const scenarios = {
 // Latihan 3: Ganti Kostum
 latihanKostum: async project => {
  const w = await boot(project);
  w.flag(); w.run(0.3);
  const kirby = w.sprite("Kirby");
  must(norm(w.costume(kirby)) === "kirby", "Kirby harus memulai dengan kostum Kirby.");
  const expected = ["sword kirby", "hammer kirby", "kirby"];
  for (const name of expected) {
   w.press(" ");
   must(norm(w.costume(kirby)) === name, "Setiap kali spasi ditekan, kostum harus berganti ke kostum berikutnya.");
  }
  return "ok";
 },
 // Misi 6: Mengumpulkan Koin
 5: async project => {
  const w = await boot(project);
  w.flag(); w.run(0.5);
  const coin = w.sprite("Koin"), seen = [], positions = [];
  const original = coin.setVisible.bind(coin);
  coin.setVisible = v => { seen.push(Boolean(v)); original(v); };
  for (let i = 0; i < 4; i++) {
   const before = w.value("skor");
   seen.length = 0;
   w.at("Karakter", "Koin");
   w.until(() => w.value("skor") !== before, 1);
   w.put("Karakter", 900, 900); w.run(0.3);
   must(w.value("skor") - before === 10, "Skor harus bertambah 10 setiap karakter menyentuh koin.");
   must(seen.includes(false), "Koin harus menghilang saat disentuh.");
   must(coin.visible, "Koin harus muncul kembali setelah menghilang.");
   positions.push(Math.round(coin.x) + "," + Math.round(coin.y));
  }
  must(new Set(positions).size >= 2, "Koin harus muncul kembali di posisi acak.");
  return "ok";
 },
 // Misi 7: Hitung Mundur
 6: async project => {
  const w = await boot(project);
  w.flag(); w.run(0.3);
  const start = w.value("waktu");
  must(start > 0, "Waktu harus mulai dari angka lebih dari 0 saat game dimulai.");
  must(start <= 120, "Waktu awal terlalu besar.");
  let lowest = w.value("waktu");
  w.run(start + 8, () => { const v = w.value("waktu"); lowest = Math.min(lowest, v); });
  must(lowest >= 0, "Waktu tidak boleh kurang dari 0.");
  must(w.value("waktu") === 0, "Waktu harus berhenti di 0.");
  const v = await boot(project);
  v.flag(); v.run(0.3);
  const first = v.value("waktu");
  v.run(3); const later = v.value("waktu");
  must(first - later === 3, "Waktu harus berkurang 1 setiap detik.");
  return "ok";
 },
 // Misi 8: Ekspresi Karakter
 7: async project => {
  const w = await boot(project);
  w.flag(); w.run(0.3);
  const kirby = w.sprite("Kirby");
  const normal = norm(w.costume(kirby));
  must(normal === "kirby", "Kirby harus memulai permainan dengan kostum Kirby biasa.");
  w.at("Kirby", "Pedang"); w.run(0.4);
  must(norm(w.costume(kirby)) === "sword kirby", "Saat Kirby memakan pedang, kostum harus menjadi Sword Kirby.");
  w.put("Kirby", 900, 900); w.run(0.2);
  w.at("Kirby", "Palu"); w.run(0.4);
  must(norm(w.costume(kirby)) === "hammer kirby", "Saat Kirby memakan palu, kostum harus menjadi Hammer Kirby.");
  return "ok";
 },
 // Misi 9: Berganti Latar
 8: async project => {
  const name = w => String(w.costume(w.stage) || "").trim().toUpperCase();
  const starter = async () => {
   const w = await boot(project);
   w.flag(); w.run(0.5);
   return w;
  };
  let w = await starter();
  must(name(w) === "START", "Saat game dibuka, latar harus START.");
  w.run(2);
  must(name(w) === "START", "Latar harus tetap START sampai game dimulai.");
  w.click("Tombol Mulai"); w.run(0.5);
  must(name(w) === "ARENA", "Saat game dimulai, latar harus ARENA.");
  w.run(40);
  must(name(w) === "GAME OVER", "Saat waktu habis, latar harus GAME OVER.");
  w = await starter();
  w.click("Tombol Mulai"); w.run(1.5);
  must(name(w) === "ARENA", "Saat game dimulai, latar harus ARENA.");
  for (let i = 1; i <= 5; i++) {
   w.at("Karakter", "Koin");
   must(w.until(() => w.value("skor") === i, 1), "Skor harus bertambah 1 setiap koin dikumpulkan.");
   w.put("Karakter", 900, 900); w.run(0.3);
  }
  w.run(1.5);
  must(name(w) === "GAME WIN", "Saat skor mencapai 5, latar harus GAME WIN.");
  return "ok";
 },
 // Misi 10: Naik Level (pintu terbuka)
 9: async project => {
  const w = await boot(project);
  w.flag(); w.run(0.5);
  const door = w.sprite("Pintu"), guard = w.sprite("Penjaga");
  must(norm(w.costume(door)) === "tertutup", "Pintu harus tertutup saat game dimulai.");
  must(guard.visible, "Penjaga harus terlihat saat game dimulai.");
  for (let i = 1; i <= 5; i++) {
   w.at("Karakter", "Berlian");
   w.until(() => w.value("berlian") === i, 1);
   w.put("Karakter", 900, 900); w.run(0.3);
   must(w.value("berlian") === i, "Setiap berlian yang disentuh harus menambah hitungan berlian 1.");
   if (i < 5) {
    must(norm(w.costume(door)) === "tertutup" && guard.visible, "Pintu belum boleh terbuka sebelum 5 berlian terkumpul.");
   }
  }
  w.run(1);
  must(norm(w.costume(door)) === "terbuka", "Setelah 5 berlian terkumpul, pintu harus terbuka (kostum Terbuka).");
  must(!guard.visible, "Setelah 5 berlian terkumpul, penjaga harus menghilang.");
  return "ok";
 },
};

(async () => {
 const arg = String(process.argv[2]);
 const run = scenarios[/^\d+$/.test(arg) ? Number(arg) : arg];
 if (!run) { out({ ok: false, note: "Misi ini tidak memakai penilai skenario." }); return; }
 let raw = "";
 for await (const chunk of process.stdin) raw += chunk;
 const timer = setTimeout(() => { out({ ok: false, note: "Penilaian terlalu lama." }); process.exit(0); }, 20000);
 try {
  await run(restoreObjects(JSON.parse(raw)));
  out({ ok: true });
 } catch (e) {
  out({ ok: false, note: e instanceof Fail ? e.message : "Proyek tidak bisa dijalankan: " + (e && e.message) });
 }
 clearTimeout(timer);
 process.exit(0);
})();
