"""Compile the supplied workbook into portable Laravel seed data; never edit the workbook."""

from __future__ import annotations

import argparse
from collections import Counter
from datetime import date, datetime
from decimal import Decimal
from hashlib import sha256
from io import BytesIO
import json
from pathlib import Path
import re
import subprocess

import openpyxl


ROOT = Path(__file__).resolve().parents[1]
PHOTOS = {
    "RPX (A)": "rpx.png",
    "Rusunawa (B)": "rusunawa.png",
    "Pupera Putri (C)": "pupera_putri.png",
    "Menpera (D)": "menpera.png",
    "RMS (E)": "asrama_RMS.png",
    "Oren (F)": "asrama_oren.png",
    "Hijau (G)": "asrama_hijau.png",
    "Pupera Putera (H)": "pupera_putra.png",
    "Nakes": "rusun_nakes.webp",
    "ASN": "rusun_ASN.png",
}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def text(value):
    if value is None:
        return None
    if isinstance(value, (date, datetime)):
        return value.strftime("%Y-%m-%d")
    if isinstance(value, float) and value.is_integer():
        return str(int(value))
    return str(value).strip()


def building_name(value):
    name = re.sub(r"^(?:gedung(?:\s+asrama)?|asrama)\s+", "", text(value), flags=re.IGNORECASE)
    return "Asrama " + name


def unique(rows, keys, table):
    counts = Counter(tuple(row.get(key) for key in keys) for row in rows)
    duplicates = [key for key, count in counts.items() if count > 1]
    require(not duplicates, f"Duplicate {table} keys: {duplicates[:5]}")


