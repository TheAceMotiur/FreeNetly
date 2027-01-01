#!/usr/bin/env python3
"""Run the FreeNetly deploy without deleting Billing's public_html path."""

from __future__ import annotations

import importlib.util
from pathlib import Path

path = Path(__file__).with_name("ftp_deploy.py")
spec = importlib.util.spec_from_file_location("freenetly_ftp_deploy", path)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

# onenetly.com is the main domain and its Billing app lives in public_html.
# onenetly.com is a symlink to public_html and must stay in place too.
module.STALE_DIRS = tuple(
    name for name in module.STALE_DIRS if name not in ("public_html", "onenetly.com")
)

raise SystemExit(module.main())
