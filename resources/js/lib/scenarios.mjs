/*
 Soal Scratch berbasis skenario (misi 6-10). Proyek awal dibangun dari definisi ini, dan
 penilai server (app/Services/Arena/Vm/judge.cjs) menjalankannya dengan mesin Scratch resmi.
*/
let seq = 0;
const uid = () => "s" + (++seq);
const num = (n, type = 4) => [1, [type, String(n)]];

export const scenarioIds = [5, 6, 7, 8, 9];
export const scenarioKey = m => m?.scenario ?? m?.id;
export const isScenario = m => scenarioIds.includes(m?.id) || typeof m?.scenario === "string";

/** Kumpulan pembuat blok. Tiap fungsi mengembalikan deskripsi; compileScript() menyusunnya jadi blok Scratch. */
export const b = {
 flag: () => ({ op: "event_whenflagclicked", top: true }),
 key: name => ({ op: "event_whenkeypressed", top: true, fields: { KEY_OPTION: [name, null] } }),
 moveX: n => ({ op: "motion_changexby", inputs: { DX: num(n) } }),
 moveY: n => ({ op: "motion_changeyby", inputs: { DY: num(n) } }),
 clicked: () => ({ op: "event_whenthisspriteclicked", top: true }),
 received: name => ({ op: "event_whenbroadcastreceived", top: true, fields: { BROADCAST_OPTION: [name, "msg:" + name] } }),
 broadcast: name => ({ op: "event_broadcast", inputs: { BROADCAST_INPUT: [1, [11, name, "msg:" + name]] } }),
 set: (variable, n) => ({ op: "data_setvariableto", inputs: { VALUE: num(n, 10) }, fields: { VARIABLE: [variable, "var:" + variable] } }),
 change: (variable, n) => ({ op: "data_changevariableby", inputs: { VALUE: num(n) }, fields: { VARIABLE: [variable, "var:" + variable] } }),
 wait: n => ({ op: "control_wait", inputs: { DURATION: num(n, 5) } }),
 forever: body => ({ op: "control_forever", sub: body }),
 repeat: (n, body) => ({ op: "control_repeat", inputs: { TIMES: num(n, 6) }, sub: body }),
 repeatUntil: (cond, body) => ({ op: "control_repeat_until", cond, sub: body }),
 if: (cond, body) => ({ op: "control_if", cond, sub: body }),
 hide: () => ({ op: "looks_hide" }),
 show: () => ({ op: "looks_show" }),
 goXY: (x, y) => ({ op: "motion_gotoxy", inputs: { X: num(x), Y: num(y) } }),
 goRandom: () => ({ op: "motion_goto", inputs: { TO: [1, "menu:_random_"] }, menu: { id: "menu:_random_", op: "motion_goto_menu", fields: { TO: ["_random_", null] } } }),
 nextCostume: () => ({ op: "looks_nextcostume" }),
 costume: name => ({ op: "looks_switchcostumeto", inputs: { COSTUME: [1, "menu:" + name] }, menu: { id: "menu:" + name, op: "looks_costume", fields: { COSTUME: [name, null] } } }),
 backdrop: name => ({ op: "looks_switchbackdropto", inputs: { BACKDROP: [1, "menu:" + name] }, menu: { id: "menu:" + name, op: "looks_backdrops", fields: { BACKDROP: [name, null] } } }),
 // kondisi
 touching: sprite => ({ op: "sensing_touchingobject", inputs: { TOUCHINGOBJECTMENU: [1, "menu:t:" + sprite] }, menu: { id: "menu:t:" + sprite, op: "sensing_touchingobjectmenu", fields: { TOUCHINGOBJECTMENU: [sprite, null] } } }),
 eq: (variable, n) => compare("operator_equals", variable, n),
 gt: (variable, n) => compare("operator_gt", variable, n),
 lt: (variable, n) => compare("operator_lt", variable, n),
 or: (l, r) => ({ op: "operator_or", operands: { OPERAND1: l, OPERAND2: r } }),
};
function compare(op, variable, n) {
 return { op, operands: { OPERAND1: { op: "data_variable", fields: { VARIABLE: [variable, "var:" + variable] } }, OPERAND2: { literal: String(n) } } };
}

