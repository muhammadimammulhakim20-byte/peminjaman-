#!/usr/bin/env python3
"""
Rekap bulanan peminjaman alat jaringan (Python).

Membaca data langsung dari database MariaDB, mencetak ringkasan di terminal,
lalu menyimpannya ke file CSV.

Pemakaian:
    python3 rekap.py                    # bulan ini
    python3 rekap.py --bulan 2026-11    # bulan tertentu
    python3 rekap.py --out /tmp/rekap.csv

Kebutuhan (Debian 10):
    sudo apt install python3-pymysql

Kredensial database dibaca otomatis dari ../includes/config.php
(atau dari environment DB_HOST, DB_NAME, DB_USER, DB_PASS).
"""
import argparse
import csv
import os
import re
import sys
from datetime import date, datetime

try:
    import pymysql
except ImportError:
    sys.exit("Modul pymysql belum ada. Jalankan: sudo apt install python3-pymysql")

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
CONFIG_PHP = os.path.join(BASE_DIR, "..", "includes", "config.php")


def baca_config():
    """Ambil DB_HOST/DB_NAME/DB_USER/DB_PASS dari config.php, lalu timpa dengan environment."""
    cfg = {"DB_HOST": "localhost", "DB_NAME": "peminjaman_db", "DB_USER": "", "DB_PASS": ""}
    try:
        with open(CONFIG_PHP, encoding="utf-8") as f:
            for key, val in re.findall(r"define\(\s*'(DB_\w+)'\s*,\s*'([^']*)'\s*\)", f.read()):
                cfg[key] = val
    except OSError:
        pass
    for key in cfg:
        if os.environ.get(key):
            cfg[key] = os.environ[key]
    return cfg


def rentang_bulan(teks):
    """Kembalikan (awal, awal_bulan_berikutnya) dari teks 'YYYY-MM'."""
    if teks:
        try:
            awal = datetime.strptime(teks, "%Y-%m").date()
        except ValueError:
            sys.exit("Format --bulan harus YYYY-MM, contoh: 2026-11")
    else:
        hari_ini = date.today()
        awal = date(hari_ini.year, hari_ini.month, 1)
    if awal.month == 12:
        akhir = date(awal.year + 1, 1, 1)
    else:
        akhir = date(awal.year, awal.month + 1, 1)
    return awal, akhir


def cetak_tabel(judul, header, baris):
    print("\n== %s ==" % judul)
    if not baris:
        print("(tidak ada data)")
        return
    lebar = [len(str(h)) for h in header]
    for b in baris:
        for i, v in enumerate(b):
            lebar[i] = max(lebar[i], len(str(v)))
    garis = "  ".join("-" * w for w in lebar)
    print("  ".join(str(h).ljust(lebar[i]) for i, h in enumerate(header)))
    print(garis)
    for b in baris:
        print("  ".join(str(v).ljust(lebar[i]) for i, v in enumerate(b)))


def main():
    ap = argparse.ArgumentParser(description="Rekap bulanan peminjaman alat jaringan")
    ap.add_argument("--bulan", help="Bulan rekap, format YYYY-MM (default: bulan ini)")
    ap.add_argument("--out", help="Nama file CSV hasil (default: rekap-YYYY-MM.csv)")
    args = ap.parse_args()

    awal, akhir = rentang_bulan(args.bulan)
    label = awal.strftime("%Y-%m")
    out_file = args.out or "rekap-%s.csv" % label

    cfg = baca_config()
    try:
        conn = pymysql.connect(
            host=cfg["DB_HOST"], user=cfg["DB_USER"], password=cfg["DB_PASS"],
            database=cfg["DB_NAME"], charset="utf8mb4",
            cursorclass=pymysql.cursors.DictCursor,
        )
    except pymysql.MySQLError as ex:
        sys.exit("Gagal terhubung ke database: %s" % ex)

    with conn:
        with conn.cursor() as cur:
            cur.execute(
                """SELECT b.nama AS barang,
                          COUNT(DISTINCT p.id)              AS jumlah_transaksi,
                          SUM(i.jumlah)                     AS total_unit,
                          COUNT(DISTINCT CASE WHEN p.status = 'Dipinjam' THEN p.id END) AS belum_kembali
                   FROM peminjaman p
                   JOIN peminjaman_item i ON i.peminjaman_id = p.id
                   JOIN barang b ON b.id = i.barang_id
                   WHERE p.tanggal_pinjam >= %s AND p.tanggal_pinjam < %s
                   GROUP BY b.id, b.nama
                   ORDER BY jumlah_transaksi DESC, b.nama""",
                (awal, akhir),
            )
            per_barang = cur.fetchall()

            cur.execute(
                """SELECT p.kelas,
                          COUNT(*)                   AS jumlah_transaksi,
                          SUM(p.status = 'Dipinjam') AS belum_kembali
                   FROM peminjaman p
                   WHERE p.tanggal_pinjam >= %s AND p.tanggal_pinjam < %s
                   GROUP BY p.kelas
                   ORDER BY jumlah_transaksi DESC, p.kelas""",
                (awal, akhir),
            )
            per_kelas = cur.fetchall()

    tabel_barang = [
        (r["barang"], int(r["jumlah_transaksi"]), int(r["total_unit"]), int(r["belum_kembali"]))
        for r in per_barang
    ]
    tabel_kelas = [
        (r["kelas"], int(r["jumlah_transaksi"]), int(r["belum_kembali"])) for r in per_kelas
    ]

    print("REKAP PEMINJAMAN BULAN %s" % label)
    cetak_tabel("Per Barang", ["Barang", "Transaksi", "Total Unit", "Belum Kembali"], tabel_barang)
    cetak_tabel("Per Kelas", ["Kelas", "Transaksi", "Belum Kembali"], tabel_kelas)

    with open(out_file, "w", newline="", encoding="utf-8-sig") as f:
        w = csv.writer(f, delimiter=";")
        w.writerow(["REKAP PEMINJAMAN", label])
        w.writerow([])
        w.writerow(["PER BARANG"])
        w.writerow(["Barang", "Transaksi", "Total Unit", "Belum Kembali"])
        w.writerows(tabel_barang)
        w.writerow([])
        w.writerow(["PER KELAS"])
        w.writerow(["Kelas", "Transaksi", "Belum Kembali"])
        w.writerows(tabel_kelas)

    print("\nFile CSV disimpan: %s" % os.path.abspath(out_file))


if __name__ == "__main__":
    main()
