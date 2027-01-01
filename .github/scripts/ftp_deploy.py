#!/usr/bin/env python3
"""Upload the FreeNetly app code and public files to the server over FTP.

Local layout (made by the workflow):
  build/app/     -> FTP account root (for example /var/www/freenetly.com)
  build/public/  -> freenetly.com/ (the domain web root)

vendor/ is not uploaded. The installer at /install.php runs Composer to
install the PHP packages on the server.
"""

from __future__ import annotations

import ftplib
import os
import posixpath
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
PUBLIC_REMOTES = ["freenetly.com", "onenetly.com"]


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


def collect_local(root: Path, remote_base: str) -> dict[str, Path]:
    result: dict[str, Path] = {}
    if not root.is_dir():
        raise SystemExit(f"Missing folder: {root}")

    for dirpath, dirnames, filenames in os.walk(root):
        dirnames.sort()
        for filename in sorted(filenames):
            full = Path(dirpath) / filename
            if not full.is_file() or full.is_symlink():
                continue

            if filename == ".env" or (filename.startswith(".env.") and filename != ".env.example"):
                log(f"Skip local env file: {full.relative_to(root).as_posix()}")
                continue

            relative = full.relative_to(root).as_posix()
            result[join_remote(remote_base, relative)] = full

    return result


def ensure_directories(ftp: ftplib.FTP, dirs: set[str]) -> None:
    created: set[str] = set()

    def make(folder: str) -> None:
        if not folder or folder in created:
            return
        parent = posixpath.dirname(folder)
        if parent:
            make(parent)
        try:
            ftp.mkd(folder)
        except ftplib.error_perm as error:
            if not str(error).startswith("550"):
                raise
        created.add(folder)

    for folder in sorted(dirs, key=lambda item: (item.count("/"), item)):
        make(folder)


def main() -> int:
    if not SERVER or not USERNAME or not PASSWORD:
        log("Missing FTP_SERVER, FTP_USERNAME or FTP_PASSWORD.")
        return 1

    local_app = collect_local(APP_DIR, APP_REMOTE)
    local_public: dict[str, Path] = {}
    for remote in PUBLIC_REMOTES:
        local_public.update(collect_local(PUBLIC_DIR, remote))
    files = {**local_app, **local_public}

    if not files:
        log("Nothing to upload.")
        return 1

    log(f"Uploading {len(local_app)} app files and {len(local_public)} public files.")

    control = connect()
    try:
        dirs: set[str] = set()
        for remote in files:
            parent = posixpath.dirname(remote)
            while parent:
                dirs.add(parent)
                parent = posixpath.dirname(parent)
        ensure_directories(control, dirs)
        try:
            control.delete("onenetly.com/__diag_9f3a2b.php")
            log("Removed temporary diagnostic file.")
        except Exception:
            pass
    finally:
        try:
            control.quit()
        except Exception:  # noqa: BLE001
            pass

    state = threading.local()
    failed: list[str] = []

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

    def upload(item: tuple[str, Path]) -> tuple[str, str | None]:
        remote, local = item
        last_error = "unknown error"
        for attempt in range(3):
            try:
                ftp = get_conn()
                with local.open("rb") as handle:
                    ftp.storbinary("STOR " + remote, handle, blocksize=128 * 1024)
                return remote, None
            except Exception as error:  # noqa: BLE001
                last_error = str(error)
                drop_conn()
                time.sleep(1.5 * (attempt + 1))
        return remote, last_error

    started = time.time()
    done = 0
    total = len(files)

    with ThreadPoolExecutor(max_workers=WORKERS) as pool:
        futures = [pool.submit(upload, item) for item in files.items()]
        for future in as_completed(futures):
            remote, error = future.result()
            done += 1
            if error:
                failed.append(remote)
                log(f"FAILED {remote}: {error}")

    elapsed = max(0.001, time.time() - started)
    if failed:
        log(f"Deploy failed: {len(failed)} of {total} files were not uploaded.")
        return 1

    log(f"Deploy done: {total} files uploaded in {elapsed:.1f}s.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