/** Menyusun satu skrip (daftar balok) menjadi blok Scratch. */
export function compileScript(list, blocks, y) {
 function node(desc, parent, topLevel) {
  const id = uid();
  const block = { opcode: desc.op, next: null, parent, inputs: { ...(desc.inputs || {}) }, fields: { ...(desc.fields || {}) }, shadow: false, topLevel: Boolean(topLevel) };
  if (topLevel) { block.x = 36; block.y = y; }
  blocks[id] = block;
  if (desc.menu) {
   const menuId = desc.menu.id + ":" + id;
   blocks[menuId] = { opcode: desc.menu.op, next: null, parent: id, inputs: {}, fields: desc.menu.fields, shadow: true, topLevel: false };
   const key = Object.keys(block.inputs).find(k => block.inputs[k][1] === desc.menu.id);
   block.inputs[key] = [1, menuId];
  }
  if (desc.cond) block.inputs.CONDITION = [2, condition(desc.cond, id)];
  if (desc.sub) block.inputs.SUBSTACK = [2, chain(desc.sub, id)];
  return id;
 }
 function condition(c, parent) {
  const id = uid();
  const block = { opcode: c.op, next: null, parent, inputs: { ...(c.inputs || {}) }, fields: { ...(c.fields || {}) }, shadow: false, topLevel: false };
  blocks[id] = block;
  if (c.menu) {
   const menuId = c.menu.id + ":" + id;
   blocks[menuId] = { opcode: c.menu.op, next: null, parent: id, inputs: {}, fields: c.menu.fields, shadow: true, topLevel: false };
   const key = Object.keys(block.inputs).find(k => block.inputs[k][1] === c.menu.id);
   block.inputs[key] = [1, menuId];
  }
  for (const [key, operand] of Object.entries(c.operands || {})) {
   if (operand.literal !== undefined) block.inputs[key] = [1, [10, operand.literal]];
   else if (operand.op === "data_variable") { const v = condition(operand, id); block.inputs[key] = [3, v, [10, ""]]; }
   else { const v = condition(operand, id); block.inputs[key] = [2, v]; }
  }
  return id;
 }
 function chain(items, parent) {
  let first = null, previous = null;
  for (const item of items) {
   const id = node(item, previous || parent, false);
   if (previous) { blocks[previous].next = id; blocks[id].parent = previous; } else first = id;
   previous = id;
  }
  return first;
 }
 const [head, ...rest] = list;
 const root = node(head, null, true);
 const firstId = rest.length ? chain(rest, root) : null;
 blocks[root].next = firstId;
 if (firstId) blocks[firstId].parent = root;
 return root;
}

/** Skrip gerak dengan panah, agar pemain bisa menggerakkan karakter. */
const arrows = () => [
 [b.key("right arrow"), b.moveX(15)], [b.key("left arrow"), b.moveX(-15)],
 [b.key("up arrow"), b.moveY(15)], [b.key("down arrow"), b.moveY(-15)],
];

const ASSET = {
 kirby: "scenario/kirby.svg", sword: "scenario/sword-kirby.svg", hammer: "scenario/hammer-kirby.svg",
 pedang: "scenario/pedang.svg", palu: "scenario/palu.svg", tombol: "scenario/tombol.svg",
 start: "scenario/start.svg", arena: "scenario/arena.svg", over: "scenario/gameover.svg", win: "scenario/gamewin.svg",
 pintuTutup: "scenario/pintu-tertutup.svg", pintuBuka: "scenario/pintu-terbuka.svg", penjaga: "scenario/penjaga.svg",
 koin: "coin-sprite.png", berlian: "gem-sprite.png",
};
const kirby = [{ name: "Kirby", file: ASSET.kirby }];
const backdrops = [
 { name: "START", file: ASSET.start }, { name: "ARENA", file: ASSET.arena },
 { name: "GAME OVER", file: ASSET.over }, { name: "GAME WIN", file: ASSET.win },
];
const defaultBackdrop = [{ name: "Arena", file: "backdrop.svg" }];

