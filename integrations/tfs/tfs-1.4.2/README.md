# Game Bridge for TFS 1.4.2

Set `GAME_DRIVER=tfs` and `GAME_DRIVER_PROFILE=tfs-1.4.2` in LAAC. From the LAAC repository root run:

```bash
python3 integrations/tfs/prepare-profile.py tfs-1.4.2 ./tfs-bridge-overlay
```

Choose a new output directory. The generated `data/` contains the Lua modules, game database SQL and GlobalEvent
for TFS 1.4.2. Follow the [SQL installation sequence](../README.md#run-the-full-sql-sequence) for this profile
and the [GlobalEvent registration instructions](../stock-profiles.md#install-the-database-and-globalevent). Review the [engine-specific settings](../stock-profiles.md#engine-specific-actions)
and apply the [TFS 1.4.2 native patches](../patches/forgottenserver-1.4.2/) required by the features you enable.
