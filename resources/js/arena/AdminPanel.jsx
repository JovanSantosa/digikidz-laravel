import { useRef, useState } from "react";
import { KeyRound, Plus, RefreshCw, Download, Copy, Play, X, Flag, Trash2 } from "lucide-react";
import { ScratchStudio } from "./scratch-studio";
import { zipSync } from "fflate";
import { missions } from "../lib/missions.mjs";
import { defaultMinutes, parseRoster } from "../lib/roster.mjs";
import { Modal, api, duration, pad } from "./widgets";

const rosterExample = ["Nama peserta	Kode peserta", "Urian	T1C01", "Vania	T1C02"].join(String.fromCharCode(10));
const entryStatus = r => r.timedOut ? "Waktu habis" : r.finished ? "Selesai" : r.started ? "Berjalan" : "Belum mulai";
const clock = ms => new Date(ms).toLocaleTimeString("id-ID", { hour12: false });
const missionSpent = (r, i) => {
  const t = r.missionTimes;
  if (!t || t[i] == null) return null;
  const end = t[i + 1] ?? r.finished;
  return end == null ? null : end - t[i];
};
const missionCumulative = (r, i) => {
  const spent = missionSpent(r, i);
  return spent == null || r.started == null ? null : r.missionTimes[i] + spent - r.started;
};
const isFileTrack = r => Boolean(r?.track) && r.track !== "scratch";
const safeFileName = text => String(text || "").trim().replace(/[^a-zA-Z0-9._-]+/g, "_").replace(/^_+|_+$/g, "") || "berkas";

function triggerBlobDownload(blob, filename) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = filename;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 5000);
}

async function fetchAdminSb3(code, id, key) {
  const response = await fetch("/api/arena", {
    method: "POST",
    headers: { "Content-Type": "application/json", "x-arena-key": key },
    body: JSON.stringify({ action: "download", code, id }),
  });
  if (!response.ok) {
    let err;
    try { err = await response.json(); } catch {}
    throw Error(err?.error || "Berkas .sb3 gagal diunduh.");
  }
  return new Uint8Array(await response.arrayBuffer());
}

