"""Allowlisted release payload; production environment/storage are never copied."""

import hashlib
import io
import json
import os
import re
import shutil
import stat
import subprocess
import sys
import time
import zipfile
from pathlib import Path, PurePosixPath

UNITS = ("app", "bootstrap", "config", "database/migrations", "database/seeders", "database/factories", "resources", "routes", "vendor",
         "artisan", "composer.json", "composer.lock")


def safe_path(name):
    path = PurePosixPath(name)
    if not name or path.is_absolute() or ".." in path.parts or "\\" in name or ":" in name or any(c in name for c in "\x00\r\n"):
        raise ValueError("Unsafe payload path")
    return path


def extract_artifact(data, destination):
    if destination.exists():
        raise ValueError("Artifact destination must be new")
    with zipfile.ZipFile(io.BytesIO(data)) as archive:
        if sum(item.file_size for item in archive.infolist()) > 512 * 1024 * 1024:
            raise ValueError("Artifact expansion exceeds limit")
        seen = set()
        for item in archive.infolist():
            name = str(safe_path(item.filename))
            if name in seen or stat.S_ISLNK(item.external_attr >> 16):
                raise ValueError("Duplicate artifact path or symlink")
            seen.add(name)
        destination.mkdir(parents=True)
        archive.extractall(destination)


def validate_build(root):
    root = root.resolve()
    manifest = json.loads((root / "manifest.json").read_text(encoding="utf-8"))
    for key in ("resources/css/app.css", "resources/js/app.js"):
        if not isinstance(manifest.get(key), dict) or not manifest[key].get("isEntry"):
            raise ValueError("Vite entrypoint missing")
    for entry in manifest.values():
        references = [entry["file"], *entry.get("css", []), *entry.get("assets", [])]
        for reference in references:
            path = root.joinpath(*safe_path(reference).parts)
            if not path.resolve().is_relative_to(root) or not path.is_file() or path.is_symlink() or path.stat().st_size == 0:
                raise ValueError("Invalid or missing Vite asset")
        for key in [*entry.get("imports", []), *entry.get("dynamicImports", [])]:
            if key not in manifest:
                raise ValueError("Vite import is missing")
    for path in root.rglob("*"):
        if path.is_symlink() or path.suffix.lower() in (".php", ".phtml", ".phar") or path.name.startswith(".env"):
            raise ValueError("Unexpected executable or environment in Vite artifact")
    return manifest


def static_public(name):
    return name in ("favicon.ico", "robots.txt") or name.startswith("images/")


