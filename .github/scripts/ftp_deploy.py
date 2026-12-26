#!/usr/bin/env python3
"""Upload the OneNetly build to the server over FTP.

Local layout (made by the workflow):
  build/app/     -> FTP account root (for example /var/www/onenetly.com)
  build/public/  -> public_html/

Only changed files are uploaded after the first run. Code files (everything
except vendor/) and public files are always uploaded. Files in vendor/ are
uploaded when they are new, when their size changed, or when composer.lock
changed since the last deploy.
"""

from __future__ import annotations

import ftplib
import hashlib
import io
import json
import os
import posixpath
import re
import sys
import threading
import time
from concurrent.futures import ThreadPoolExecutor, as_completed
from pathlib import Path

SERVER = os.environ.get("FTP_SERVER", "").strip()
PORT = int(os.environ.get("FTP_PORT", "21") or "21")
USERNAME = os.environ.get("FTP_USERNAME", "")
PASSWORD = os.environ.get("FTP_PASSWORD", "")
WORKERS = max(1, min(16, int(os.environ.get("FTP_WORKERS", "10") or "10")))

APP_DIR = Path(os.environ.get("APP_DIR", "build/app"))
PUBLIC_DIR = Path(os.environ.get("PUBLIC_DIR", "build/public"))
APP_REMOTE = ""
PUBLIC_REMOTE = "public_html"
META_NAME = ".deploy-meta.json"

UPLOADED = 0
LOCK = threading.Lock()


def log(message: str) -> None:
    print(message, flush=True)


def connect() -> ftplib.FTP:
    ftp = ftplib.FTP()
    ftp.connect(SERVER, PORT, timeout=60)
    ftp.login(USERNAME, PASSWORD)
    ftp.set_pasv(True)
    ftp.voidcmd("TYPE I")
    return ftp


def join_remote(base: str, name: str) -> str:
    if not base:
        return name
    return base.rstrip("/") + "/" + name


def parse_list_line(line: str) -> tuple[str, str, int | None] | None:
    """Parse one Unix 'ls -l' line into (name, type, size)."""
    parts = line.split(None, 8)
    if len(parts) < 9:
        return None

    perms, size, name = parts[0], parts[4], parts[8]
    if perms.startswith("d"):
        kind = "dir"
    elif perms.startswith("-"):
        kind = "file"
    else:
        return None

    if name in (".", ".."):
        return None

    # 'ls -l' shows "name -> target" for symlinks; perms starts with 'l' there.
    return name, kind, int(size) if size.isdigit() else None


def list_remote(ftp: ftplib.FTP, path: str = "") -> tuple[dict[str, int | None], set[str]]:
    """Return ({remote file path: size}, {remote dir path})."""
    files: dict[str, int | None] = {}
    dirs: set[str] = set()

    def walk(folder: str) -> None:
        entries: list[tuple[str, str, int | None]] = []

        try:
            for name, facts in ftp.mlsd(folder or None):
                if name in (".", ".."):
                    continue
                kind = facts.get("type", "")
                size_raw = facts.get("size")
                size = int(size_raw) if size_raw and size_raw.isdigit() else None
                entries.append((name, kind, size))
        except ftplib.error_perm as error:
            text = str(error)
            if folder and text.startswith("550"):
                return  # Folder does not exist yet.
            entries = []

            def add_line(line: str) -> None:
                parsed = parse_list_line(line)
                if parsed:
                    entries.append(parsed)

            try:
                ftp.retrlines("LIST " + folder if folder else "LIST", add_line)
            except ftplib.error_perm as list_error:
                if folder and str(list_error).startswith("550"):
                    return
                raise

        for name, kind, size in entries:
            full = join_remote(folder, name)
            if kind == "dir":
                dirs.add(full)
                walk(full)
            elif kind == "file":
                files[full] = size

    walk(path)
    return files, dirs


def fetch_meta() -> dict:
    try:
        ftp = connect()
    except Exception as error:  # noqa: BLE001
        raise SystemExit(f"Cannot connect to the FTP server: {error}")

    try:
        buffer = io.BytesIO()
        try:
            ftp.retrbinary("RETR " + (APP_REMOTE + "/" if APP_REMOTE else "") + META_NAME, buffer.write)
        except ftplib.all_errors:
            return {}

        try:
            data = json.loads(buffer.getvalue().decode("utf-8"))
            return data if isinstance(data, dict) else {}
        except (ValueError, UnicodeDecodeError):
            return {}
    finally:
        try:
            ftp.quit()
        except Exception:  # noqa: BLE001
            pass


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def collect_local(root: Path, remote_base: str, prefix: str = "") -> dict[str, tuple[Path, int]]:
    result: dict[str, tuple[Path, int]] = {}
    if not root.is_dir():
        raise SystemExit(f"Missing folder: {root}")

    for dirpath, dirnames, filenames in os.walk(root):
        dirnames.sort()
        for filename in sorted(filenames):
            full = Path(dirpath) / filename
            if not full.is_file() or full.is_symlink():
                continue
            relative = full.relative_to(root).as_posix()
            name = full.name

            # Never upload local environment files.
            if name == ".env" or (name.startswith(".env.") and name != ".env.example"):
                log(f"Skip local env file: {relative}")
                continue
            if name == META_NAME:
                continue

            result[join_remote(remote_base, relative)] = (full, full.stat().st_size)
    return result


