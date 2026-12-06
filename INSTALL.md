# Installation

## Requirements

- Kanboard 1.2.55 or later.
- Tested up to Kanboard 1.2.58.
- No database changes. KanDo adds no tables and keeps its three settings in Kanboard's own settings table.

## Install

1. Copy `KanDo` into `plugins/`.
2. Reload PHP-FPM if OPcache is on and a changed file doesn't show up (OPcache can serve the old copy for a few minutes). A first install has no old copy, so it loads right away.
3. Press Cmd-K or Ctrl-K on any page.

To change the shortcut, open **Settings -> KanDo** as an admin.

## Remove

Delete `plugins/KanDo`. The `kando_shortcut`, `kando_slash`, and `kando_focus` settings stay in the settings table in case KanDo is installed again. Nothing else is left behind.

To remove them for good, run this against Kanboard's database:

```sql
DELETE FROM settings WHERE option IN ('kando_shortcut', 'kando_slash', 'kando_focus');
```
