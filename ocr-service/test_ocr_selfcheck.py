"""Tes cepat OCR di RAM: bikin gambar slip palsu langsung di memori lalu cek hasil bacanya."""

import base64
import io

from PIL import Image, ImageDraw, ImageFont

from app import (
    OCR_INTERNAL_KEY,
    OcrExtractRequest,
    TemplateFieldSpec,
    _clean_by_type,
    normalize_iso_date,
    run_ocr,
)


def make_test_slip_base64() -> str:
    img = Image.new("RGB", (900, 420), "white")
    draw = ImageDraw.Draw(img)
    try:
        font = ImageFont.truetype("arial.ttf", 28)
    except OSError:
        font = ImageFont.load_default()

    lines = [
        "SLIP SETORAN TUNAI",
        "No. Rek : 7190283910",
        "Nama : Budi Santoso",
        "Jumlah : Rp 2.500.000",
        "Tanggal : 12/04/2026",
    ]
    y = 40
    for line in lines:
        draw.text((40, y), line, fill="black", font=font)
        y += 64

    buf = io.BytesIO()
    img.save(buf, format="JPEG", quality=90)
    b64 = base64.b64encode(buf.getvalue()).decode("ascii")
    buf.close()
    img.close()
    return f"data:image/jpeg;base64,{b64}"


def main() -> None:
    req = OcrExtractRequest(
        image_base64=make_test_slip_base64(),
        fields=[
            TemplateFieldSpec(nama_field="no_rekening", label_field="No. Rekening", tipe_data="NUMBER", kata_kunci_label="No. Rek", regex_pattern=r"\b\d{10,16}\b"),
            TemplateFieldSpec(nama_field="nama_nasabah", label_field="Nama", tipe_data="TEXT", kata_kunci_label="Nama"),
            TemplateFieldSpec(nama_field="nominal", label_field="Jumlah", tipe_data="CURRENCY", kata_kunci_label="Jumlah", regex_pattern=r"Rp\s?[\d.,]+"),
            TemplateFieldSpec(nama_field="tanggal_transaksi", label_field="Tanggal", tipe_data="DATE", kata_kunci_label="Tanggal", regex_pattern=r"\b\d{2}[/-]\d{2}[/-]\d{4}\b"),
        ],
        is_custom=False,
    )
    res = run_ocr(req, x_ocr_internal_key=OCR_INTERNAL_KEY)
    assert res["ok"] is True, f"OCR gagal: {res}"
    assert "7190283910" in res["fields"]["no_rekening"], f"No rekening meleset: {res}"
    assert "Budi" in res["fields"]["nama_nasabah"], f"Nama meleset: {res}"
    assert "2.500.000" in res["fields"]["nominal"], f"Nominal meleset: {res}"
    assert res["summary"]["tanggal_dokumen"] == "2026-04-12", f"Tanggal meleset: {res}"
    assert _clean_by_type("Rp 2,500,000", "CURRENCY") == "Rp 2.500.000"
    assert _clean_by_type("Rp 2,500,000.00", "CURRENCY") == "Rp 2.500.000"
    assert _clean_by_type("Rp 2.500.000,00", "CURRENCY") == "Rp 2.500.000"
    assert _clean_by_type("Rp 2.500.000,-", "CURRENCY") == "Rp 2.500.000"
    assert normalize_iso_date("31/02/2026") is None
    assert normalize_iso_date("29/02/2028") == "2028-02-29"
    print("OCR_SELFCHECK_OK:", res["fields"], "SUMMARY:", res["summary"])


if __name__ == "__main__":
    main()
