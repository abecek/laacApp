"""Prepare a fresh, inspectable TFS data overlay. Never connects to a database."""

import argparse
from pathlib import Path
from shutil import copyfile
from tempfile import TemporaryDirectory


ROOT = Path(__file__).resolve().parent
SHARED = ROOT / "shared"
TFS_1X = SHARED / "tfs-1.x"
TFS_1X_PROFILES = {"tfs-1.4.2", "nekiro-1.5-8.6", "tfs-1.6"}
PROFILES = TFS_1X_PROFILES | {"tfs-0.4"}


def copy_files(source, destination, pattern):
    destination.mkdir(parents=True, exist_ok=True)
    for path in sorted(source.glob(pattern)):
        copyfile(path, destination / path.name)


def prepare(profile, destination):
    lua = destination / "data/laac-bridge"
    sql = lua / "sql"
    copy_files(SHARED / "globalevents", destination / "data/globalevents/scripts", "*.lua")
    copy_files(SHARED / "lua", lua, "*.lua")
    copy_files(SHARED / "sql", sql, "*.sql")

    if profile in TFS_1X_PROFILES:
        copy_files(TFS_1X / "lua", lua, "*.lua")
        copy_files(TFS_1X / "sql", sql, "*.sql")
        template = (TFS_1X / "bridge-settings.lua.in").read_text()
        (lua / "bridge-settings.lua").write_text(template.replace("@PROFILE@", profile))
        for folder in ("engine-operations", "house-auctions"):
            copy_files(ROOT / "patches" / folder, sql / folder, "*.sql")
    else:
        copy_files(ROOT / profile / "lua", lua, "*.lua")
        copy_files(ROOT / profile / "sql", sql, "*.sql")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("profile", choices=sorted(PROFILES))
    parser.add_argument("destination", type=Path, help="New directory for the TFS data overlay")
    args = parser.parse_args()
    destination = args.destination.resolve()
    if destination.exists():
        parser.error("Choose a new directory so installed or customized files are preserved.")
    with TemporaryDirectory(dir=destination.parent) as stage:
        overlay = Path(stage) / "overlay"
        prepare(args.profile, overlay)
        overlay.rename(destination)


if __name__ == "__main__":
    main()
