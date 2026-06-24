# 02 — `POST /ingest` recognizes an upload

**Slice goal:** uploading a mic WAV to `/ingest` shells out to `songrec`, parses the
Shazam JSON into a track, stores it as the device's current track, and returns a
minimal ack. The first real recognition.

**Depends on:** 01 (app, auth, `Device`).

## Build

- **Migration:** add per-device state columns — `current_track` (JSON, nullable),
  `last_ingest_at` (timestamp, nullable), `miss_count` (int, default 0).
- **`SongrecRecognizer`** (IO wrapper): write the uploaded bytes to a temp WAV, run
  `songrec audio-file-to-recognized-song <wav>`, return the decoded JSON (or null on
  no-match / non-JSON). Mirror `../songid/web/server.py`'s invocation.
- **`RecognitionParser`** (deep module — port of `recognizer.extract` /
  `match_offset` / `apple_music_id`): Shazam JSON → a `RecognizedTrack` with
  `title` (`track.title`), `artist` (`track.subtitle`), `album`/`year`
  (`track.sections[].metadata`), `apple_id`
  (`track.hub.actions[type=applemusicplay].id`), `offset` (`matches[].offset`),
  `cover_source_url` (`track.images.coverarthq || coverart`). Null-safe throughout.
- **`POST /ingest`** (auth): validate multipart `file` is a WAV (`422` otherwise);
  recognize **inline**; on a match set `current_track`, `miss_count = 0`,
  `last_ingest_at = now`; on a miss increment `miss_count`, stamp `last_ingest_at`;
  return `{matched, track_id, title, artist}` (`track_id` = `apple_id` or a synthetic
  `artist|title` hash).
- Defer the metadata queue + `recent[]` ring to later slices (no job yet).

## Deep modules + oracle

- **RecognitionParser** — Pest unit test it against a **real captured Shazam JSON
  fixture**. Get one with `songrec audio-file-to-recognized-song <any-known-song.wav>
  > tests/fixtures/recognized.json`. Assert the parsed fields match; cover the
  no-`track` and missing-`apple_id` cases. Oracle: `../nowplaying/recognizer.py`
  (`extract`/`match_offset`/`apple_music_id`) + `../songid/web/server.py` (`extract`).

## Acceptance

```bash
# capture a fixture WAV of a known song (room mic or a clip)
TOKEN=$(php artisan device:create bench | tail -1)
curl -s -H "Authorization: Bearer $TOKEN" -F file=@tests/fixtures/today.wav \
     localhost:8000/api/ingest
# → {"matched":true,"track_id":"…","title":"Today","artist":"…"}
vendor/bin/pest --filter RecognitionParser    # green
```

Green when: a fixture WAV returns `matched:true` with the right title/artist, a
silence/garbage WAV returns `matched:false`, and the parser test passes.

## References

- Design doc §3.1 (`/ingest`), §5 (recognition), §6 (`current_track`), §8 (port map).
- Port from: `../nowplaying/recognizer.py`; reference `../songid/web/server.py`.
