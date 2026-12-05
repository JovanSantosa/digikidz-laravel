export const defaultMinutes = 30;

export function parseRoster(text) {
  const participants = [];
  const seen = new Map();
  for (const [index, raw] of text.split(/\r?\n/).entries()) {
    if (!raw.trim()) continue;
    const separator = raw.includes("\t") ? "\t" : raw.includes(";") ? ";" : ",";
    const parts = raw.split(separator).map(value => value.trim());
    const [name, rawCode] = parts;
    if (!participants.length && /^(nama|nama peserta)$/i.test(name) && /^(kode|kode peserta)$/i.test(rawCode)) continue;
    if (parts.length !== 2 || !name || !rawCode) {
      throw Error("Baris " + (index + 1) + " harus berisi dua kolom: nama dan kode.");
    }
    if (name.length > 60) throw Error("Nama pada baris " + (index + 1) + " terlalu panjang (maksimal 60 karakter).");
    const code = rawCode.toUpperCase();
    if (!/^[A-Z0-9_-]{1,48}$/.test(code)) throw Error("Periksa kode pada baris " + (index + 1) + ". Gunakan 1–48 huruf, angka, tanda hubung, atau garis bawah.");
    if (seen.has(code)) throw Error("Kode " + code + " muncul di baris " + seen.get(code) + " dan " + (index + 1) + ".");
    participants.push({name, code});
    seen.set(code, index + 1);
  }
  if (!participants.length) throw Error("Isi minimal satu pasangan nama dan kode peserta.");
  return participants;
}
