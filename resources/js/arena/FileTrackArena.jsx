import { useRef, useState } from "react";
import { Bug, Check, Download, Flag, Play, Upload, FileCheck2 } from "lucide-react";
import { Modal, api, pad } from "./widgets";

const MAX_BYTES = 12 * 1024 * 1024;

const guides = {
  c3p: {
    tool: "Construct 3",
    open: "Pilih menu Project ▸ Open ▸ Open local, lalu pilih berkas yang baru diunduh.",
    save: "Setelah bug diperbaiki, simpan sebagai berkas tunggal .c3p (menu Project ▸ Save ▸ Download a copy), lalu unggah di sini.",
    walk: "Ada 10 layout misi (Misi 01 sampai Misi 10), dari mudah ke sulit. Baca tujuan tiap misi di halaman ini.",
    noun: "Layout misi",
    target: "Buka tiap layout \"Misi 01\" sampai \"Misi 10\": periksa event sheet-nya, properti objek, dan perilaku (Behaviors) seperti Car, Solid, Jump-thru, Scroll To, Bullet. Jangan mengganti nama layout, objek, variabel, atau event sheet.",
  },
  rbxl: {
    tool: "Roblox Studio",
    open: "Pilih File ▸ Open from File, lalu pilih berkas peta yang baru diunduh.",
    save: "Setelah bug diperbaiki, simpan dengan Ctrl+S (File ▸ Save to File As, format .rbxl), lalu unggah berkas yang sama di sini.",
    walk: "Jalan dari area Start menyusuri jalan. Ada 10 rumah, dari mudah ke sulit. Baca papan di tiap rumah.",
    noun: "Rumah misi",
    target: "Cari Script di Explorer, perbaiki bug-nya, dan periksa juga Properties objek. Jangan mengganti nama Model rumah, objek, maupun Script.",
  },
};

function fileName(code, id, ext, bundle) {
  return (id < 0 ? "latihan" : bundle ? "peta-lomba" : "misi-" + pad(id + 1)) + "." + ext;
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
  const guide = guides[ext] || guides.c3p;
  const missions = info.missions;
  const bundle = info.bundle === true;
  const [idx, setIdx] = useState(bundle ? 0 : Math.max(0, missions.findIndex(m => !entry.answers[m.id])));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [practice, setPractice] = useState(null);
  const [confirming, setConfirming] = useState(false);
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
        <button type="button" className="secondary" disabled={busy} onClick={() => guarded(() => downloadStarter(entry.code, -1, ext))}><Download size={16} />Unduh berkas latihan</button>
        <UploadButton ext={ext} disabled={busy} onPick={file => pick(-1, file)}>Unggah hasil latihan</UploadButton>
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
            <span className="eyebrow"><Bug />10 RUMAH MISI · {info.label.toUpperCase()}</span>
            <h1>Satu peta, sepuluh misi</h1>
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
            <UploadButton ext={ext} disabled={busy} onPick={file => pick(0, file)}>{last ? "Unggah ulang peta" : "Unggah peta hasil perbaikan"}</UploadButton>
          </div>
          <p className="fileStatus" aria-live="polite">
            {busy ? "Mengunggah dan menilai 10 misi…" : last ? (
              <><FileCheck2 size={16} /> Terunggah pukul {new Date(last.at).toLocaleTimeString("id-ID")}. Hasil benar atau salah tampil setelah lomba selesai.</>
            ) : "Belum ada peta yang diunggah."}
          </p>
          {missing.length > 0 && <p className="notice">{guide.noun} {missing.map(i => pad(i + 1)).join(", ")} tidak ditemukan di berkasmu. Jangan hapus atau ganti nama bagian misi.</p>}
        </div>
        <div className="missionList">
          {missions.map((m, i) => (
            <div className="brief" key={m.id}>
              <Flag />
              <div>
                <b>Misi {pad(i + 1)} · {m.title} <span className="titleSub">({m.level})</span></b>
                <p className="briefPrimary" lang="id">{m.goal}</p>
                <p className="briefSub" lang="en"><span className="briefBadge">English</span>{m.goalEn}</p>
              </div>
            </div>
          ))}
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
          <ol className="fileSteps">
            <li><b>Unduh</b> {bundle ? "satu berkas lomba berisi 10 misi" : "berkas awal tiap misi"} dari halaman ini.</li>
            <li><b>Buka</b> berkasnya di {guide.tool}. {guide.open}</li>
            <li><b>Perbaiki bug</b> sampai sesuai target misi. {guide.target}</li>
            <li><b>Unggah</b> hasilnya di sini. {guide.save}</li>
          </ol>
          <p className="muted">Hanya berkas yang kamu unggah yang dinilai. Kamu boleh mengunggah ulang; yang terakhir sebelum waktu habis dihitung. Hasil benar atau salah baru tampil setelah lomba selesai.</p>
          {practiceBlock}
          <div className="prepare-action">
            <p>Pastikan {guide.tool} sudah terbuka di komputermu. Timer {entry.limitMinutes} menit mulai saat kamu menekan tombol di bawah.</p>
            <div className="actions">
              <button type="button" className="primary" disabled={busy} onClick={begin}><Play />{busy ? "Memulai…" : "Mulai timer dan kerjakan"}</button>
            </div>
          </div>
        </div>
        {error && <p className="error" role="alert">{error}</p>}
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