def money(value):
    result = Decimal(str(value))
    require(result > 0, "A room price must be greater than zero")
    return format(result, ".2f")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--source", type=Path, default=ROOT / "Data_Seeder_Andalas_Residence.xlsx")
    parser.add_argument("--output", type=Path, default=ROOT / "database/seeders/data")
    args = parser.parse_args()
    raw = args.source.read_bytes()
    workbook = openpyxl.load_workbook(BytesIO(raw), read_only=True, data_only=False)
    data, sheet_counts = {}, {}
    for sheet in workbook:
        header = [text(cell.value) for cell in next(sheet.iter_rows())]
        rows = []
        for cells in sheet.iter_rows(min_row=2):
            if not any(cell.value is not None for cell in cells):
                continue
            require(not any(cell.data_type in {"f", "e"} for cell in cells), f"Formula/error requires review: {sheet.title}!{cells[0].row}")
            item = {key: cell.value for key, cell in zip(header, cells) if key}
            original_name = text(item.get("nama_gedung"))
            if original_name and text(item.get("lokasi_pengambilan_kunci")) == original_name:
                item["lokasi_pengambilan_kunci"] = building_name(original_name)
            for key in ["nama_gedung", "gedung_ref"]:
                if item.get(key) is not None:
                    item[key] = building_name(item[key])
            rows.append(item)
        data[sheet.title] = rows
        sheet_counts[sheet.title] = len(rows)

    result = {}
    result["role"] = [{"nama_role": text(row["nama_role"])} for row in data["role"]]
    result["jenis_client"] = [{"jenis": text(row["jenis"])} for row in data["jenis_client"]]
    roles = {row["nama_role"] for row in result["role"]}
    categories = {row["jenis"] for row in result["jenis_client"]}
    users = []
    for row in data["pengguna"]:
        item = {key: text(row.get(key)) for key in ["role_ref", "nama_lengkap", "email", "no_hp", "username", "password_awal"]}
        item["status_aktif"] = int(row["status_aktif"])
        require(item["role_ref"] in roles, "Unknown account role")
        require(bool(re.fullmatch(r"[0-9]{11,13}", item["no_hp"] or "")), f"Invalid phone for {item['email']}")
        require(len(item["password_awal"] or "") >= 8, "An initial password is too short")
        require(item["status_aktif"] in {0, 1}, "Invalid account active flag")
        users.append(item)
    unique(users, ["email"], "pengguna.email")
    unique(users, ["username"], "pengguna.username")
    existing = args.output / "pengguna.json"
    request = {"users": users, "existing": json.loads(existing.read_text(encoding="utf-8")) if existing.exists() else []}
    hashed = subprocess.run(["php", str(ROOT / "tools/hash-seed-passwords.php")], input=json.dumps(request), text=True, capture_output=True, check=True)
    result["pengguna"] = json.loads(hashed.stdout)
    user_roles = {row["email"]: row["role_ref"] for row in users}

    result["client"] = []
    for row in data["client"]:
        item = {key: text(row.get(key)) for key in ["pengguna_ref", "jenis_client_ref", "nomor_identitas", "pekerjaan", "jenis_kelamin", "alamat_asal"]}
        item["status_KIPK"] = int(row["status_KIPK"])
        require(user_roles.get(item["pengguna_ref"]) == "Client", "Client profile must reference a Client account")
        require(item["jenis_client_ref"] in categories, "Unknown Client category")
        require(bool(re.fullmatch(r"[0-9]+", item["nomor_identitas"] or "")), "Invalid Client identity")
        require(item["jenis_kelamin"] in {"laki-laki", "perempuan"}, "Invalid Client gender")
        require(item["status_KIPK"] == int(item["jenis_client_ref"] == "Maba Lokal KIP-K"), "KIP-K flag and Client category differ")
        result["client"].append(item)

    result["gedung"] = []
    for row in data["gedung"]:
        item = {key: text(row.get(key)) for key in ["nama_gedung", "jenis_penghuni", "lokasi_pengambilan_kunci", "keterangan"]}
        item.update(jumlah_lantai=int(row["jumlah_lantai"]), jumlah_kamar=int(row["jumlah_kamar"]))
        coordinate = text(row.get("latitude, longitude"))
        if coordinate:
            pair = coordinate.split(",")
            require(len(pair) == 2, f"Invalid coordinates for {item['nama_gedung']}")
            lat, lng = map(lambda value: Decimal(value.strip()), pair)
            require(abs(lat) <= 90 and abs(lng) <= 180, "Coordinates outside valid range")
            item.update(latitude=format(lat, ".7f"), longitude=format(lng, ".7f"))
        else:
            item.update(latitude=None, longitude=None)
        photo = text(row.get("foto")) or PHOTOS.get(item["nama_gedung"].removeprefix("Asrama "))
        if photo:
            photo = Path(photo.replace("\\", "/")).name
            require((ROOT / "resources/images/gedung" / photo).is_file(), f"Building photo not found: {photo}")
        item["foto"] = f"gedung/{photo}" if photo else None
        require(item["jenis_penghuni"] in {"putra", "putri", "campuran"}, "Invalid building gender")
        require(1 <= item["jumlah_lantai"] <= 20, "Invalid floor count")
        result["gedung"].append(item)
    buildings = {row["nama_gedung"]: row for row in result["gedung"]}

    result["gedung_jenis_client"] = []
    for row in data["gedung_jenis_client"]:
        item = {key: text(row[key]) for key in ["gedung_ref", "jenis_client_ref"]}
        require(item["gedung_ref"] in buildings and item["jenis_client_ref"] in categories, "Invalid building/category reference")
        result["gedung_jenis_client"].append(item)

    result["tipe_kamar"] = []
    for row in data["tipe_kamar"]:
        item = {key: text(row.get(key)) for key in ["konfigurasi_ref", "gedung_ref", "nama_tipe", "satuan_tarif", "deskripsi"]}
        item.update(kapasitas=int(row["kapasitas"]), tarif=money(row["tarif"]))
        require(item["gedung_ref"] in buildings, "Unknown building in room configuration")
        require(item["nama_tipe"] in {"Premium", "Medium", "Standar", "Umum", "Umum VIP"}, "Unknown room type")
        require(item["satuan_tarif"] in {"tahun", "bulan", "hari"} and 1 <= item["kapasitas"] <= 20, "Invalid room configuration")
        result["tipe_kamar"].append(item)
    configs = {row["konfigurasi_ref"]: row for row in result["tipe_kamar"]}

    result["kamar"] = []
    for row in data["kamar"]:
        item = {key: text(row[key]) for key in ["gedung_ref", "konfigurasi_ref", "nomor_kamar", "status_kamar"]}
        item["lantai"] = int(row["lantai"])
        require(item["konfigurasi_ref"] in configs, "Unknown room configuration")
        require(configs[item["konfigurasi_ref"]]["gedung_ref"] == item["gedung_ref"], "Room and type buildings differ")
        require(1 <= item["lantai"] <= buildings[item["gedung_ref"]]["jumlah_lantai"], "Room floor exceeds building floors")
        require(item["status_kamar"] in {"tersedia", "perbaikan", "dalam_perbaikan", "penuh"}, "Invalid room status")
        result["kamar"].append(item)
    rooms = {(row["gedung_ref"], row["nomor_kamar"]): row for row in result["kamar"]}
    counts = Counter(row["gedung_ref"] for row in result["kamar"])
    require(all(counts[name] == row["jumlah_kamar"] for name, row in buildings.items()), "Building room totals differ from room rows")

    result["bed"] = []
    for row in data["bed"]:
        item = {key: text(row[key]) for key in ["gedung_ref", "nomor_kamar_ref", "status_operasional"]}
        item["nomor_bed"] = int(row["nomor_bed"])
        room = rooms.get((item["gedung_ref"], item["nomor_kamar_ref"]))
        require(room is not None, "Unknown room in bed data")
        require(1 <= item["nomor_bed"] <= configs[room["konfigurasi_ref"]]["kapasitas"], "Bed exceeds room capacity")
        require(item["status_operasional"] in {"layak", "perbaikan", "nonaktif"}, "Invalid bed operational status")
        result["bed"].append(item)
    require(len(result["bed"]) == sum(configs[row["konfigurasi_ref"]]["kapasitas"] for row in result["kamar"]), "Bed rows differ from total room capacity")

    result["fasilitas_master"] = []
    for row in data["fasilitas_master"]:
        item = {key: text(row.get(key)) for key in ["nama_fasilitas", "kondisi", "lingkup"]}
        item["aktif"] = int(row["aktif"])
        require(item["lingkup"] in {"kamar", "gedung"}, "Invalid facility scope")
        result["fasilitas_master"].append(item)
    masters = {(row["nama_fasilitas"], row["lingkup"]) for row in result["fasilitas_master"]}
    result["fasilitas_terpasang"] = []
    for row in data["fasilitas_terpasang"]:
        item = {key: text(row.get(key)) for key in ["nama_fasilitas", "gedung_ref", "nomor_kamar_ref", "fasilitas_acuan_ref", "kondisi", "lingkup"]}
        item["aktif"] = int(row["aktif"])
        require((item["gedung_ref"], item["nomor_kamar_ref"]) in rooms, "Invalid room facility reference")
        require((item["fasilitas_acuan_ref"], item["lingkup"]) in masters, "Unknown room facility master")
        result["fasilitas_terpasang"].append(item)
    outside = {}
    for row in data["fasilitas_luar_review"]:
        building, room, name = map(lambda key: text(row[key]), ["gedung_ref", "nomor_kamar_ref", "nama_fasilitas"])
        require((building, room) in rooms and (name, "gedung") in masters, "Unknown shared facility reference")
        outside[(building, name)] = {"nama_fasilitas": name, "gedung_ref": building, "nomor_kamar_ref": None, "fasilitas_acuan_ref": name, "kondisi": "Baik", "lingkup": "gedung", "aktif": 1}
    result["fasilitas_terpasang"].extend(outside.values())

    result["jenis_berkas"] = [{"nama_berkas": text(row["nama_berkas"])} for row in data["jenis_berkas"]]
    result["periode_pendaftaran"] = []
    for row in data["periode_pendaftaran"]:
        item = {key: text(row[key]) for key in ["nama_periode", "tahun_akademik", "tanggal_buka", "tanggal_tutup", "status"]}
        legacy_categories = row.get("kategori_client")
        if legacy_categories not in (None, ""):
            legacy_categories = json.loads(legacy_categories) if isinstance(legacy_categories, str) else legacy_categories
            require(isinstance(legacy_categories, list) and len(legacy_categories) == 2 and set(legacy_categories) == {"kipk", "reguler"},
                    "Category-specific historical periods require review")
        opening, closing = (datetime.strptime(item[key], "%Y-%m-%d").date() for key in ["tanggal_buka", "tanggal_tutup"])
        require(opening <= closing and item["status"] in {"dibuka", "ditutup"}, "Invalid registration period")
        result["periode_pendaftaran"].append(item)

    result["tarif_hunian"] = []
    units = {"tahun": "tahun_orang", "bulan": "bulan_orang", "hari": "hari"}
    for row in data["tarif_hunian"]:
        item = {key: text(row[key]) for key in ["gedung_ref", "konfigurasi_ref", "kategori_tarif", "satuan_tarif"]}
        require(item["konfigurasi_ref"] in configs and configs[item["konfigurasi_ref"]]["gedung_ref"] == item["gedung_ref"], "Invalid price configuration")
        require(item["satuan_tarif"] in units, "Invalid price unit")
        item.update(satuan_tarif=units[item["satuan_tarif"]], nominal=money(row["nominal"]))
        result["tarif_hunian"].append(item)

    keys = {"role": ["nama_role"], "jenis_client": ["jenis"], "client": ["pengguna_ref"], "gedung": ["nama_gedung"], "gedung_jenis_client": ["gedung_ref", "jenis_client_ref"], "tipe_kamar": ["konfigurasi_ref"], "kamar": ["gedung_ref", "nomor_kamar"], "bed": ["gedung_ref", "nomor_kamar_ref", "nomor_bed"], "fasilitas_master": ["nama_fasilitas", "lingkup"], "fasilitas_terpasang": ["gedung_ref", "nomor_kamar_ref", "nama_fasilitas"], "jenis_berkas": ["nama_berkas"], "periode_pendaftaran": ["nama_periode", "tahun_akademik"], "tarif_hunian": ["gedung_ref", "konfigurasi_ref", "kategori_tarif", "satuan_tarif"]}
    for table, fields in keys.items():
        unique(result[table], fields, table)
    result["manifest"] = {
        "source": args.source.name, "sha256": sha256(raw).hexdigest(), "sheets": sheet_counts,
        "counts": {name: len(rows) for name, rows in result.items()},
        "normalization": ["Lookup refs resolve to existing foreign keys; no new database columns.", "Building names and references use one Asrama prefix; legacy aliases retain their building IDs.", "Google Maps coordinates split into existing latitude/longitude columns.", "Year/month prices use existing tahun_orang/bulan_orang keys; amounts are unchanged.", f"{len(data['fasilitas_luar_review'])} shared bathroom references are consolidated into {len(outside)} building facilities.", "Source annotations and lookup-only columns are not inserted into database columns.", "Initial passwords are compiled to bcrypt hashes; original workbook is unchanged."],
    }
    args.output.mkdir(parents=True, exist_ok=True)
    for name, content in result.items():
        target = args.output / f"{name}.json"
        temporary = target.with_suffix(".json.tmp")
        temporary.write_text(json.dumps(content, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        temporary.replace(target)
    print(json.dumps(result["manifest"], indent=2))


if __name__ == "__main__":
    main()
