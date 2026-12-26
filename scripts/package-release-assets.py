#!/usr/bin/env python3
"""Verify approved product contents and retain the historical fixed asset names."""
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
from hashlib import sha256
import json, shutil

root = Path(__file__).resolve().parents[1]
out = root / "dist" / "public-build"
approval = json.loads((root / "docs/APPROVED-PACKAGE-CONTENTS-2027.0.1.json").read_text())
products = {
    "Chrison-Blog-Helper-Server-2027.0.1.zip",
    "BlogHelper-Typecho-2027.0.2.zip",
    "BlogHelper-WordPress-2027.0.1.zip",
}
if set(approval) != products or {p.name for p in out.glob("*.zip")} != products:
    raise SystemExit("Unexpected product archives")
for name, expected in approval.items():
    with ZipFile(out / name) as archive:
        if archive.testzip() is not None or len(archive.namelist()) != len(set(archive.namelist())):
            raise SystemExit(f"Invalid archive: {name}")
        actual = {i.filename: sha256(archive.read(i)).hexdigest()
                  for i in archive.infolist() if not i.is_dir()}
        if actual != expected:
            raise SystemExit(f"Archive contents differ from approved public package: {name}")
    print(f"PASS approved content: {name}")

aliases = {
    "BlogHelper-Typecho.zip": "BlogHelper-Typecho-2027.0.2.zip",
    "BlogHelper-WordPress.zip": "BlogHelper-WordPress-2027.0.1.zip",
}
for alias, name in aliases.items():
    shutil.copyfile(out / name, out / alias)
    if (out / name).read_bytes() != (out / alias).read_bytes():
        raise SystemExit(f"Alias mismatch: {alias}")

other = "BlogHelper-Other-API-Docs.zip"
with ZipFile(out / other, "w", ZIP_DEFLATED, compresslevel=9) as z:
    info = ZipInfo("other/README.md", (2026, 12, 26, 0, 0, 0))
    info.create_system = 3
    info.external_attr = 0o100644 << 16
    info.compress_type = ZIP_DEFLATED
    z.writestr(info, (root / "blog-connectors/other/README.md").read_bytes())
with ZipFile(out / other) as z:
    if z.testzip() is not None or z.namelist() != ["other/README.md"]:
        raise SystemExit("Invalid other API archive")
files = sorted(products | set(aliases) | {other})
(out / "SHA256SUMS").write_text("".join(
    f"{sha256((out / n).read_bytes()).hexdigest()}  {n}\n" for n in files
))
print("PASS release assets:", ", ".join(files))
