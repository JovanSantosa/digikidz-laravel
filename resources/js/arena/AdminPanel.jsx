import { useRef, useState } from "react";
import { KeyRound, Plus, RefreshCw, Download, Copy, Play, X, Flag } from "lucide-react";
import { ScratchStudio } from "./scratch-studio";
import { zipSync } from "fflate";
import { missions } from "../lib/missions.mjs";
import { defaultMinutes, parseRoster } from "../lib/roster.mjs";
import { Modal, api, duration, pad } from "./widgets";

const entryStatus = r => r.timedOut ? "Waktu habis" : r.finished ? "Selesai" : r.started ? "Berjalan" : "Belum mulai";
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
  const [tracks, setTracks] = useState({});

  const isBundle = r => isFileTrack(r) && tracks[r.track]?.bundle === true;
  const rowExt = r => (isFileTrack(r) ? tracks[r.track]?.extension || "bin" : "sb3");
  const rowFiles = r => (isFileTrack(r) ? r.uploadMissions : r.sb3Missions) || [];
  const rowTotal = r => r.missionCount ?? missions.length;
  const rowMissions = r => (isFileTrack(r) ? tracks[r.track]?.missions || [] : missions);
  const trackLabel = r => (isFileTrack(r) ? tracks[r.track]?.label || r.track : "Scratch");

  async function load(issue = false) {
    sb(true);
    se("");
    sm("");
    try {
      if (issue) parseRoster(roster);
      const data = await api(issue ? "issue" : "list", issue ? { roster, minutes: Math.trunc(Number(minutes)), track } : {}, key);
      sr(data.entries);
      setTracks(data.tracks || {});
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

  async function downloadSolution(trackId) {
    setDlBusy(true);
    setDlErr("");
    try {
      const response = await fetch("/api/arena", {
        method: "POST",
        headers: { "Content-Type": "application/json", "x-arena-key": key },
        body: JSON.stringify({ action: "solution", track: trackId }),
      });
      if (!response.ok) throw Error("Kunci jawaban gagal diunduh.");
      triggerBlobDownload(await response.blob(), `kunci-jawaban-${trackId}.${tracks[trackId]?.extension || "bin"}`);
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
    const mixed = rows.some(isFileTrack);
    const width = Math.max(missions.length, ...rows.map(rowTotal));
    const data = mixed
      ? [
          ["Nama", "Kode", "Track", "Status", "Benar", "Batas (menit)", "Durasi", ...Array.from({ length: width }, (_, i) => "Misi " + (i + 1))],
          ...rows.map(r => [
            r.name,
            r.code,
            trackLabel(r),
            entryStatus(r),
            r.score,
            r.limitMinutes,
            r.finished ? duration(r.finished - r.started) : "",
            ...Array.from({ length: width }, (_, i) => (r.checks && i < rowTotal(r) ? (r.checks[i] ? "Benar" : "Belum benar") : "")),
          ]),
        ]
      : [
          ["Nama", "Kode", "Status", "Benar", "Batas (menit)", "Durasi", ...missions.map(m => m.title)],
          ...rows.map(r => [
            r.name,
            r.code,
            entryStatus(r),
            r.score,
            r.limitMinutes,
            r.finished ? duration(r.finished - r.started) : "",
            ...missions.map((_, i) => (r.checks ? (r.checks[i] ? "Benar" : "Belum benar") : "")),
          ]),
        ];
    triggerBlobDownload(new Blob(["\ufeff" + data.map(row => row.map(esc).join(",")).join("\r\n")], { type: "text/csv;charset=utf-8" }), "hasil-debug-arena.csv");
  }

  const hasAnySb3 = Boolean(rows?.some(r => rowFiles(r).length));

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
            {[["Terdaftar", rows.length], ["Sedang lomba", rows.filter(r => r.started && !r.finished).length], ["Selesai", rows.filter(r => r.finished).length]].map(([l, n]) => (
              <div key={l}><strong>{n}</strong><span>{l}</span></div>
            ))}
          </div>
          <form className="workPanel" onSubmit={e => { e.preventDefault(); load(true); }}>
            <h3>Daftarkan peserta sekaligus</h3>
            <p>Salin dua kolom dari Excel atau Google Sheets. Letakkan nama di kolom pertama dan kode pilihan panitia di kolom kedua.</p>
            <label>Nama dan kode peserta<textarea rows="5" value={roster} onChange={e => setRoster(e.target.value)} required placeholder={"Nama peserta\tKode peserta\nUrian\tT1C01\nVania\tT1C02"} /></label>
            <small>Bisa juga diketik satu peserta per baris, misalnya Urian;T1C01. Setiap kode harus unik.</small>
            <label className="limitInput">Track lomba untuk daftar ini<select value={track} onChange={e => setTrack(e.target.value)}><option value="scratch">Scratch</option>{Object.entries(tracks).map(([id, t]) => <option key={id} value={id}>{t.label}</option>)}</select></label>
            <label className="limitInput">Batas waktu untuk daftar ini (menit)<input type="number" required min="1" max="1440" step="1" value={minutes} onChange={e => setMinutes(e.target.value)} /></label>
            <button disabled={busy || !roster.trim()} className="primary"><Plus />Daftarkan peserta</button>
          </form>
          <div className="workPanel">
            <div className="sectionLine">
              <h3>Rekap peserta</h3>
              <div className="actions">
                <button type="button" className="secondary" onClick={() => load()} disabled={busy || dlBusy}><RefreshCw />Perbarui</button>
                {Object.entries(tracks).filter(([, t]) => t.bundle).map(([id, t]) => <button type="button" key={id} className="secondary" disabled={dlBusy} onClick={() => downloadSolution(id)}><Download />Kunci jawaban {t.label}</button>)}
                <button type="button" className="secondary" disabled={!rows.length || dlBusy} onClick={csv}><Download />Unduh CSV</button>
                <button type="button" className="secondary" disabled={!hasAnySb3 || busy || dlBusy} onClick={() => downloadZip(rows.filter(r => rowFiles(r).length), "semua-berkas-debug-arena.zip")}><Download />{dlBusy && !selected ? "Mengunduh…" : "Unduh semua berkas (.zip)"}</button>
              </div>
            </div>
            <p className="muted">Diurutkan berdasarkan jumlah benar, lalu waktu tercepat. Diperbarui pukul {new Date(updated).toLocaleTimeString("id-ID")}.</p>
            {rows.length === 0 ? <p>Belum ada peserta. Buat kode di atas untuk memulai.</p> : (
              <div className="tableScroll">
                <table>
                  <thead>
                    <tr>{["Peserta", "Track", "Kode masuk", "Status", "Benar", "Batas", "Waktu pengerjaan", "Misi belum benar", "Berkas"].map(s => <th key={s}>{s}</th>)}</tr>
                  </thead>
                  <tbody>
                    {rows.map(r => (
                      <tr key={r.code}>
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
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </>
      )}
      {selected && !viewer && (
        <Modal title={`Berkas .${rowExt(selected)} · ${selected.name} (${selected.code})`} close={() => { if (!dlBusy) setSelected(null); }}>
          <p>Pilih misi untuk mengunduh berkas <code>.{rowExt(selected)}</code> terakhir peserta, atau unduh semua sekaligus dalam arsip ZIP.</p>
          <div className="resultsList">
            {isBundle(selected) && (
              <div style={{ alignItems: "center", gap: "12px" }}>
                <span>Peta lengkap (10 misi)</span>
                {rowFiles(selected).includes(0) ? <span className="fileActions"><button type="button" className="secondary" disabled={dlBusy} onClick={() => downloadMission(selected, 0)}><Download size={15} />Unduh .{rowExt(selected)}</button></span> : <span className="muted">—</span>}
              </div>
            )}
            {rowMissions(selected).map(m => {
              const has = !isBundle(selected) && rowFiles(selected).includes(m.id);
              const ok = selected.checks?.[m.id];
              return (
                <div key={m.id} style={{ alignItems: "center", gap: "12px" }}>
                  <span>{pad(m.id + 1)} · {m.title} {selected.checks ? <small className={ok ? "yes" : ""}>({ok ? "Benar" : "Belum benar"})</small> : ""}</span>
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