/**
 Definisi tiap misi. `build(fixed)` mengembalikan daftar sprite; fixed=true memberi kunci jawaban.
*/
export const scenarios = {
 5: {
  variables: ["skor"],
  stage: defaultBackdrop,
  build: fixed => [
   { name: "Karakter", costumes: kirby, x: 0, y: -100, size: 100, scripts: arrows() },
   { name: "Koin", costumes: [{ name: "Koin", file: ASSET.koin }], x: 90, y: 60, size: 60, scripts: [
    [b.flag(), b.set("skor", 0), b.show(), b.forever([
     b.if(b.touching("Karakter"), [b.change("skor", fixed ? 10 : 1), b.hide(), fixed ? b.goRandom() : b.goXY(90, 60), b.show()]),
    ])],
   ] },
  ],
 },
 // Latihan 3: Ganti Kostum (soal latihan, bukan misi lomba)
 latihanKostum: {
  variables: [],
  stage: defaultBackdrop,
  build: fixed => [
   { name: "Kirby", costumes: [
    { name: "Kirby", file: ASSET.kirby }, { name: "Sword Kirby", file: ASSET.sword }, { name: "Hammer Kirby", file: ASSET.hammer },
   ], x: 0, y: -100, size: 100, scripts: [
    [b.flag(), b.costume("Kirby")],
    [b.key("space"), fixed ? b.nextCostume() : b.costume("Kirby")],
    ...arrows(),
   ] },
  ],
 },
 6: {
  variables: ["waktu"],
  stage: defaultBackdrop,
  build: fixed => [
   { name: "Timer", costumes: [{ name: "Timer", file: ASSET.tombol }], x: 150, y: 140, size: 60, scripts: [
    fixed
     ? [b.flag(), b.set("waktu", 10), b.repeat(10, [b.wait(1), b.change("waktu", -1)])]
     : [b.flag(), b.set("waktu", 10), b.forever([b.wait(1), b.change("waktu", -1)])],
   ] },
  ],
 },
 7: {
  variables: [],
  stage: defaultBackdrop,
  build: fixed => [
   { name: "Kirby", costumes: [
    { name: "Kirby", file: ASSET.kirby }, { name: "Sword Kirby", file: ASSET.sword }, { name: "Hammer Kirby", file: ASSET.hammer },
   ], x: 0, y: -100, size: 100, scripts: [
    [b.flag(), b.costume("Kirby"), ...(fixed ? [b.forever([
     b.if(b.touching("Pedang"), [b.costume("Sword Kirby")]),
     b.if(b.touching("Palu"), [b.costume("Hammer Kirby")]),
    ])] : [])],
    ...arrows(),
   ] },
   { name: "Pedang", costumes: [{ name: "Pedang", file: ASSET.pedang }], x: -140, y: 20, size: 100, scripts: [] },
   { name: "Palu", costumes: [{ name: "Palu", file: ASSET.palu }], x: 140, y: 20, size: 100, scripts: [] },
  ],
 },
 8: {
  variables: ["skor", "waktu"],
  stage: backdrops,
  stageScripts: fixed => [
   [b.flag(), b.backdrop(fixed ? "START" : "ARENA")],
   [b.received("mulai"), b.backdrop(fixed ? "ARENA" : "START"), b.set("waktu", 10), b.set("skor", 0),
    b.repeatUntil(b.or(b.eq("waktu", 0), b.eq("skor", 5)), [b.wait(1), b.change("waktu", -1)]),
    b.if(b.eq("skor", 5), [b.backdrop(fixed ? "GAME WIN" : "GAME OVER")]),
    b.if(b.lt("skor", 5), [b.backdrop(fixed ? "GAME OVER" : "GAME WIN")]),
   ],
  ],
  build: () => [
   { name: "Tombol Mulai", costumes: [{ name: "Mulai", file: ASSET.tombol }], x: 0, y: -60, size: 100, scripts: [
    [b.flag(), b.show()],
    [b.clicked(), b.broadcast("mulai"), b.hide()],
   ] },
   { name: "Karakter", costumes: kirby, x: 0, y: -130, size: 70, scripts: arrows() },
   { name: "Koin", costumes: [{ name: "Koin", file: ASSET.koin }], x: 100, y: 60, size: 60, scripts: [
    [b.flag(), b.show(), b.forever([
     b.if(b.touching("Karakter"), [b.change("skor", 1), b.hide(), b.goRandom(), b.show()]),
    ])],
   ] },
  ],
 },
 9: {
  variables: ["berlian"],
  stage: defaultBackdrop,
  build: fixed => [
   { name: "Karakter", costumes: kirby, x: 0, y: -110, size: 100, scripts: arrows() },
   { name: "Berlian", costumes: [{ name: "Berlian", file: ASSET.berlian }], x: 90, y: 20, size: 60, scripts: [
    [b.flag(), b.set("berlian", 0), b.forever([
     b.if(b.touching("Karakter"), [b.change("berlian", 1), b.goRandom()]),
     ...(fixed ? [b.if(b.eq("berlian", 5), [b.broadcast("buka pintu")])] : []),
    ])],
   ] },
   { name: "Pintu", costumes: [{ name: "Tertutup", file: ASSET.pintuTutup }, { name: "Terbuka", file: ASSET.pintuBuka }], x: 190, y: 110, size: 100, scripts: [
    [b.flag(), b.costume("Tertutup")],
    ...(fixed ? [[b.received("buka pintu"), b.costume("Terbuka")]] : []),
   ] },
   { name: "Penjaga", costumes: [{ name: "Penjaga", file: ASSET.penjaga }], x: 120, y: 110, size: 100, scripts: [
    [b.flag(), b.show()],
    ...(fixed ? [[b.received("buka pintu"), b.hide()]] : []),
   ] },
  ],
 },
};

