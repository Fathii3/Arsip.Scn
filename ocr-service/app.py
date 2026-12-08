"""Service OCR lokal di RAM (127.0.0.1:8001), gak simpan foto ke disk."""

from __future__ import annotations

import base64
from datetime import date as _date
import io
import os
import re
from typing import Any

import numpy as np
from dotenv import load_dotenv
from fastapi import FastAPI, Header, HTTPException
from PIL import Image, ImageOps
from pydantic import BaseModel, Field
from rapidocr import RapidOCR

load_dotenv()

OCR_INTERNAL_KEY = os.getenv("OCR_INTERNAL_KEY", "arsip-local-ocr-secret-2026")
MAX_IMAGE_BYTES = 5 * 1024 * 1024

app = FastAPI(title="Arsip Mini OCR (RAM)", docs_url=None, redoc_url=None)
_ocr_engine: RapidOCR | None = None


def get_ocr_engine() -> RapidOCR:
    global _ocr_engine
    if _ocr_engine is None:
        _ocr_engine = RapidOCR()
    return _ocr_engine


class TemplateFieldSpec(BaseModel):
    nama_field: str
    label_field: str = ""
    tipe_data: str = "TEXT"
    regex_pattern: str | None = None
    kata_kunci_label: str | None = None
    is_required: bool = False


class OcrExtractRequest(BaseModel):
    image_base64: str = Field(..., min_length=20)
    fields: list[TemplateFieldSpec] = Field(default_factory=list)
    is_custom: bool = False


def decode_image_to_array(image_base64: str) -> np.ndarray:
    """Ubah gambar base64 jadi array di RAM aja, tanpa bikin file."""
    raw_b64 = image_base64.split(",", 1)[-1].strip()
    try:
        image_bytes = base64.b64decode(raw_b64, validate=True)
    except Exception as exc:
        raise HTTPException(status_code=400, detail="Format gambar base64 tidak valid.") from exc

    if len(image_bytes) > MAX_IMAGE_BYTES:
        raise HTTPException(status_code=413, detail="Ukuran gambar melebihi batas 5 MB.")

    buf = io.BytesIO(image_bytes)
    img: Image.Image | None = None
    try:
        img = Image.open(buf)
        img = ImageOps.exif_transpose(img).convert("RGB")
        return np.array(img)
    except Exception as exc:
        raise HTTPException(status_code=400, detail="Gambar tidak dapat dibaca mesin OCR.") from exc
    finally:
        if img is not None:
            img.close()
        buf.close()
        del image_bytes


def normalize_ocr_boxes(output: Any) -> list[tuple[Any, str]]:
    """Bisa baca output RapidOCR v3 maupun format tuple lama."""
    if output is None:
        return []
    if hasattr(output, "boxes") and hasattr(output, "txts"):
        boxes = output.boxes if output.boxes is not None else []
        txts = output.txts if output.txts is not None else []
        return [(box, str(txt).strip()) for box, txt in zip(boxes, txts) if str(txt).strip()]
    raw = output[0] if isinstance(output, tuple) and output else output
    if not raw:
        return []
    return [(entry[0], str(entry[1]).strip()) for entry in raw if len(entry) >= 2 and str(entry[1]).strip()]


