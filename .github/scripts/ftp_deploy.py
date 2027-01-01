#!/usr/bin/env python3
"""Upload the FreeNetly app code and public files to the server over FTP.

Local layout (made by the workflow):
  build/app/     -> FTP account root (/home/slrvsmdxhw on Spaceship)
  build/public/  -> freenetly.com/ (the live web root folder)

vendor/ is not uploaded. The installer at /install.php runs Composer to
install the PHP packages on the server.

The deploy also removes stale app files and old public folders, so the server
matches the current repo layout.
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
PUBLIC_REMOTE = "freenetly.com"

# Folders and files on the server that are not part of the current app.
STALE_DIRS = ("onenetly.com", "public", "public_html")
STALE_FILES = ("LAUNCH.md", "vendor.zip")

# App folders that must contain only files from the current build.
APP_CLEAN_DIRS = ("app", "bootstrap", "config", "database", "resources", "routes")
APP_PRESERVE_PREFIXES = ("bootstrap/cache/",)
WEB_PRESERVE_PREFIXES = (".well-known/",)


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


def list_remote(ftp: ftplib.FTP, path: str) -> list[tuple[str, bool]]:
    """Return (name, is_dir) entries for a remote folder."""
    try:
        entries: list[tuple[str, bool]] = []
        for name, facts in ftp.mlsd(path):
            if name in (".", ".."):
                continue
            entries.append((name, facts.get("type") == "dir"))
        return entries
    except (ftplib.Error, OSError):
        pass

    lines: list[str] = []
    cwd = ftp.pwd()
    try:
        ftp.cwd(path)
        ftp.retrlines("LIST", lines.append)
    except (ftplib.Error, OSError):
        return []
    finally:
        try:
            ftp.cwd(cwd)
        except (ftplib.Error, OSError):
            pass

    entries = []
    for line in lines:
        parts = line.split(None, 8)
        if len(parts) < 9 or parts[8] in (".", ".."):
            continue
        entries.append((parts[8], parts[0].startswith("d")))
    return entries


def walk_remote(ftp: ftplib.FTP, path: str) -> list[tuple[str, bool]]:
    """Return all paths under a remote folder, deepest last."""
    found: list[tuple[str, bool]] = []
    for name, is_dir in list_remote(ftp, path):
        child = posixpath.join(path, name)
        if is_dir:
            found.extend(walk_remote(ftp, child))
            found.append((child, True))
        else:
            found.append((child, False))
    return found


def delete_file(ftp: ftplib.FTP, path: str, problems: list[str]) -> None:
    try:
        ftp.delete(path)
        log(f"Deleted stale file: {path}")
    except ftplib.error_perm as error:
        if not str(error).startswith("550"):
            problems.append(f"{path}: {error}")
    except (ftplib.Error, OSError) as error:
        problems.append(f"{path}: {error}")


def delete_tree(ftp: ftplib.FTP, path: str, problems: list[str]) -> None:
    entries = list_remote(ftp, path)
    for name, is_dir in entries:
        child = posixpath.join(path, name)
        if is_dir:
            delete_tree(ftp, child, problems)
        else:
            delete_file(ftp, child, problems)
    try:
        ftp.rmd(path)
        log(f"Deleted stale folder: {path}")
    except ftplib.error_perm as error:
        if not str(error).startswith("550"):
            problems.append(f"{path}: {error}")
    except (ftplib.Error, OSError) as error:
        problems.append(f"{path}: {error}")


def cleanup_remote(ftp: ftplib.FTP, expected_app: set[str], expected_web: set[str]) -> list[str]:
    problems: list[str] = []

    for path in STALE_DIRS:
        delete_tree(ftp, path, problems)
    try:
        ftp.mkd("public_html")
    except (ftplib.Error, OSError):
        pass
    for path in STALE_FILES:
        delete_file(ftp, path, problems)

    for top in APP_CLEAN_DIRS:
        entries = walk_remote(ftp, top)
        for path, is_dir in entries:
            if is_dir:
                continue
            if any(path.startswith(prefix) for prefix in APP_PRESERVE_PREFIXES):
                continue
            if path not in expected_app:
                delete_file(ftp, path, problems)
        for path, is_dir in entries:
            if not is_dir:
                continue
            if any((path + "/").startswith(prefix) for prefix in APP_PRESERVE_PREFIXES):
                continue
            try:
                ftp.rmd(path)
            except (ftplib.Error, OSError):
                pass

    web_prefix = PUBLIC_REMOTE.rstrip("/") + "/"
    web_entries = walk_remote(ftp, PUBLIC_REMOTE)
    for path, is_dir in web_entries:
        if is_dir:
            continue
        rel = path[len(web_prefix) :]
        if any(rel.startswith(prefix) for prefix in WEB_PRESERVE_PREFIXES):
            continue
        if rel not in expected_web:
            delete_file(ftp, path, problems)
    for path, is_dir in web_entries:
        if not is_dir:
            continue
        rel = path[len(web_prefix) :]
        if any((rel + "/").startswith(prefix) for prefix in WEB_PRESERVE_PREFIXES):
            continue
        try:
            ftp.rmd(path)
        except (ftplib.Error, OSError):
            pass

    return problems


def main() -> int:
    if not SERVER or not USERNAME or not PASSWORD:
        log("Missing FTP_SERVER, FTP_USERNAME or FTP_PASSWORD.")
        return 1

    local_app = collect_local(APP_DIR, APP_REMOTE)
    local_public = collect_local(PUBLIC_DIR, PUBLIC_REMOTE)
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

    public_prefix = PUBLIC_REMOTE.rstrip("/") + "/"
    expected_app = set(local_app)
    expected_web = {key[len(public_prefix) :] for key in local_public}

    cleanup = connect()
    try:
        problems = cleanup_remote(cleanup, expected_app, expected_web)
    finally:
        try:
            cleanup.quit()
        except Exception:  # noqa: BLE001
            pass

    if problems:
        log(f"Cleanup had {len(problems)} problem(s):")
        for problem in problems:
            log(f"  {problem}")
        return 1

    log("Cleanup done: server matches the current app and web root.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