def build_payload(workspace, artifact, destination, sha):
    if not re.fullmatch(r"[0-9a-f]{40}", sha) or destination.exists():
        raise ValueError("Invalid SHA or existing payload destination")
    validate_build(artifact)
    baseline = os.environ.get("DELIVERY_PHP_BASELINE", "8.2")
    if baseline not in ("8.2", "8.3"):
        raise ValueError("Unsupported confirmed PHP baseline")
    subprocess.run(["git", "diff", "--exit-code", "--quiet", "HEAD", "--"], cwd=workspace, check=True)
    tracked = subprocess.check_output(["git", "ls-files", "-z"], cwd=workspace).decode("utf-8").split("\x00")
    app = destination / "laravel"
    app.mkdir(parents=True)
    public_files = []

    def copy(source, target):
        if source.is_symlink() or not source.resolve().is_relative_to(workspace.resolve()):
            raise ValueError("Source symlink is not allowed")
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(source, target)

    for name in filter(None, tracked):
        safe_path(name)
        if any(name == unit or name.startswith(unit + "/") for unit in UNITS if unit != "vendor"):
            if name.startswith("bootstrap/cache/") and name != "bootstrap/cache/.gitignore":
                continue
            copy(workspace / name, app / name)
        elif name.startswith("public/") and static_public(name[7:]):
            public_files.append(name[7:])
            copy(workspace / name, destination / "public-static" / name[7:])
    for source in (workspace / "vendor").rglob("*"):
        if source.is_symlink():
            raise ValueError("Vendor symlink is not allowed")
        if source.is_file():
            copy(source, app / source.relative_to(workspace))
    shutil.copytree(artifact, destination / "public-build")
    for unit in UNITS:
        if not (app / unit).exists():
            raise ValueError("Missing release unit: " + unit)
    migration_hashes = {p.stem: hashlib.sha256(p.read_bytes()).hexdigest()
                        for p in (app / "database/migrations").glob("*.php")}
    files = sorted(p for p in destination.rglob("*") if p.is_file())
    total = sum(p.stat().st_size for p in files)
    if total > 1024 * 1024 * 1024:
        raise ValueError("Release is unexpectedly larger than 1 GiB")
    checksums = "".join(hashlib.sha256(p.read_bytes()).hexdigest() + "  " + p.relative_to(destination).as_posix() + "\n" for p in files)
    # Digest exactly the bytes written, including when local tests run on Windows.
    (destination / "FILES.sha256").write_bytes(checksums.encode("utf-8"))
    lock = json.loads((app / "composer.lock").read_text(encoding="utf-8"))
    extensions = {key[4:] for package in lock["packages"] for key in package.get("require", {}) if key.startswith("ext-")}
    metadata = {"sha": sha, "bytes": total, "public_files": sorted(public_files),
                "entries": sum(1 for _ in destination.rglob("*")) + 2,
                "migration_hashes": migration_hashes, "php_baseline": baseline,
                "required_extensions": sorted(extensions | {"pdo_mysql"}),
                "midtrans_config_hash": hashlib.sha256((app / "config/midtrans.php").read_bytes()).hexdigest(),
                "files_digest": hashlib.sha256(checksums.encode("utf-8")).hexdigest()}
    database_plan = os.environ.get("DELIVERY_DATABASE_PLAN", "none")
    if database_plan != "none":
        approved = {'2026_12_13_000002_remove_period_category_json': '5eba0665eb47825a5967833066e18789998514eeac519c4b69523eca40a131c5', '2026_12_14_000001_remove_registration_room_allocation': 'c66cdca69445943a1543d40a32732a18e34c26596591c427af34f9ea92a2191d', '2026_12_14_000002_separate_housing_plans_and_handover': '3a2403db8e30a94ce9ed7fb30099d5dc34dc70fbf7ca4415f3c836875c10c680', '2026_12_14_000003_add_housing_unit_snapshot': '5a4347171a3e321ed4801a2f14b343f12cefdd94d11556bd32a9e8aae6a9f822', '2026_12_14_000004_separate_facility_types_and_inventory': '5796a8cb9fd7450ad0df302767d648bfca5766b37a6ed4db5656d6be2ff3736e', '2026_12_14_000005_remove_room_type_price': '3f560adcc5b5faeccf2ef74f8a2a437f5bf3bdd1dd6ad9afdbebd199325c7d9c'}
        checked = os.environ.get("DELIVERY_WRITERS_CHECKED_AT", "")
        if (database_plan != "housing-20261214" or os.environ.get("DELIVERY_WRITERS_CONFIRMED") != "true"
                or not re.fullmatch(r"[0-9]{10}", checked) or not 0 <= time.time() - int(checked) <= 900
                or any(migration_hashes.get(k) != v for k, v in approved.items())):
            raise ValueError("Exact migration plan and fresh writer confirmation required")
        metadata["database_plan"] = {"id": database_plan, "migration_hashes": approved,
            "writers_confirmed": True, "writers_checked_at": int(checked),
            "web_max_execution_time": 300, "web_max_input_time": 240}
    (destination / "metadata.json").write_text(json.dumps(metadata), encoding="utf-8")
    print(f"Release assembled: {len(files)} managed files, {total} bytes; no environment or uploads.")


if __name__ == "__main__":
    try:
        build_payload(Path.cwd(), Path(sys.argv[1]), Path(sys.argv[2]), os.environ["GITHUB_SHA"])
    except (ValueError, KeyError, OSError) as error:
        print("Payload rejected:", error)
        raise SystemExit(1)
