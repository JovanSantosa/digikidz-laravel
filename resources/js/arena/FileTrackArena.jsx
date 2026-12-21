import { useRef, useState } from "react";
import { Bug, Check, Download, ExternalLink, Flag, Play, Upload, FileCheck2 } from "lucide-react";
import { Modal, api, pad } from "./widgets";
import { SpotlightTour } from "./PrepareTour";

const MAX_BYTES = 12 * 1024 * 1024;

const guides = {
  c3p: {
    tool: "Construct 3",
    open: "Pilih menu Project ▸ Open ▸ Open local, lalu pilih berkas yang baru diunduh.",
    save: "Setelah bug diperbaiki, simpan sebagai berkas tunggal .c3p (menu Project ▸ Save ▸ Download a copy), lalu unggah di sini.",
    walk: "Ada 10 layout misi (Misi 01 sampai Misi 10). Soal tiap misi tertulis di dalam Construct 3: lihat teks \"SOAL MISI\" tepat di bawah bingkai layout (zoom out atau scroll ke bawah) dan komentar pertama di event sheet-nya.",
    noun: "Layout misi",
    target: "Buka tiap layout \"Misi 01\" sampai \"Misi 10\" (Misi 09 punya empat layout: start, game, menang, dan kalah): periksa event sheet-nya, properti objek (misalnya Collisions), animasi, dan perilaku (Behaviors) seperti Platform, Solid, Jump-thru, Scroll To, Car, Bullet. Jangan mengganti nama layout, objek, variabel, atau event sheet.",
  },
  rbxl: {
    tool: "Roblox Studio",
    open: "Pilih File ▸ Open from File, lalu pilih berkas peta yang baru diunduh.",
    save: "Setelah bug diperbaiki, simpan dengan Ctrl+S (File ▸ Save to File As, format .rbxl), lalu unggah berkas yang sama di sini.",
    walk: "Jalan dari area Start menyusuri jalan. Ada 10 rumah misi. Soal tiap misi tertulis di papan besar di depan rumahnya (Indonesia dan Inggris), jadi bacalah langsung di dalam Roblox Studio.",
    noun: "Rumah misi",
    target: "Cari Script di Explorer, perbaiki bug-nya, dan periksa juga Properties objek. Jangan mengganti nama Model rumah, objek, maupun Script.",
  },
};