export default function AdminPanel({ exit }) {
  const [key, sk] = useState("");
  const [rows, sr] = useState(null);
  const [roster, setRoster] = useState("");
  const [minutes, setMinutes] = useState(String(defaultMinutes));
  const [err, se] = useState("");
  const [viewer, setViewer] = useState(null);
  const viewerController = useRef(null);
  const [msg, sm] = useState("");
  const [busy, sb] = useState(false);
  const [updated, su] = useState(0);
  const [selected, setSelected] = useState(null);
  const [dlBusy, setDlBusy] = useState(false);
  const [dlErr, setDlErr] = useState("");
  const [track, setTrack] = useState("scratch");
  const [mode, setMode] = useState("lomba");
  const [view, setView] = useState("lomba");
  const [practiceScratch, setPracticeScratch] = useState([]);
  const [tracks, setTracks] = useState({});
  const [filter, setFilter] = useState("all");
  const [picked, setPicked] = useState([]);
  const [toDelete, setToDelete] = useState(null);
  const [delBusy, setDelBusy] = useState(false);
  const [delErr, setDelErr] = useState("");

  const isBundle = r => isFileTrack(r) && tracks[r.track]?.bundle === true;
  const rowExt = r => (isFileTrack(r) ? tracks[r.track]?.extension || "bin" : "sb3");
  const rowFiles = r => (isFileTrack(r) ? r.uploadMissions : r.sb3Missions) || [];
  const rowTotal = r => r.missionCount ?? missions.length;
  const isPractice = r => r.mode === "latihan";
  const rowMissions = r => (isFileTrack(r) ? (isPractice(r) ? tracks[r.track]?.practiceMissions : tracks[r.track]?.missions) || [] : isPractice(r) ? practiceScratch : missions);
  const trackLabel = r => (isFileTrack(r) ? tracks[r.track]?.label || r.track : "Scratch");

  async function load(issue = false) {
    sb(true);
    se("");
    sm("");
    try {
      if (issue) parseRoster(roster);
      const data = await api(issue ? "issue" : "list", issue ? { roster, minutes: Math.trunc(Number(minutes)), track, mode } : {}, key);
      sr(data.entries);
      setTracks(data.tracks || {});
      setPracticeScratch(data.practiceScratch || []);
      su(data.now);
      if (issue) {
        setRoster("");
        sm(data.added + " peserta berhasil didaftarkan.");
      }
    } catch (e) {
      se(e.message);
    } finally {
      sb(false);
    }
  }

  async function removeEntries() {
    if (!toDelete?.length) return;
    setDelBusy(true);
    setDelErr("");
    try {
      const data = await api("delete", { codes: toDelete.map(r => r.code) }, key);
      sr(data.entries);
      setTracks(data.tracks || {});
      su(data.now);
      setPicked(list => list.filter(code => data.entries.some(r => r.code === code)));
      sm(data.deleted + " peserta dihapus.");
      setToDelete(null);
    } catch (e) {
      setDelErr(e.message);
    } finally {
      setDelBusy(false);
    }
  }

  function togglePicked(code) {
    setPicked(list => (list.includes(code) ? list.filter(c => c !== code) : [...list, code]));
  }

  async function openViewer(r, id) {
    setDlBusy(true);
    setDlErr("");
    try {
      const bytes = await fetchAdminSb3(r.code, id, key);
      setViewer({ bytes, mission: missions[id], title: `${r.name} (${r.code}) · Misi ${pad(id + 1)} · ${missions[id].title}`, ok: r.checks?.[id] });
    } catch (e) {
      setDlErr(e.message);
    } finally {
      setDlBusy(false);
    }
  }

  async function downloadSolution(trackId, solutionMode = "lomba") {
    setDlBusy(true);
    setDlErr("");
    try {
      const response = await fetch("/api/arena", {
        method: "POST",
        headers: { "Content-Type": "application/json", "x-arena-key": key },
        body: JSON.stringify({ action: "solution", track: trackId, mode: solutionMode }),
      });
      if (!response.ok) throw Error("Kunci jawaban gagal diunduh.");
      triggerBlobDownload(await response.blob(), `kunci-jawaban-${solutionMode === "latihan" ? "latihan-" : ""}${trackId}.${tracks[trackId]?.extension || "bin"}`);
    } catch (e) {
      setDlErr(e.message);
    } finally {
      setDlBusy(false);
    }
  }

  async function downloadScratchKey() {
    setDlBusy(true);
    setDlErr("");
    try {
      const [{ buildProjectFile }, { solution }] = await Promise.all([import("../lib/export-scratch.mjs"), import("../lib/grade.mjs")]);
      const files = {};
      for (const m of missions) {
        const blob = await buildProjectFile(m, solution(m.id), true);
        files[`Misi-${pad(m.id + 1)}-${safeFileName(m.title)}.sb3`] = new Uint8Array(await blob.arrayBuffer());
      }
      triggerBlobDownload(new Blob([zipSync(files)], { type: "application/zip" }), "kunci-jawaban-scratch.zip");
    } catch (e) {
      setDlErr(e.message);
    } finally {
      setDlBusy(false);
    }
  }

  async function downloadMission(r, id) {
    setDlBusy(true);
    setDlErr("");
    try {
      const bytes = await fetchAdminSb3(r.code, id, key);
      const title = rowMissions(r)[id]?.title;
      const name = `${safeFileName(r.code)}-${pad(id + 1)}-${safeFileName(title)}.${rowExt(r)}`;
      triggerBlobDownload(new Blob([bytes], { type: isFileTrack(r) ? "application/octet-stream" : "application/x.scratch.sb3" }), name);
    } catch (e) {
      setDlErr(e.message);
    } finally {
      setDlBusy(false);
    }
  }

  async function downloadZip(targets, zipName) {
    setDlBusy(true);
    setDlErr("");
    se("");
    try {
      const jobs = [];
      for (const r of targets) {
        const folder = targets.length > 1 ? `${safeFileName(r.code)}-${safeFileName(r.name)}/` : "";
        for (const id of rowFiles(r)) {
          jobs.push({
            code: r.code,
            id,
            path: `${folder}${pad(id + 1)}-${safeFileName(rowMissions(r)[id]?.title)}.${rowExt(r)}`,
          });
        }
      }
      if (!jobs.length) throw Error("Belum ada berkas yang tersimpan.");

      const files = {};
      let cursor = 0;
      const concurrency = Math.min(6, jobs.length);
      await Promise.all(
        Array.from({ length: concurrency }, async () => {
          while (cursor < jobs.length) {
            const job = jobs[cursor++];
            files[job.path] = await fetchAdminSb3(job.code, job.id, key);
          }
        })
      );

      triggerBlobDownload(new Blob([zipSync(files)], { type: "application/zip" }), zipName);
    } catch (e) {
      selected ? setDlErr(e.message) : se(e.message);
    } finally {
      setDlBusy(false);
    }
  }

  function csv() {
    const esc = v => '"' + String(v ?? "").replace(/^[=+@\-]/, "'$&").replaceAll('"', '""') + '"';
    const mixed = shown.some(isFileTrack);
    const width = Math.max(missions.length, ...shown.map(rowTotal));
    const data = mixed
      ? [
          ["Nama", "Kode", "Track", "Status", "Benar", "Batas (menit)", "Durasi", ...Array.from({ length: width }, (_, i) => "Misi " + (i + 1)), ...missions.map((_, i) => "Waktu Misi " + (i + 1) + " (masuk)"), ...missions.map((_, i) => "Durasi Misi " + (i + 1)), ...missions.map((_, i) => "Total sampai Misi " + (i + 1))],
          ...shown.map(r => [
            r.name,
            r.code,
            trackLabel(r),
            entryStatus(r),
            r.score,
            r.limitMinutes,
            r.finished ? duration(r.finished - r.started) : "",
            ...Array.from({ length: width }, (_, i) => (r.checks && i < rowTotal(r) ? (r.checks[i] ? "Benar" : "Belum benar") : "")),
            ...missions.map((_, i) => (r.missionTimes?.[i] != null ? clock(r.missionTimes[i]) : "")),
            ...missions.map((_, i) => (missionSpent(r, i) != null ? duration(missionSpent(r, i)) : "")),
            ...missions.map((_, i) => (missionCumulative(r, i) != null ? duration(missionCumulative(r, i)) : "")),
          ]),
        ]
      : [
          ["Nama", "Kode", "Status", "Benar", "Batas (menit)", "Durasi", ...missions.map(m => m.title), ...missions.map((_, i) => "Waktu Misi " + (i + 1) + " (masuk)"), ...missions.map((_, i) => "Durasi Misi " + (i + 1)), ...missions.map((_, i) => "Total sampai Misi " + (i + 1))],
          ...shown.map(r => [
            r.name,
            r.code,
            entryStatus(r),
            r.score,
            r.limitMinutes,
            r.finished ? duration(r.finished - r.started) : "",
            ...missions.map((_, i) => (r.checks ? (r.checks[i] ? "Benar" : "Belum benar") : "")),
            ...missions.map((_, i) => (r.missionTimes?.[i] != null ? clock(r.missionTimes[i]) : "")),
            ...missions.map((_, i) => (missionSpent(r, i) != null ? duration(missionSpent(r, i)) : "")),
            ...missions.map((_, i) => (missionCumulative(r, i) != null ? duration(missionCumulative(r, i)) : "")),
          ]),
        ];
    triggerBlobDownload(new Blob(["\ufeff" + data.map(row => row.map(esc).join(",")).join("\r\n")], { type: "text/csv;charset=utf-8" }), "hasil-debug-arena.csv");
  }

  const rowTrack = r => r.track || "scratch";
  const inView = rows ? rows.filter(r => (r.mode || "lomba") === view) : [];
  const shown = filter === "all" ? inView : inView.filter(r => rowTrack(r) === filter);
  const hasAnySb3 = shown.some(r => rowFiles(r).length);
  const trackChoices = [
    { id: "scratch", label: "Scratch", blurb: missions.length + " misi · editor blok langsung di web", dot: "#fb923c" },
    ...Object.entries(tracks).map(([id, t]) => ({
      id,
      label: t.label,
      blurb: t.bundle ? t.missions.length + " misi dalam satu peta · unggah ." + t.extension : t.missions.length + " misi · unggah ." + t.extension,
      dot: id === "roblox" ? "#ef4444" : "#4aa3ff",
    })),
  ];
  const countOf = id => inView.filter(r => id === "all" || rowTrack(r) === id).length;
  const chosen = trackChoices.find(t => t.id === track) || trackChoices[0];
  let rosterCount = 0;
  let rosterError = "";
  if (roster.trim()) {
    try { rosterCount = parseRoster(roster).length; } catch (e) { rosterError = e.message; }
  }

  return (
    <div className="content">
      <button type="button" className="back" onClick={exit}>‹ Kembali ke arena</button>
      <div className="pageTitle"><span className="eyebrow"><KeyRound /> PANITIA</span><h1>Ruang panitia</h1></div>
      {rows === null ? (
        <form className="workPanel narrow" onSubmit={e => { e.preventDefault(); load(); }}>
          <h3>Masuk sebagai panitia</h3>
          <p>Gunakan kunci panitia untuk membuat kode peserta dan melihat hasil lomba.</p>
          <label>Kunci panitia<input autoFocus type="password" required value={key} onChange={e => sk(e.target.value)} /></label>
          <button className="primary" disabled={busy}>Masuk</button>
        </form>
      ) : (
        <>
          <div className="adminSummary">
            {[["Terdaftar", shown.length], ["Sedang lomba", shown.filter(r => r.started && !r.finished).length], ["Selesai", shown.filter(r => r.finished).length]].map(([l, n]) => (
              <div key={l}><strong>{n}</strong><span>{l}</span></div>
            ))}
          </div>
          <form className="workPanel registerForm" onSubmit={e => { e.preventDefault(); load(true); }}>
            <h3>Daftarkan peserta sekaligus</h3>
            <div role="radiogroup" aria-label="Jenis sesi" className="trackFilter">
              {[["lomba", "Lomba resmi"], ["latihan", "Latihan (soal sederhana, papan skor terpisah)"]].map(([id, label]) => (
                <button type="button" role="radio" aria-checked={mode === id} aria-pressed={mode === id} key={id} onClick={() => setMode(id)}>{label}</button>
              ))}
            </div>
            <p>Salin dua kolom dari Excel atau Google Sheets: nama di kolom pertama, kode pilihan panitia di kolom kedua.</p>
            <div className="registerGrid">
              <div className="registerRoster">
                <label>Nama dan kode peserta<textarea rows="8" value={roster} onChange={e => setRoster(e.target.value)} required placeholder={rosterExample} /></label>
                <small className={rosterError ? "rosterHint bad" : "rosterHint"} aria-live="polite">
                  {rosterError || (rosterCount ? rosterCount + " peserta siap didaftarkan." : "Bisa juga diketik satu peserta per baris, misalnya Urian;T1C01. Setiap kode harus unik.")}
                </small>
              </div>
              <div className="registerSide">
                <div role="radiogroup" aria-label="Track lomba">
                  <span className="fieldLabel">Track lomba</span>
                  <div className="trackCards">
                    {trackChoices.map(t => (
                      <button type="button" role="radio" aria-checked={track === t.id} key={t.id} className="trackCard" onClick={() => setTrack(t.id)}>
                        <i style={{ background: t.dot }} aria-hidden="true" />
                        <span><b>{t.label}</b><small>{t.blurb}</small></span>
                      </button>
                    ))}
                  </div>
                </div>
                <div>
                  <span className="fieldLabel">Batas waktu (menit)</span>
                  <div className="minutesRow">
                    {[15, 30, 45, 60, 90].map(m => <button type="button" key={m} aria-pressed={Number(minutes) === m} onClick={() => setMinutes(String(m))}>{m}</button>)}
                    <input type="number" aria-label="Batas waktu dalam menit" required min="1" max="1440" step="1" value={minutes} onChange={e => setMinutes(e.target.value)} />
                  </div>
                </div>
                <button disabled={busy || !roster.trim() || Boolean(rosterError)} className="primary"><Plus />{rosterCount ? "Daftarkan " + rosterCount + " peserta ke " + chosen.label + (mode === "latihan" ? " (latihan)" : "") : "Daftarkan peserta"}</button>
              </div>
            </div>
          </form>
          <div className="workPanel">
            <div className="sectionLine">
              <h3>{view === "latihan" ? "Papan skor latihan" : "Rekap peserta"}</h3>
              <div className="actions">
                <button type="button" className="secondary" onClick={() => load()} disabled={busy || dlBusy}><RefreshCw />Perbarui</button>
                <button type="button" className="secondary" disabled={dlBusy} onClick={downloadScratchKey}><Download />Kunci jawaban Scratch</button>
                {Object.entries(tracks).filter(([, t]) => t.bundle).map(([id, t]) => <button type="button" key={id} className="secondary" disabled={dlBusy} onClick={() => downloadSolution(id, view)}><Download />Kunci {view === "latihan" ? "latihan " : "jawaban "}{t.label}</button>)}
                {view === "latihan" && <button type="button" className="secondary dangerBtn" disabled={!shown.length || busy || dlBusy} onClick={() => { setDelErr(""); setToDelete(shown); }}><Trash2 />Hapus semua data latihan</button>}
                <button type="button" className="secondary" disabled={!shown.length || dlBusy} onClick={csv}><Download />Unduh CSV</button>
                <button type="button" className="secondary" disabled={!hasAnySb3 || busy || dlBusy} onClick={() => downloadZip(shown.filter(r => rowFiles(r).length), filter === "all" ? "semua-berkas-debug-arena.zip" : "berkas-" + safeFileName(filter) + ".zip")}><Download />{dlBusy && !selected ? "Mengunduh…" : "Unduh semua berkas (.zip)"}</button>
              </div>
            </div>
            <div className="trackFilter" role="group" aria-label="Papan skor">
              {[["lomba", "Papan lomba"], ["latihan", "Papan latihan"]].map(([id, label]) => (
                <button type="button" key={id} aria-pressed={view === id} onClick={() => { setView(id); setFilter("all"); }}>{label}<span>{(rows || []).filter(r => (r.mode || "lomba") === id).length}</span></button>
              ))}
            </div>
            <div className="trackFilter" role="group" aria-label="Filter track">
              {[{ id: "all", label: "Semua" }, ...trackChoices].map(t => (
                <button type="button" key={t.id} aria-pressed={filter === t.id} onClick={() => setFilter(t.id)}>{t.label}<span>{countOf(t.id)}</span></button>
              ))}
            </div>
            <p className="muted">Diurutkan berdasarkan jumlah benar, lalu waktu tercepat. Diperbarui pukul {new Date(updated).toLocaleTimeString("id-ID")}.</p>
            {picked.length > 0 && (
              <div className="bulkBar" role="status">
                <span>{picked.length} peserta dipilih</span>
                <button type="button" className="secondary dangerBtn" disabled={busy || dlBusy} onClick={() => { setDelErr(""); setToDelete(rows.filter(r => picked.includes(r.code))); }}><Trash2 />Hapus terpilih</button>
                <button type="button" className="textBtn" onClick={() => setPicked([])}>Batalkan pilihan</button>
              </div>
            )}
            {shown.length === 0 ? <p>{rows.length === 0 ? "Belum ada peserta. Buat kode di atas untuk memulai." : "Belum ada peserta di track ini."}</p> : (
              <div className="tableScroll">
                <table>
                  <thead>
                    <tr><th><input type="checkbox" aria-label="Pilih semua peserta yang tampil" checked={shown.length > 0 && shown.every(r => picked.includes(r.code))} onChange={e => setPicked(e.target.checked ? [...new Set([...picked, ...shown.map(r => r.code)])] : picked.filter(c => !shown.some(r => r.code === c)))} /></th>{["Peserta", "Track", "Kode masuk", "Status", "Benar", "Batas", "Waktu pengerjaan", "Misi belum benar", "Berkas"].map(s => <th key={s}>{s}</th>)}<th>Hapus</th></tr>
                  </thead>
                  <tbody>
                    {shown.map(r => (
                      <tr key={r.code}>
                        <td><input type="checkbox" aria-label={"Pilih " + r.name} checked={picked.includes(r.code)} onChange={() => togglePicked(r.code)} /></td>
                        <td>{r.name}</td>
                        <td>{trackLabel(r)}</td>
                        <td>
                          <code>{r.code}</code>{" "}
                          <button type="button" className="tinyBtn" aria-label={"Salin kode " + r.name} onClick={async () => {
                            try { await navigator.clipboard.writeText(r.code); sm("Kode " + r.name + " disalin."); }
                            catch { sm("Salin kode yang tertera di tabel."); }
                          }}><Copy size={15} /></button>
                        </td>
                        <td>{entryStatus(r)}</td>
                        <td>{r.finished ? r.score + "/" + rowTotal(r) : "—"}</td>
                        <td>{r.limitMinutes} menit</td>
                        <td>{r.started ? duration((r.finished || updated) - r.started) : "—"}</td>
                        <td>{r.checks ? r.checks.map((c, i) => (c ? null : i + 1)).filter(Boolean).join(", ") || "—" : "—"}</td>
                        <td>{rowFiles(r).length ? <button type="button" className="tinyBtn" disabled={dlBusy} onClick={() => { setDlErr(""); setSelected(r); }}><Download size={14} /> {rowFiles(r).length} file</button> : "—"}</td>
                        <td><button type="button" className="tinyBtn dangerBtn" aria-label={"Hapus peserta " + r.name} disabled={busy || dlBusy} onClick={() => { setDelErr(""); setToDelete([r]); }}><Trash2 size={15} /></button></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </>
      )}
      {toDelete && (
        <Modal title={toDelete.length === 1 ? "Hapus peserta?" : "Hapus " + toDelete.length + " peserta?"} close={() => { if (!delBusy) setToDelete(null); }}>
          <p>
            {toDelete.length === 1
              ? <><b>{toDelete[0].name}</b> (<code>{toDelete[0].code}</code>) akan dihapus beserta jawaban dan semua berkas yang pernah diunggah.</>
              : <>{toDelete.length} peserta akan dihapus beserta jawaban dan semua berkas yang pernah diunggah{toDelete.length <= 5 ? ": " + toDelete.map(r => r.name + " (" + r.code + ")").join(", ") : ""}.</>}
            {" "}Tindakan ini tidak bisa dibatalkan. Peserta yang sedang mengerjakan akan langsung keluar dari lomba.
          </p>
          {toDelete.some(r => r.started && !r.finished && !r.timedOut) && <p className="error" role="alert">Ada peserta yang sedang mengerjakan lomba.</p>}
          {delErr && <p className="error" role="alert">{delErr}</p>}
          <div className="actions">
            <button type="button" className="primary dangerPrimary" disabled={delBusy} onClick={removeEntries}><Trash2 />{delBusy ? "Menghapus…" : "Ya, hapus"}</button>
            <button type="button" className="secondary" disabled={delBusy} onClick={() => setToDelete(null)}>Batal</button>
          </div>
        </Modal>
      )}
      {selected && !viewer && (
        <Modal title={`Berkas .${rowExt(selected)} · ${selected.name} (${selected.code})`} close={() => { if (!dlBusy) setSelected(null); }}>
          <p>Pilih misi untuk mengunduh berkas <code>.{rowExt(selected)}</code> terakhir peserta, atau unduh semua sekaligus dalam arsip ZIP.</p>
          <div className="resultsList">
            {isBundle(selected) && (
              <div style={{ alignItems: "center", gap: "12px" }}>
                <span>Peta lengkap ({rowTotal(selected)} misi)</span>
                {rowFiles(selected).includes(0) ? <span className="fileActions"><button type="button" className="secondary" disabled={dlBusy} onClick={() => downloadMission(selected, 0)}><Download size={15} />Unduh .{rowExt(selected)}</button></span> : <span className="muted">—</span>}
              </div>
            )}
            {rowMissions(selected).map(m => {
              const has = !isBundle(selected) && rowFiles(selected).includes(m.id);
              const ok = selected.checks?.[m.id];
              return (
                <div key={m.id} style={{ alignItems: "center", gap: "12px" }}>
                  <span>{pad(m.id + 1)} · {m.title} {selected.checks ? <small className={ok ? "yes" : ""}>({ok ? "Benar" : "Belum benar"})</small> : ""}{selected.missionTimes && <small style={{ display: "block", marginTop: 4 }}>{selected.missionTimes[m.id] != null ? "Masuk " + clock(selected.missionTimes[m.id]) + (missionSpent(selected, m.id) != null ? " · Durasi misi " + duration(missionSpent(selected, m.id)) + " · Total " + duration(missionCumulative(selected, m.id)) : selected.finished ? "" : " · sedang dikerjakan") : "Belum dibuka"}</small>}</span>
                  {isBundle(selected) ? null : has ? <span className="fileActions">{!isFileTrack(selected) && <button type="button" className="secondary" disabled={dlBusy} onClick={() => openViewer(selected, m.id)}><Play size={15} />Buka</button>}<button type="button" className="secondary" disabled={dlBusy} onClick={() => downloadMission(selected, m.id)}><Download size={15} />Unduh .{rowExt(selected)}</button></span> : <span className="muted">—</span>}
                </div>
              );
            })}
          </div>
          {dlErr && <p className="error" role="alert">{dlErr}</p>}
          <div className="actions">
            <button type="button" className="primary" disabled={!rowFiles(selected).length || dlBusy} onClick={() => downloadZip([selected], `${safeFileName(selected.code)}-${safeFileName(selected.name)}.zip`)}><Download />{dlBusy ? "Mengunduh…" : "Unduh semua (.zip)"}</button>
            <button type="button" className="secondary" disabled={dlBusy} onClick={() => setSelected(null)}>Tutup</button>
          </div>
        </Modal>
      )}
      {viewer && (
        <div className="adminViewer" role="dialog" aria-modal="true" aria-label="Lihat jawaban peserta">
          <div className="adminViewerBar">
            <div><b>{viewer.title}</b> <small className={viewer.ok ? "yes" : ""}>({viewer.ok ? "Benar" : "Belum benar"})</small></div>
            <button type="button" className="secondary" onClick={() => setViewer(null)}><X size={16} />Tutup</button>
          </div>
          <p className="muted">Tampilan baca saja: kamu bisa menjalankan proyek dengan bendera hijau. Perubahan di sini tidak disimpan ke peserta.</p>
          <div className="studioLayout">
            <div className="studioMain">
              <ScratchStudio key={viewer.title} locked={false} mission={viewer.mission} program={{ format: "sb3" }} code="" bytes={viewer.bytes} status="Mode lihat" edit={() => {}} controller={viewerController} onReady={() => {}} scratchLocale="id" onScratchLocaleChange={() => {}} />
            </div>
            <aside className="studioAside" aria-label="Soal misi">
              <div className="brief">
                <Flag />
                <div>
                  <b>Target misi · {viewer.mission.title}</b>
                  <p className="briefPrimary">{viewer.mission.goal}</p>
                  <p className="briefSub" lang="en"><span className="briefBadge">English</span>{viewer.mission.goalEn}</p>
                </div>
              </div>
            </aside>
          </div>
        </div>
      )}
      {err && <p className="error" role="alert">{err}</p>}
      {msg && <p className="success" role="status">{msg}</p>}
    </div>
  );
}