def ensure_directories(ftp: ftplib.FTP, dirs: set[str]) -> None:
    for folder in sorted(dirs, key=lambda item: (item.count("/"), item)):
        parent = posixpath.dirname(folder)
        if parent and parent not in created:
            ensure_directories(ftp, {parent})
        try:
            ftp.mkd(folder)
        except ftplib.error_perm as error:
            if not str(error).startswith("550"):
                raise
        created.add(folder)


created: set[str] = set()


def upload_all(tasks: list[tuple[str, Path, str]]) -> list[str]:
    """tasks: (remote path, local path, display name). Returns failed names."""
    failed: list[str] = []
    total = len(tasks)
    if total == 0:
        return failed

    state = threading.local()

    def get_conn() -> ftplib.FTP:
        ftp = getattr(state, "ftp", None)
        if ftp is None:
            ftp = connect()
            state.ftp = ftp
        return ftp

    def drop_conn() -> None:
        ftp = getattr(state, "ftp", None)
        state.ftp = None
        if ftp is not None:
            try:
                ftp.close()
            except Exception:  # noqa: BLE001
                pass

    def upload(task: tuple[str, Path, str]) -> tuple[str, str | None]:
        remote, local, display = task
        last_error = "unknown error"
        for attempt in range(3):
            try:
                ftp = get_conn()
                with local.open("rb") as handle:
                    ftp.storbinary("STOR " + remote, handle, blocksize=128 * 1024)
                return display, None
            except Exception as error:  # noqa: BLE001
                last_error = str(error)
                drop_conn()
                time.sleep(1.5 * (attempt + 1))
        return display, last_error

    started = time.time()
    done = 0

    with ThreadPoolExecutor(max_workers=WORKERS) as pool:
        futures = [pool.submit(upload, task) for task in tasks]
        for future in as_completed(futures):
            display, error = future.result()
            done += 1
            with LOCK:
                if error:
                    failed.append(display)
                    log(f"FAILED {display}: {error}")
                elif done % 100 == 0 or done == total:
                    elapsed = max(0.001, time.time() - started)
                    log(f"Uploaded {done}/{total} files ({done / elapsed:.1f} files/s)")

    return failed


def main() -> int:
    if not SERVER or not USERNAME or not PASSWORD:
        log("Missing FTP_SERVER, FTP_USERNAME or FTP_PASSWORD.")
        return 1

    composer_lock = APP_DIR / "composer.lock"
    lock_hash = sha256_file(composer_lock) if composer_lock.is_file() else ""

    meta = fetch_meta()
    vendor_reset = meta.get("composer_lock") != lock_hash
    if meta and vendor_reset:
        log("composer.lock changed since the last deploy: all vendor files go up.")
    elif not meta:
        log("No deploy record on the server yet: first deploy.")

    local_app = collect_local(APP_DIR, APP_REMOTE)
    local_public = collect_local(PUBLIC_DIR, PUBLIC_REMOTE)

    control = connect()
    try:
        remote_files, remote_dirs = list_remote(control)
    finally:
        try:
            control.quit()
        except Exception:  # noqa: BLE001
            pass

    log(f"Local: {len(local_app)} app files, {len(local_public)} public files. Remote: {len(remote_files)} files.")

    uploads: list[tuple[str, Path, str]] = []
    stats = {"new": 0, "changed": 0, "skipped": 0}

    for remote, (local, size) in local_app.items():
        relative = remote
        in_vendor = relative.startswith("vendor/")
        remote_size = remote_files.get(remote)

        if remote_size is None:
            uploads.append((remote, local, relative))
            stats["new"] += 1
        elif not in_vendor:
            # Code, config, routes, views, migrations: always replace.
            uploads.append((remote, local, relative))
            stats["changed"] += 1
        elif vendor_reset or remote_size != size:
            uploads.append((remote, local, relative))
            stats["changed"] += 1
        else:
            stats["skipped"] += 1

    for remote, (local, _size) in local_public.items():
        # Public files are few; always replace so changes with the same size go up too.
        uploads.append((remote, local, remote))
        if remote_files.get(remote) is None:
            stats["new"] += 1
        else:
            stats["changed"] += 1

    log(f"Plan: {stats['new']} new, {stats['changed']} replace, {stats['skipped']} unchanged.")

    needed_dirs: set[str] = set()
    for remote, _local, _display in uploads:
        parent = posixpath.dirname(remote)
        while parent:
            if parent not in remote_dirs and parent not in needed_dirs:
                needed_dirs.add(parent)
            parent = posixpath.dirname(parent)

    if needed_dirs:
        control = connect()
        try:
            ensure_directories(control, needed_dirs)
        finally:
            try:
                control.quit()
            except Exception:  # noqa: BLE001
                pass
        log(f"Created {len(needed_dirs)} folders.")

    failed = upload_all(uploads)
    if failed:
        log(f"Deploy failed: {len(failed)} files could not be uploaded.")
        return 1

    # Save the deploy record only after all files are on the server.
    record = {
        "deployed_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "composer_lock": lock_hash,
        "app_files": len(local_app),
        "public_files": len(local_public),
    }
    control = connect()
    try:
        payload = io.BytesIO(json.dumps(record, indent=2).encode("utf-8"))
        control.storbinary("STOR " + (APP_REMOTE + "/" if APP_REMOTE else "") + META_NAME, payload)
    finally:
        try:
            control.quit()
        except Exception:  # noqa: BLE001
            pass

    log(f"Deploy done: {len(uploads)} files uploaded, {stats['skipped']} unchanged files skipped.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