const tours = {
  c3p: [
    {
      target: '[data-tour="ft-steps"]',
      titleId: "1. Alurnya Empat Langkah",
      titleEn: "1. Four Simple Steps",
      bodyId: "Kamu akan mengunduh satu berkas Construct, membukanya di editor Construct 3, memperbaiki bug-nya, lalu mengunggah hasilnya ke sini. Cukup satu berkas untuk 10 misi.",
      bodyEn: "You download one Construct file, open it in the Construct 3 editor, fix the bugs, then upload the result here. One file covers all 10 missions.",
    },
    {
      target: '[data-tour="ft-practice-download"]',
      titleId: "2. Unduh Berkas Latihan",
      titleEn: "2. Download the Practice File",
      bodyId: "Mulai dari latihan (tanpa timer). Klik Unduh berkas latihan. Berkasnya berekstensi .c3p dan akan tersimpan di folder Downloads. Saat lomba, kamu akan mengunduh peta lomba dengan cara yang sama.",
      bodyEn: "Start with practice (no timer). Click Download practice file. It is a .c3p file saved in your Downloads folder. In the competition you download the contest map the same way.",
    },
    {
      target: '[data-tour="ft-editor"]',
      titleId: "3. Buka Editor Construct 3",
      titleEn: "3. Open the Construct 3 Editor",
      bodyId: "Klik Buka editor Construct 3 (tab baru, versi gratis cukup). Lalu pilih menu Project > Open > Open local dan pilih berkas .c3p yang tadi diunduh. Kalau muncul pesan batas edisi gratis, abaikan saja.",
      bodyEn: "Click Open Construct 3 editor (new tab, the free edition is enough). Then choose Project > Open > Open local and pick the .c3p file you downloaded. If a free-edition limit notice appears, you can ignore it.",
    },
    {
      target: '[data-tour="ft-steps"]',
      titleId: "4. Baca Soal & Cari Bug",
      titleEn: "4. Read the Task & Find the Bug",
      bodyId: "Soal tertulis DI DALAM Construct: buka layout (misalnya Misi 01) lalu zoom out atau geser ke atas bingkai layout, di sana ada teks SOAL MISI. Soal juga ada sebagai komentar pertama di event sheet. Cari bug di event sheet dan di properti atau perilaku (Behaviors) objek, lalu perbaiki. Jangan mengganti nama layout, objek, atau variabel.",
      bodyEn: "The task is written INSIDE Construct: open a layout (e.g. Misi 01) and zoom out or scroll above the layout frame to read the TASK text. It is also the first comment in the event sheet. Find the bug in the event sheet or in object properties and behaviors, then fix it. Do not rename layouts, objects or variables.",
    },
    {
      target: '[data-tour="ft-practice-upload"]',
      titleId: "5. Simpan & Unggah",
      titleEn: "5. Save & Upload",
      bodyId: "Setelah diperbaiki, simpan lewat Project > Save > Download a copy (format .c3p), lalu klik Unggah hasil latihan dan pilih berkas itu. Latihan langsung dicek dan tidak dihitung. Saat lomba, unggah peta lomba dengan cara yang sama; yang terakhir diunggah yang dinilai.",
      bodyEn: "When fixed, save with Project > Save > Download a copy (.c3p), then click Upload practice result and choose that file. Practice is checked instantly and does not count. In the competition you upload the contest map the same way; the last upload is graded.",
    },
    {
      target: '[data-tour="ft-start"]',
      titleId: "6. Mulai Timer & Kerjakan",
      titleEn: "6. Start the Timer & Begin",
      bodyId: "Tutorial selesai! Setelah latihanmu lancar dan Construct 3 siap, tekan Mulai timer dan kerjakan. Hitung mundur berjalan terus walau halaman ditutup.",
      bodyEn: "Tutorial complete! Once practice goes well and Construct 3 is ready, press Start timer and begin. The countdown keeps running even if you close the page.",
    },
  ],
  rbxl: [
    {
      target: '[data-tour="ft-steps"]',
      titleId: "1. Alurnya Empat Langkah",
      titleEn: "1. Four Simple Steps",
      bodyId: "Unduh peta Roblox, buka di Roblox Studio, perbaiki script yang bermasalah di tiap rumah misi, lalu unggah hasilnya ke sini.",
      bodyEn: "Download the Roblox map, open it in Roblox Studio, fix the broken script in each mission house, then upload the result here.",
    },
    {
      target: '[data-tour="ft-practice-download"]',
      titleId: "2. Unduh Berkas Latihan",
      titleEn: "2. Download the Practice File",
      bodyId: "Mulai dari latihan (tanpa timer). Klik Unduh berkas latihan; berkas .rbxl tersimpan di folder Downloads.",
      bodyEn: "Start with practice (no timer). Click Download practice file; the .rbxl file is saved in your Downloads folder.",
    },
    {
      target: '[data-tour="ft-steps"]',
      titleId: "3. Buka, Baca Papan & Perbaiki",
      titleEn: "3. Open, Read the Board & Fix",
      bodyId: "Di Roblox Studio pilih File > Open from File. Baca papan misi, cari Script di Explorer, dan perbaiki bug-nya. Jangan mengganti nama objek atau Script.",
      bodyEn: "In Roblox Studio choose File > Open from File. Read the mission board, find the Script in the Explorer and fix the bug. Do not rename objects or Scripts.",
    },
    {
      target: '[data-tour="ft-practice-upload"]',
      titleId: "4. Simpan & Unggah",
      titleEn: "4. Save & Upload",
      bodyId: "Simpan dengan Ctrl+S (format .rbxl), lalu klik Unggah hasil latihan. Latihan langsung dicek dan tidak dihitung.",
      bodyEn: "Save with Ctrl+S (.rbxl) then click Upload practice result. Practice is checked instantly and does not count.",
    },
    {
      target: '[data-tour="ft-start"]',
      titleId: "5. Mulai Timer & Kerjakan",
      titleEn: "5. Start the Timer & Begin",
      bodyId: "Tutorial selesai! Tekan Mulai timer dan kerjakan saat kamu siap.",
      bodyEn: "Tutorial complete! Press Start timer and begin when you are ready.",
    },
  ],
};

function fileName(code, id, ext, bundle) {
  return (id < 0 ? "latihan" : bundle ? "soal-" + (ext === "rbxl" ? "roblox" : "construct") : "misi-" + pad(id + 1)) + "." + ext;
}

async function downloadStarter(code, id, ext, bundle = false) {
  const response = await fetch("/api/arena", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ action: "starter", code, id }),
  });
  if (!response.ok) {
    let body;
    try { body = await response.json(); } catch {}
    throw Error(body?.error || "Berkas awal gagal diunduh. Coba lagi.");
  }
  const url = URL.createObjectURL(await response.blob());
  const link = document.createElement("a");
  link.href = url;
  link.download = fileName(code, id, ext, bundle);
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 5000);
}

