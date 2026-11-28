# PRM Organizer

Groups client dashboard servers by egg. Categories collapse independently; state is stored in `localStorage`.

## API

`GET /extensions/prmorganizer/api/map` — authenticated map of accessible servers to `egg_id` / egg name.

## Install

```bash
blueprint -install prmorganizer
```

Dashboard injection: `dashboard/wrapper.blade.php` + `dashboard.css`.