def group_ocr_lines(pairs: list[tuple[Any, str]]) -> list[str]:
    """Urutkan teks hasil OCR dari atas ke bawah, tetap kasih jarak antar kolom kiri-kanan."""
    if not pairs:
        return []

    items: list[tuple[float, float, float, float, str]] = []
    for box, text in pairs:
        ys = [float(pt[1]) for pt in box]
        xs = [float(pt[0]) for pt in box]
        items.append(((min(ys) + max(ys)) / 2.0, min(xs), max(xs), max(max(ys) - min(ys), 10.0), text))

    items.sort(key=lambda x: (x[0], x[1]))
    rows: list[list[tuple[float, float, float, float, str]]] = []
    for item in items:
        if not rows:
            rows.append([item])
            continue
        last_row = rows[-1]
        avg_y = sum(r[0] for r in last_row) / len(last_row)
        avg_h = sum(r[3] for r in last_row) / len(last_row)
        if abs(item[0] - avg_y) <= max(avg_h * 0.65, 12.0):
            last_row.append(item)
        else:
            rows.append([item])

    lines: list[str] = []
    for row in rows:
        row.sort(key=lambda x: x[1])
        avg_h = sum(r[3] for r in row) / len(row)
        parts = [row[0][4]]
        for prev, curr in zip(row, row[1:]):
            gap = curr[1] - prev[2]
            parts.append(("   " if gap > avg_h * 2.2 else " ") + curr[4])
        lines.append("".join(parts).strip())
    return lines


INDO_MONTHS = {
    "jan": "01", "januari": "01", "january": "01",
    "feb": "02", "februari": "02", "february": "02",
    "mar": "03", "maret": "03", "march": "03",
    "apr": "04", "april": "04",
    "mei": "05", "may": "05",
    "jun": "06", "juni": "06", "june": "06",
    "jul": "07", "juli": "07", "july": "07",
    "agu": "08", "ags": "08", "agustus": "08", "aug": "08", "august": "08",
    "sep": "09", "sept": "09", "september": "09",
    "okt": "10", "oktober": "10", "oct": "10", "october": "10",
    "nov": "11", "november": "11",
    "des": "12", "desember": "12", "dec": "12", "december": "12",
}


def _split_keywords(raw: str | None) -> list[str]:
    if not raw:
        return []
    parts = [p.strip() for p in re.split(r"[|,]", raw) if p.strip()]
    return sorted(set(parts), key=len, reverse=True)


def _kw_to_regex(kw: str) -> str:
    return re.escape(kw).replace(r"\ ", r"\s+").replace(r"\.", r"\.?\s*")


def _safe_regex_search(pattern: str, text: str, used: set[str]) -> str | None:
    try:
        matches = list(re.finditer(pattern, text, flags=re.IGNORECASE))
    except re.error:
        return None
    for m in matches:
        val = m.group(0).strip()
        if val and val not in used:
            return val
    return matches[0].group(0).strip() if matches else None


def _extract_after_keywords(
    lines: list[str],
    own_keywords: list[str],
    other_keywords: list[str],
) -> str | None:
    if not own_keywords:
        return None

    other_pats = [_kw_to_regex(k) for k in sorted(other_keywords, key=len, reverse=True)]
    stop_re = (
        re.compile(rf"(?:\s{{2,}}|\s+)(?:{'|'.join(other_pats)})\b\s*[:=\-]", flags=re.IGNORECASE)
        if other_pats
        else None
    )
    generic_col_re = re.compile(r"\s{2,}[A-Za-z][A-Za-z .]{1,28}\s*[:=]")

    for kw in own_keywords:
        kw_pat = _kw_to_regex(kw)
        line_re = re.compile(rf"(?:^|(?<=\s)){kw_pat}\b\s*[:=\-]?\s*(.*)$", flags=re.IGNORECASE)
        # cari keyword yang lebih panjang dulu biar "Nama" gak salah ambil "Nama Penyetor"
        longer_other = [
            re.compile(rf"^{_kw_to_regex(ok)}\b", flags=re.IGNORECASE)
            for ok in other_keywords
            if len(ok) > len(kw) and kw.lower() in ok.lower()
        ]
        for idx, line in enumerate(lines):
            m = line_re.search(line)
            if not m:
                continue
            slice_from_match = line[m.start():]
            if any(lo.match(slice_from_match) for lo in longer_other):
                continue

            tail = m.group(1)
            if stop_re:
                sm = stop_re.search(tail)
                if sm:
                    tail = tail[: sm.start()]
            gm = generic_col_re.search(tail)
            if gm:
                tail = tail[: gm.start()]

            tail = tail.strip(" :|-=")
            if tail:
                return tail
            if idx + 1 < len(lines):
                nxt = lines[idx + 1].strip(" :|-=")
                if nxt and not (stop_re and stop_re.match(" " + nxt)):
                    return nxt
    return None


