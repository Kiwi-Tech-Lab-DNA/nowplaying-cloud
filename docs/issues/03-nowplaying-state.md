# 03 — `GET /nowplaying` serves derived state

**Slice goal:** `/nowplaying` returns the device's `state` (setup/playing/idle), a
server-relative `position_s`, a Cloudinary `cover_url`, and the `recent[]` mosaic —
all derived server-side. Board 2's whole read path.

**Depends on:** 02 (recognition writes `current_track` + `miss_count` +
`last_ingest_at`).

## Build

- **`StateDeriver`** (deep module — port of the `np_idle` decision + the new freshness
  rule): `(current_track, last_ingest_at, miss_count, now, T, IDLE_AFTER)` →
  `setup | playing | idle`. Order: never-ingested→`setup`; `now − last_ingest_at >
  T`→`idle`; `miss_count ≥ IDLE_AFTER`→`idle`; else `playing`.
- **`ProgressCalculator`** (deep module — port of `np_progress`): `live_position(offset,
  duration, elapsed)` clamped `[0, duration]`; `clamp_duration(ms)` → seconds or null
  for `[30, 900]`. `position_s` is **server-relative**: `offset + (now −
  last_ingest_at)`.
- **`RecentRing`** (deep module — port of `np_idle.remember`/`_album_key`/
  `mosaic_entries`): dedup by **album-key** (`("album",artist,album)` or
  `("track",artist,title)`), move-existing-to-top, cap `RECENT_MAX=90`, track a
  `heard` list per tile. Back it with a **`recent_plays`** migration (`device_id`,
  `album_key`, track fields, `apple_id`, `cover_source_url`, `heard` JSON,
  `created_at`); dedup key `(device_id, album_key)`.
- **`CloudinaryUrlBuilder`** (deep module): `(source_url, size)` → a Cloudinary
  fetch/transform delivery URL (card vs tile transform from config). The one
  cover-art swap-point.
- Wire `/ingest` (from 02) to **`RecentRing::remember`** on each match.
- **`GET /nowplaying`** (auth): assemble `{state, track_id, title, artist, album,
  cover_url (card), duration_s, position_s, lyrics_available, recent:[{id, cover_url
  (tile)}]}`. `idle`/`setup` null out track fields per the contract.

## Deep modules + oracle

- **StateDeriver** — table-test the four branches incl. the freshness timeout. Oracle:
  `../nowplaying/np_idle.py` (the idle rule) + the daemon's `IDLE_AFTER`; the
  freshness rule is new (see design §4).
- **ProgressCalculator** — port `../nowplaying/test_np_progress.py` cases verbatim.
- **RecentRing** — port `../nowplaying/test_np_idle.py` (dedup, move-to-top, heard,
  cap, mosaic order).
- **CloudinaryUrlBuilder** — unit-test URL shape for card + tile sizes and a null
  source.

## Acceptance

```bash
TOKEN=$(php artisan device:create bench | tail -1)
curl -s -H "Authorization: Bearer $TOKEN" -F file=@tests/fixtures/today.wav localhost:8000/api/ingest
curl -s -H "Authorization: Bearer $TOKEN" localhost:8000/api/nowplaying
# → state:"playing", a res.cloudinary.com cover_url, position_s ≈ offset
sleep 4; curl -s -H "Authorization: Bearer $TOKEN" localhost:8000/api/nowplaying
# → position_s advanced ~4s
# ingest silence IDLE_AFTER times (or wait > T): state→"idle", recent[] populated
vendor/bin/pest --filter 'StateDeriver|ProgressCalculator|RecentRing|CloudinaryUrlBuilder'  # green
```

Green when: post-ingest `playing` with a Cloudinary `cover_url` and an advancing
`position_s`; misses (or staleness past `T`) flip to `idle` with a populated
`recent[]`; the four module tests pass.

## References

- Design doc §3.2 (`/nowplaying`), §4 (state machine), §6 (`recent_plays`), §7
  (Cloudinary).
- Port from: `../nowplaying/np_idle.py`, `np_progress.py` (+ their `test_*.py`).