async function uploadFile(code, id, revision, file) {
  const headers = { "Content-Type": "application/x.arena.file", "x-participant-code": code, "x-mission": String(id) };
  if (id >= 0) headers["x-revision"] = String(revision);
  const response = await fetch("/api/arena", { method: "POST", headers, body: await file.arrayBuffer() });
  let body;
  try { body = await response.json(); } catch { throw Error("Server belum bisa dihubungi. Coba lagi."); }
  if (!response.ok) throw Error(body.error || "Unggahan gagal. Coba lagi.");
  return body;
}

function UploadButton({ ext, disabled, onPick, children }) {
  const input = useRef(null);
  return (
    <>
      <input
        ref={input}
        type="file"
        accept={"." + ext}
        hidden
        onChange={e => {
          const file = e.target.files?.[0];
          e.target.value = "";
          if (file) onPick(file);
        }}
      />
      <button type="button" className="primary" disabled={disabled} onClick={() => input.current?.click()}>
        <Upload size={16} />
        {children}
      </button>
    </>
  );
}

export default function FileTrackArena({ entry, clock, onEntry, onFinish, onLeave }) {
  const info = entry.trackInfo;
  const ext = info.extension;
  const practiceSession = entry.mode === "latihan";
  const baseGuide = guides[ext] || guides.c3p;
  const guide = practiceSession
    ? {
        ...baseGuide,
        walk: ext === "c3p"
          ? "Ada 3 layout latihan (Latihan 1 sampai Latihan 3). Soal tertulis di dalam Construct 3: lihat teks \"SOAL LATIHAN\" tepat di bawah bingkai layout (zoom out atau scroll ke bawah)."
          : "Ada 3 rumah latihan. Soal tiap rumah tertulis di papan besar di depannya (Indonesia dan Inggris), jadi bacalah langsung di dalam Roblox Studio.",
        target: ext === "c3p"
          ? "Buka layout \"Latihan 1\" sampai \"Latihan 3\": periksa event sheet dan Behaviors objeknya. Jangan mengganti nama layout, objek, atau variabel."
          : baseGuide.target,
      }
    : baseGuide;
  const editorButton = ext === "c3p" ? <a data-tour="ft-editor" className="secondary" style={{ textDecoration: "none" }} href="https://editor.construct.net" target="_blank" rel="noopener noreferrer"><ExternalLink size={16} />Buka editor Construct 3</a> : null;
  const missions = info.missions;
  const bundle = info.bundle === true;
  const [idx, setIdx] = useState(bundle ? 0 : Math.max(0, missions.findIndex(m => !entry.answers[m.id])));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [practice, setPractice] = useState(null);
  const [confirming, setConfirming] = useState(false);
  const [tutorialDone, setTutorialDone] = useState(false);
  const started = entry.started !== null;
  const mission = missions[idx];
  const uploaded = mission ? entry.answers[mission.id] : null;
  const uploadedCount = bundle ? (entry.answers[0] ? missions.length : 0) : missions.filter(m => entry.answers[m.id]).length;

  async function guarded(task) {
    if (busy) return;
    setBusy(true);
    setError("");
    try {
      await task();
    } catch (e) {
      setError(e.message);
    } finally {
      setBusy(false);
    }
  }

  function pick(id, file) {
    if (!file.name.toLowerCase().endsWith("." + ext)) {
      setError("Pilih berkas berekstensi ." + ext + ".");
      return;
    }
    if (file.size > MAX_BYTES) {
      setError("Ukuran berkas melebihi 12 MB.");
      return;
    }
    guarded(async () => {
      const result = await uploadFile(entry.code, id, entry.revision, file);
      if (id < 0) setPractice(result);
      else onEntry(result);
    });
  }

  function begin() {
    guarded(async () => onEntry(await api("start", { code: entry.code })));
  }

  const practiceBlock = (
    <div className="fileStep">
      <h3>Latihan dulu (tanpa timer)</h3>
      <p className="muted">Coba alurnya sekali sebelum lomba: unduh berkas latihan, perbaiki di {guide.tool}, simpan, lalu unggah. Hasil latihan langsung dicek dan tidak dihitung.</p>
      <div className="actions">
        <button type="button" data-tour="ft-practice-download" className="secondary" disabled={busy} onClick={() => guarded(() => downloadStarter(entry.code, -1, ext))}><Download size={16} />Unduh berkas latihan</button>
        {editorButton}
        <span data-tour="ft-practice-upload" style={{ display: "inline-flex" }}><UploadButton ext={ext} disabled={busy} onPick={file => pick(-1, file)}>Unggah hasil latihan</UploadButton></span>
      </div>
      {practice && (
        <p className={practice.ok ? "success" : "notice"} role="status">
          {practice.ok ? "Benar! Alur kerjamu sudah siap untuk lomba." : practice.note || "Belum tepat. Periksa lagi perbaikanmu lalu unggah ulang."}
        </p>
      )}
    </div>
  );

  if (bundle && started) {
    const last = entry.answers[0];
    const missing = last?.missing || [];
    return (
      <main className="content studio-page">
        <button type="button" className="back" onClick={onLeave}>‹ Kembali ke arena</button>
        <div className="sectionLine editorHead">
          <div>
            <span className="eyebrow"><Bug />{info.missions.length} {practiceSession ? "SOAL LATIHAN" : "RUMAH MISI"} · {info.label.toUpperCase()}</span>
            <h1>{practiceSession ? "Satu berkas, tiga soal latihan" : "Satu peta, sepuluh misi"}</h1>
          </div>
          {clock}
        </div>
        <div className="workPanel fileTrack">
          <ol className="fileSteps">
            <li><b>Unduh</b> peta lomba, lalu buka di {guide.tool}. {guide.open}</li>
            <li><b>Jelajahi</b> misinya. {guide.walk} {guide.target}</li>
            <li><b>Unggah</b> berkas yang sama. {guide.save} Kamu boleh mengunggah berkali-kali; yang terakhir dinilai untuk semua misi.</li>
          </ol>
          <div className="actions">
            <button type="button" className="secondary" disabled={busy} onClick={() => guarded(() => downloadStarter(entry.code, 0, ext, true))}><Download size={16} />Unduh peta lomba</button>
            {editorButton}
            <UploadButton ext={ext} disabled={busy} onPick={file => pick(0, file)}>{last ? "Unggah ulang peta" : "Unggah peta hasil perbaikan"}</UploadButton>
          </div>
          <p className="fileStatus" aria-live="polite">
            {busy ? `Mengunggah dan menilai ${missions.length} misi…` : last ? (
              <><FileCheck2 size={16} /> Terunggah pukul {new Date(last.at).toLocaleTimeString("id-ID")}. Hasil benar atau salah tampil setelah lomba selesai.</>
            ) : "Belum ada peta yang diunggah."}
          </p>
          {missing.length > 0 && <p className="notice">{guide.noun} {missing.map(i => pad(i + 1)).join(", ")} tidak ditemukan di berkasmu. Jangan hapus atau ganti nama bagian misi.</p>}
        </div>
        {error && <p className="error" role="alert">{error}</p>}
        <div className="workBar">
          <div className="workBar-nav">
            <button type="button" className="primary" disabled={busy} onClick={() => setConfirming(true)}><Flag size={16} />Selesai lomba</button>
          </div>
        </div>
        {confirming && (
          <Modal title="Kumpulkan jawaban?" close={() => { if (!busy) setConfirming(false); }}>
            <p>{last ? "Peta terakhirmu akan dinilai." : "Kamu belum mengunggah peta."} Setelah dikumpulkan, timer berhenti dan jawaban terkunci.</p>
            <div className="actions">
              <button type="button" className="primary" disabled={busy} onClick={() => guarded(async () => { await onFinish(); setConfirming(false); })}>Ya, kumpulkan</button>
              <button type="button" className="secondary" disabled={busy} onClick={() => setConfirming(false)}>Kembali</button>
            </div>
          </Modal>
        )}
      </main>
    );
  }

  if (!started) {
    return (
      <main className="content studio-page">
        <button type="button" className="back" onClick={onLeave}>‹ Kembali ke arena</button>
        <div className="sectionLine editorHead">
          <div>
            <span className="eyebrow"><Bug />PERSIAPAN LOMBA · {info.label.toUpperCase()}</span>
            <h1>Siapkan {guide.tool}</h1>
          </div>
        </div>
        <div className="workPanel fileTrack">
          <ol className="fileSteps" data-tour="ft-steps">
            <li><b>Unduh</b> {bundle ? `satu berkas ${practiceSession ? "latihan" : "lomba"} berisi ${missions.length} misi` : "berkas awal tiap misi"} dari halaman ini.</li>
            <li><b>Buka</b> berkasnya di {guide.tool}. {guide.open}</li>
            <li><b>Perbaiki bug</b> sampai sesuai target misi. {guide.target}</li>
            <li><b>Unggah</b> hasilnya di sini. {guide.save}</li>
          </ol>
          <p className="muted">Hanya berkas yang kamu unggah yang dinilai. Kamu boleh mengunggah ulang; yang terakhir sebelum waktu habis dihitung. Hasil benar atau salah baru tampil setelah lomba selesai.</p>
          {practiceBlock}
          <div className="prepare-action" data-tour="ft-start">
            <p>{tutorialDone ? <>Pastikan {guide.tool} sudah terbuka di komputermu. Timer {entry.limitMinutes} menit mulai saat kamu menekan tombol di bawah.</> : "Ikuti panduan cara pengerjaan terlebih dahulu sebelum memulai lomba."}</p>
            <div className="actions">
              <button type="button" className="primary" disabled={busy || !tutorialDone} onClick={begin}><Play />{busy ? "Memulai…" : "Mulai timer dan kerjakan"}</button>
            </div>
          </div>
        </div>
        {error && <p className="error" role="alert">{error}</p>}
        {tours[ext] && <SpotlightTour active={!tutorialDone} steps={tours[ext]} onComplete={() => setTutorialDone(true)} />}
      </main>
    );
  }

  return (
    <main className="content studio-page">
      <button type="button" className="back" onClick={onLeave}>‹ Kembali ke arena</button>
      <div className="sectionLine editorHead">
        <div>
          <span className="eyebrow"><Bug />MISI {pad(idx + 1)} / {missions.length} · {info.label.toUpperCase()}</span>
          <h1>{mission.title}<span className="titleSub" lang="en"> ({mission.titleEn})</span></h1>
        </div>
        {clock}
      </div>
      <div className="missionNav" aria-label="Pilih misi">
        {missions.map((m, i) => (
          <button type="button" key={m.id} aria-label={"Misi " + (i + 1)} aria-pressed={idx === i} disabled={busy} onClick={() => { setIdx(i); setError(""); }}>
            {pad(i + 1)} {entry.answers[m.id] && <Check size={12} />}
          </button>
        ))}
      </div>
      <div className="brief">
        <Flag />
        <div>
          <b>Target misi</b>
          <p className="briefPrimary" lang="id">{mission.goal}</p>
          <p className="briefSub" lang="en"><span className="briefBadge">English</span>{mission.goalEn}</p>
        </div>
      </div>
      <div className="workPanel fileTrack">
        <ol className="fileSteps">
          <li><b>Unduh</b> berkas awal misi ini, lalu buka di {guide.tool}. {guide.open}</li>
          <li><b>Perbaiki bug</b>. {guide.target}</li>
          <li><b>Unggah</b> hasilnya. {guide.save}</li>
        </ol>
        <div className="actions">
          <button type="button" className="secondary" disabled={busy} onClick={() => guarded(() => downloadStarter(entry.code, mission.id, ext))}><Download size={16} />Unduh berkas awal</button>
          <UploadButton ext={ext} disabled={busy} onPick={file => pick(mission.id, file)}>{uploaded ? "Unggah ulang" : "Unggah hasil perbaikan"}</UploadButton>
        </div>
        <p className="fileStatus" aria-live="polite">
          {busy ? "Mengunggah dan menilai…" : uploaded ? (
            <><FileCheck2 size={16} /> Terunggah pukul {new Date(uploaded.at).toLocaleTimeString("id-ID")}. Hasil benar atau salah tampil setelah lomba selesai.</>
          ) : "Belum ada berkas yang diunggah untuk misi ini."}
        </p>
        {uploaded?.note && <p className="notice">{uploaded.note}</p>}
      </div>
      {error && <p className="error" role="alert">{error}</p>}
      <div className="workBar">
        <div className="workBar-nav">
          {idx < missions.length - 1 && <button type="button" className="primary" disabled={busy} onClick={() => setIdx(idx + 1)}>Misi berikutnya</button>}
          <button type="button" className={idx === missions.length - 1 ? "primary" : "finishBtn"} disabled={busy} onClick={() => setConfirming(true)}><Flag size={16} />Selesai lomba</button>
        </div>
      </div>
      {confirming && (
        <Modal title="Kumpulkan jawaban?" close={() => { if (!busy) setConfirming(false); }}>
          <p>{uploadedCount} dari {missions.length} misi sudah diunggah. Setelah dikumpulkan, timer berhenti dan jawaban terkunci.</p>
          <div className="actions">
            <button type="button" className="primary" disabled={busy} onClick={() => guarded(async () => { await onFinish(); setConfirming(false); })}>Ya, kumpulkan</button>
            <button type="button" className="secondary" disabled={busy} onClick={() => setConfirming(false)}>Kembali</button>
          </div>
        </Modal>
      )}
    </main>
  );
}
