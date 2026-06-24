# 04 — Background metadata + `/album` + `/lyrics`

**Slice goal:** after an ingest, a queued worker resolves duration, tracklist, and
lyrics off the request path; `/nowplaying` gains `duration_s` + `lyrics_available`,
and `/album/{id}` + `/lyrics` serve their data. Completes the e2e-local gate.

**Depends on:** 03 (state + `current_track` + `recent[]`).

## Build

- **`iTunesClient`** (IO): duration lookup (by `apple_id`, text-search fallback) and
  tracklist lookup (resolve `collectionId` → album lookup). Ports `recognizer.
  lookup_duration` / `lookup_tracklist` / `_resolve_collection_id`.
- **`TracklistParser`** (deep module — port of `np_album.parse_tracklist`): iTunes
  album JSON → `tracks:[{number, title, apple_id}]`.
- **`LyricsResolver`** (IO): NetEase `yrc` (with `Referer: https://music.163.com`) →
  LRCLIB fallback → null. Ports `recognizer.lookup_lyrics` (+ `_title_variants`,
  `_norm_title`). Returns the **raw lrc/yrc string + a source tag**; never parses it.
- **Caches (fleet-wide):** `albums` (`collection_id` PK, payload JSON, `fetched_at`),
  `tracks` (`apple_id` PK, `duration_s`, `lyrics` text, `lyrics_source`,
  `fetched_at`).
- **`FetchTrackMetadata`** job (`database` queue, idempotent, best-effort, never
  raises): duration → tracklist → lyrics; writes caches; on the device sets
  `duration_s` and flips `lyrics_available`. Dispatched from `/ingest` on each match.
- **`GET /album/{id}`** (auth): `{id}` = `apple_id` → resolve/cached `collectionId` →
  `{id, title, artist, cover_url, tracks:[{…, heard}]}`, `heard` from this device's
  `recent_plays` heard list; unresolved → `tracks: []`.
- **`GET /lyrics?track_id=`** (auth): `{track_id, lyrics, pending}` — raw string from
  the `tracks` cache; `pending:true` while the job is still in flight; null lyrics
  when the track genuinely has none.

## Deep modules + oracle

- **TracklistParser** — port `../nowplaying/test_np_album.py` against an iTunes album
  JSON fixture. Oracle: `../nowplaying/np_album.py`.
- (iTunesClient / LyricsResolver are IO — covered by the manual e2e gate, not unit
  tests, per the testing decision.)

## Acceptance

```bash
TOKEN=$(php artisan device:create bench | tail -1)
php artisan queue:work &          # database queue worker
curl -s -H "Authorization: Bearer $TOKEN" -F file=@tests/fixtures/today.wav localhost:8000/api/ingest
sleep 5                            # let the worker run
curl -s -H "Authorization: Bearer $TOKEN" localhost:8000/api/nowplaying    # duration_s set, lyrics_available:true (if found)
TID=…  # the track_id from /nowplaying
curl -s -H "Authorization: Bearer $TOKEN" "localhost:8000/api/lyrics?track_id=$TID"   # {lyrics:"…", pending:false}
curl -s -H "Authorization: Bearer $TOKEN" "localhost:8000/api/album/$TID"             # {tracks:[…]}
vendor/bin/pest --filter TracklistParser   # green
```

Green when: the worker populates `duration_s` + `lyrics_available`, `/lyrics` returns
the raw string (and `pending:true` before it lands), `/album/{id}` returns a
tracklist (or `tracks:[]` gracefully), and the parser test passes. **This is the full
e2e-local gate (design §9).**

## References

- Design doc §3.3 (`/album`), §3.4 (`/lyrics`), §5 (metadata pipeline), §6 (caches).
- Port from: `../nowplaying/recognizer.py` (`lookup_*`), `np_album.py`.