def _clean_by_type(value: str, tipe: str) -> str:
    cleaned = value.strip()
    if not cleaned:
        return ""
    if tipe == "TEXT":
        return re.sub(r"\s+", " ", re.sub(r"[^A-Za-z ]+", " ", cleaned)).strip()
    if tipe == "TEXT_UPPER":
        return re.sub(r"\s+", " ", re.sub(r"[^A-Za-z ]+", " ", cleaned)).strip().upper()
    if tipe == "ALPHANUMERIC":
        return re.sub(r"\s+", " ", re.sub(r"[^A-Za-z0-9 ]+", " ", cleaned)).strip()
    if tipe == "NUMBER":
        return re.sub(r"\D+", "", cleaned)
    if tipe == "CURRENCY":
        m = re.search(r"(?:(?:Rp\.?|IDR)\s*)?(\d[\d.,]*)", cleaned, flags=re.IGNORECASE)
        if not m:
            return ""
        raw_num = m.group(1).rstrip(".,")
        raw_num = re.sub(r",\d{1,2}$", "", raw_num)
        if "," in raw_num:
            raw_num = re.sub(r"\.\d{1,2}$", "", raw_num)
        digits = re.sub(r"\D+", "", raw_num)
        return f"Rp {int(digits):,}".replace(",", ".") if digits else ""
    if tipe == "DATE":
        iso = normalize_iso_date(cleaned)
        if iso:
            y, mo, d = iso.split("-")
            return f"{d}/{mo}/{y}"
        return cleaned
    if tipe == "STATUS":
        bank_statuses = (
            "Belum Lengkap", "Dalam Proses", "Tidak Aktif", "Belum Lunas",
            "Dibatalkan", "Berhasil", "Tertunda", "Reversal", "Dormant",
            "Lengkap", "Blokir", "Aktif", "Gagal", "Tutup", "Lunas",
        )
        low = cleaned.lower()
        for st in bank_statuses:
            if st.lower() in low:
                return st
        return re.sub(r"\s+", " ", re.sub(r"[^A-Za-z0-9 ]+", " ", cleaned)).strip()
    return cleaned


def extract_fields_by_template(
    lines: list[str], raw_text: str, fields: list[TemplateFieldSpec]
) -> dict[str, str]:
    extracted: dict[str, str] = {}
    used: set[str] = set()
    kw_by_field = {s.nama_field: _split_keywords(s.kata_kunci_label) for s in fields}

    for spec in fields:
        own_kws = kw_by_field[spec.nama_field]
        other_kws = [
            k for fname, kws in kw_by_field.items() if fname != spec.nama_field for k in kws
        ]
        tipe = spec.tipe_data.upper()
        value = ""

        near = _extract_after_keywords(lines, own_kws, other_kws)
        if near:
            matched = _safe_regex_search(spec.regex_pattern, near, used) if spec.regex_pattern else None
            value = matched or near
        elif spec.regex_pattern:
            value = _safe_regex_search(spec.regex_pattern, raw_text, used) or ""
        elif tipe == "DATE":
            iso = normalize_iso_date(raw_text)
            if iso:
                value = iso

        if value and spec.regex_pattern:
            used.add(value)
        extracted[spec.nama_field] = _clean_by_type(value, tipe)
    return extracted


def extract_custom_hints(lines: list[str], raw_text: str) -> dict[str, str]:
    hints: dict[str, str] = {}
    if lines:
        hints["judul_saran"] = lines[0][:150]
    for key, pat in (
        ("tanggal_terdeteksi", r"\b\d{1,2}[/-]\d{1,2}[/-]\d{2,4}\b"),
        ("nominal_terdeteksi", r"(?:Rp\.?\s*[\d.,]+)"),
        ("nomor_terdeteksi", r"\b\d{6,16}\b"),
    ):
        m = re.search(pat, raw_text, flags=re.IGNORECASE)
        if m:
            hints[key] = m.group(0).strip()
    return hints


