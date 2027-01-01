#!/usr/bin/env python3
"""Run the FreeNetly deploy without deleting the public_html folder."""

from __future__ import annotations

import importlib.util
from pathlib import Path

path = Path(__file__).with_name("ftp_deploy.py")
spec = importlib.util.spec_from_file_location("freenetly_ftp_deploy", path)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

# onenetly.com is the main domain and its Billing app lives in public_html.
module.STALE_DIRS = tuple(name for name in module.STALE_DIRS if name != "public_html")

raise SystemExit(module.main())