const CENTER = {
 "scenario/kirby.svg": [30, 30], "scenario/sword-kirby.svg": [32, 30], "scenario/hammer-kirby.svg": [33, 30],
 "scenario/pedang.svg": [20, 20], "scenario/pintu-tertutup.svg": [35, 45], "scenario/pintu-terbuka.svg": [35, 45], "scenario/penjaga.svg": [25, 35], "scenario/palu.svg": [20, 20], "scenario/tombol.svg": [55, 22],
 "coin-sprite.png": [38, 39], "gem-sprite.png": [38, 39],
};
const center = file => CENTER[file] || [240, 180];

/**
 Menyusun project.json Scratch untuk satu misi skenario.
 `asset(file)` mengembalikan {assetId, ext} untuk berkas gambar; dipakai browser (zip) dan uji di Node.
*/
export function scenarioProject(id, fixed, asset) {
 seq = 0;
 const def = scenarios[id];
 const costume = c => {
  const { assetId, ext } = asset(c.file), [cx, cy] = center(c.file);
  return { assetId, name: c.name, md5ext: assetId + "." + ext, dataFormat: ext, bitmapResolution: 1, rotationCenterX: cx, rotationCenterY: cy };
 };
 const broadcasts = {};
 const scan = blocks => {
  for (const block of Object.values(blocks)) {
   const message = block.fields?.BROADCAST_OPTION?.[0] ?? block.inputs?.BROADCAST_INPUT?.[1]?.[1];
   if (typeof message === "string") broadcasts["msg:" + message] = message;
  }
 };
 const variables = Object.fromEntries(def.variables.map(name => ["var:" + name, [name, 0]]));
 const stageBlocks = {};
 (def.stageScripts ? def.stageScripts(fixed) : []).forEach((list, i) => compileScript(list, stageBlocks, 36 + i * 260));
 scan(stageBlocks);
 const base = { variables: {}, lists: {}, broadcasts: {}, blocks: {}, comments: {}, currentCostume: 0, sounds: [], volume: 100 };
 const targets = [{ ...base, isStage: true, name: "Stage", variables, broadcasts, blocks: stageBlocks, costumes: def.stage.map(costume), layerOrder: 0, tempo: 60, videoTransparency: 50, videoState: "on", textToSpeechLanguage: null }];
 def.build(fixed).forEach((sprite, index) => {
  const blocks = {};
  sprite.scripts.forEach((list, i) => compileScript(list, blocks, 36 + i * 260));
  scan(blocks);
  targets.push({ ...base, isStage: false, name: sprite.name, blocks, costumes: sprite.costumes.map(costume), layerOrder: index + 1, visible: true, x: sprite.x, y: sprite.y, size: sprite.size, direction: 90, draggable: false, rotationStyle: "all around" });
 });
 targets[0].broadcasts = broadcasts;
 const monitors = def.variables.map((name, index) => ({
  id: "var:" + name, mode: "default", opcode: "data_variable", params: { VARIABLE: name }, spriteName: null, value: 0,
  width: 0, height: 0, x: 8, y: 8 + index * 28, visible: true, sliderMin: 0, sliderMax: 100, isDiscrete: true,
 }));
 return { targets, monitors, extensions: [], meta: { semver: "3.0.0", vm: "0.2.0", agent: "DIGIKIDZ Debug Arena" } };
}
