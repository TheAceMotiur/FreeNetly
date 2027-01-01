#!/usr/bin/env python3
"""Upload the FreeNetly app code and public files to the server over FTP.

Local layout (made by the workflow):
  build/app/     -> freenetly.com/ (the addon domain folder)
  build/public/  -> freenetly.com/ (the same folder, the live web root)

All app files and public files live inside the freenetly.com addon domain
folder. vendor/ is not uploaded. The installer at /install.php runs Composer
to install the PHP packages on the server.

The deploy also moves the old app files from the home folder into
freenetly.com/ and removes stale files and old folders.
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
APP_REMOTE = "freenetly.com"
PUBLIC_REMOTE = "freenetly.com"

# Old app files that used to live in the FTP root before the move.
LEGACY_APP_DIRS = ("app", "bootstrap", "config", "database", "resources", "routes", "storage", "vendor")
LEGACY_APP_FILES = (
    ".editorconfig",
    ".env",
    ".env.example",
    ".gitattributes",
    ".gitignore",
    ".npmrc",
    "AGENTS.md",
    "artisan",
    "CLAUDE.md",
    "composer.json",
    "composer.lock",
    "package-lock.json",
    "package.json",
    "phpunit.xml",
    "README.md",
    "vite.config.js",
)
LEGACY_ITEMS = LEGACY_APP_DIRS + LEGACY_APP_FILES

# Folders and files on the server that are not part of the current app.
STALE_DIRS = ("onenetly.com", "public", "public_html")
STALE_FILES = ("LAUNCH.md", "vendor.zip")

# App folders that must contain only files from the current build.
APP_CLEAN_DIRS = ("app", "bootstrap", "config", "database", "resources", "routes")
APP_PRESERVE_PREFIXES = ("bootstrap/cache/",)
WEB_PRESERVE_TOP = (".well-known",)
PROTECTED_TOP = {"storage", "vendor", ".env"}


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


def parent_dirs(files: dict[str, Path]) -> set[str]:
    dirs: set[str] = set()
    for remote in files:
        parent = posixpath.dirname(remote)
        while parent:
            dirs.add(parent)
            parent = posixpath.dirname(parent)
    return dirs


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


def move_legacy_layout(ftp: ftplib.FTP) -> list[str]:
    """Move app files from the FTP root into the freenetly.com folder."""
    problems: list[str] = []
    root_names = {name for name, _ in list_remote(ftp, ".")}
    target_names = {name for name, _ in list_remote(ftp, PUBLIC_REMOTE)}
    moved: list[tuple[str, str]] = []

    for name in LEGACY_ITEMS:
        if name not in root_names:
            continue
        target = join_remote(PUBLIC_REMOTE, name)
        if name in target_names:
            log(f"Skip legacy move, target exists: {target}")
            continue
        try:
            ftp.rename(name, target)
            moved.append((name, target))
            log(f"Moved legacy {name} into {PUBLIC_REMOTE}/")
        except (ftplib.Error, OSError) as error:
            problems.append(f"Could not move {name}: {error}")
            for old_name, new_name in reversed(moved):
                try:
                    ftp.rename(new_name, old_name)
                except (ftplib.Error, OSError):
                    pass
            return problems

    return problems


def cleanup_remote(
    ftp: ftplib.FTP,
    expected_app: set[str],
    expected_web: set[str],
    app_prefix: str,
    web_prefix: str,
) -> list[str]:
    problems: list[str] = []

    for path in STALE_DIRS:
        delete_tree(ftp, path, problems)
    try:
        ftp.mkd("public_html")
    except (ftplib.Error, OSError):
        pass
    for path in STALE_FILES:
        delete_file(ftp, path, problems)

    app_tops = {rel.split("/", 1)[0] for rel in expected_app} | PROTECTED_TOP

    for top in APP_CLEAN_DIRS:
        top_remote = join_remote(APP_REMOTE, top)
        entries: list[tuple[str, str, bool]] = []
        for path, is_dir in walk_remote(ftp, top_remote):
            rel = path[len(app_prefix) :] if path.startswith(app_prefix) else path
            entries.append((path, rel, is_dir))
        for path, rel, is_dir in entries:
            if is_dir:
                continue
            if any(rel.startswith(prefix) for prefix in APP_PRESERVE_PREFIXES):
                continue
            if rel not in expected_app:
                delete_file(ftp, path, problems)
        for path, rel, is_dir in entries:
            if not is_dir:
                continue
            if any((rel + "/").startswith(prefix) for prefix in APP_PRESERVE_PREFIXES):
                continue
            try:
                ftp.rmd(path)
            except (ftplib.Error, OSError):
                pass

    web_dir_names = {rel.split("/", 1)[0] for rel in expected_web if "/" in rel}

    for name, is_dir in list_remote(ftp, PUBLIC_REMOTE):
        path = join_remote(PUBLIC_REMOTE, name)
        if name in app_tops or name in WEB_PRESERVE_TOP:
            continue
        if is_dir:
            if name not in web_dir_names:
                delete_tree(ftp, path, problems)
                continue
            entries: list[tuple[str, str, bool]] = []
            for child, child_is_dir in walk_remote(ftp, path):
                rel = child[len(web_prefix) :] if child.startswith(web_prefix) else child
                entries.append((child, rel, child_is_dir))
            for child, rel, child_is_dir in entries:
                if child_is_dir:
                    continue
                if rel not in expected_web:
                    delete_file(ftp, child, problems)
            for child, rel, child_is_dir in entries:
                if not child_is_dir:
                    continue
                try:
                    ftp.rmd(child)
                except (ftplib.Error, OSError):
                    pass
        else:
            if name not in expected_web:
                delete_file(ftp, path, problems)

    return problems


def main() -> int:
    if not SERVER or not USERNAME or not PASSWORD:
        log("Missing FTP_SERVER, FTP_USERNAME or FTP_PASSWORD.")
        return 1

    local_app = collect_local(APP_DIR, APP_REMOTE)
    local_public = collect_local(PUBLIC_DIR, PUBLIC_REMOTE)

    if not local_app and not local_public:
        log("Nothing to upload.")
        return 1

    log(f"Uploading {len(local_app)} app files and {len(local_public)} public files.")

    control = connect()
    try:
        # Upload public files first. The new index.php works in both layouts,
        # so the site stays up while the app files move into freenetly.com/.
        ensure_directories(control, parent_dirs(local_public))
        public_failed: list[tuple[str, str]] = []
        for remote, local in local_public.items():
            last_error = "unknown error"
            for attempt in range(3):
                try:
                    with local.open("rb") as handle:
                        control.storbinary("STOR " + remote, handle, blocksize=128 * 1024)
                    last_error = ""
                    break
                except Exception as error:  # noqa: BLE001
                    last_error = str(error)
                    time.sleep(1.5 * (attempt + 1))
            if last_error:
                public_failed.append((remote, last_error))
        if public_failed:
            for remote, error in public_failed:
                log(f"FAILED {remote}: {error}")
            log(f"Deploy failed: {len(public_failed)} public files were not uploaded.")
            return 1

        migration_problems = move_legacy_layout(control)
        if migration_problems:
            for problem in migration_problems:
                log(f"Legacy move problem: {problem}")
            log("Deploy stopped: could not move all old app files into freenetly.com/.")
            return 1

        ensure_directories(control, parent_dirs(local_app))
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
    total = len(local_app)

    with ThreadPoolExecutor(max_workers=WORKERS) as pool:
        futures = [pool.submit(upload, item) for item in local_app.items()]
        for future in as_completed(futures):
            remote, error = future.result()
            if error:
                failed.append(remote)
                log(f"FAILED {remote}: {error}")

    elapsed = max(0.001, time.time() - started)
    if failed:
        log(f"Deploy failed: {len(failed)} of {total} app files were not uploaded.")
        return 1

    log(f"Deploy done: {len(local_public)} public files and {total} app files uploaded in {elapsed:.1f}s.")

    app_prefix = APP_REMOTE.rstrip("/") + "/" if APP_REMOTE else ""
    web_prefix = PUBLIC_REMOTE.rstrip("/") + "/" if PUBLIC_REMOTE else ""
    expected_app = {key[len(app_prefix) :] for key in local_app}
    expected_web = {key[len(web_prefix) :] for key in local_public}

    cleanup = connect()
    try:
        problems = cleanup_remote(cleanup, expected_app, expected_web, app_prefix, web_prefix)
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

    log("Cleanup done: all app files are inside freenetly.com/ and old files are gone.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