def _valid_iso(year: int, month: int, day: int) -> str | None:
    try:
        return _date(year, month, day).isoformat()
    except ValueError:
        return None


def normalize_iso_date(raw_date: str | None) -> str | None:
    if not raw_date:
        return None
    m = re.search(r"\b(\d{1,2})[/-](\d{1,2})[/-](\d{4})\b", raw_date)
    if m:
        return _valid_iso(int(m.group(3)), int(m.group(2)), int(m.group(1)))
    m_iso = re.search(r"\b(\d{4})[/-](\d{1,2})[/-](\d{1,2})\b", raw_date)
    if m_iso:
        return _valid_iso(int(m_iso.group(1)), int(m_iso.group(2)), int(m_iso.group(3)))
    m_txt = re.search(r"\b(\d{1,2})\s+([A-Za-z]{3,10})\s+(\d{4})\b", raw_date)
    if m_txt:
        mo = INDO_MONTHS.get(m_txt.group(2).lower())
        if mo:
            return _valid_iso(int(m_txt.group(3)), int(mo), int(m_txt.group(1)))
    return None


def _pick_first(data: dict[str, str], keys: tuple[str, ...]) -> str:
    for k in keys:
        if data.get(k):
            return data[k]
    return ""


@app.get("/health")
def health() -> dict[str, Any]:
    return {"ok": True, "engine": "rapidocr-v3", "mode": "in-memory-zero-storage"}


@app.post("/ocr")
def run_ocr(
    payload: OcrExtractRequest,
    x_ocr_internal_key: str | None = Header(default=None),
) -> dict[str, Any]:
    if x_ocr_internal_key != OCR_INTERNAL_KEY:
        raise HTTPException(status_code=401, detail="Kunci internal OCR tidak valid.")

    img_np: np.ndarray | None = None
    try:
        # proses gambar cuma di RAM, gak ada file foto yang disimpan ke laptop
        img_np = decode_image_to_array(payload.image_base64)
        pairs = normalize_ocr_boxes(get_ocr_engine()(img_np))
        lines = group_ocr_lines(pairs)
        raw_text = "\n".join(lines)

        extracted = (
            extract_custom_hints(lines, raw_text)
            if (payload.is_custom or not payload.fields)
            else extract_fields_by_template(lines, raw_text, payload.fields)
        )

        date_raw = _pick_first(
            extracted,
            (
                "tanggal_transaksi", "tanggal_pembukaan", "tanggal_akad",
                "tanggal_pengajuan", "tanggal_surat", "tanggal_pembukuan",
                "tanggal_dokumen", "tanggal", "tanggal_terdeteksi",
            ),
        )
        return {
            "ok": True,
            "raw_ocr_text": raw_text,
            "fields": extracted,
            "summary": {
                "nomor_cif": _pick_first(extracted, ("no_cif", "cif", "nomor_cif")),
                "nomor_rekening": _pick_first(extracted, ("no_rekening", "nomor_rekening", "rekening_asal")),
                "nomor_dokumen": _pick_first(
                    extracted,
                    ("no_akad", "no_surat", "no_voucher", "no_aplikasi", "no_referensi", "no_tiket", "nomor_dokumen", "nomor_terdeteksi"),
                ),
                "nama_nasabah_pihak": _pick_first(
                    extracted,
                    ("nama_nasabah", "nama", "atas_nama", "nama_penerima", "pengirim_tujuan"),
                ),
                "tanggal_dokumen": normalize_iso_date(date_raw),
                "judul_saran": lines[0][:180] if lines else "",
            },
            "line_count": len(lines),
        }
    finally:
        if img_np is not None:
            del img_np
