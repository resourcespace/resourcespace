"""Fetch tag databases approved by the CLIP service operator."""

import hashlib
import os
import tempfile
import time
from pathlib import Path

import requests


class UnapprovedTagDatabase(ValueError):
    """The requested tag database is outside the configured set."""


def tag_database_path(url: str) -> Path:
    """Return an approved local database, refusing redirects and unsuccessful downloads."""
    allowed = {
        os.getenv("CLIP_KEYWORD_URL", "https://www.resourcespace.com/downloads/clip/taggable_nouns.tagdb"),
        os.getenv("CLIP_TITLE_URL", "https://www.resourcespace.com/downloads/clip/titles_textonly.tagdb"),
    }
    if not url or url not in allowed:
        raise UnapprovedTagDatabase("Tag database is not configured")

    directory = Path(tempfile.gettempdir()) / "clip_tag_cache"
    directory.mkdir(exist_ok=True, mode=0o700)
    path = directory / (hashlib.sha256(url.encode()).hexdigest() + ".tagdb")
    if path.is_file() and time.time() - path.stat().st_mtime < 30 * 86400:
        return path

    response = requests.get(url, allow_redirects=False, timeout=(5, 60))
    if response.status_code != 200:
        raise requests.HTTPError("Tag database download failed")
    with tempfile.TemporaryDirectory(dir=directory) as staging:
        staged = Path(staging) / path.name
        staged.write_text(response.text, encoding="utf-8")
        staged.replace(path)
    return path
