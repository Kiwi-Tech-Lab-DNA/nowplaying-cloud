# Now-Playing cloud service — design & frozen contract (Phase 1)

The multi-tenant "brain" for the ESP32 appliance. A USB/I2S room mic on **Board 1**
uploads audio; this service recognizes the song and resolves art, duration,
tracklist, and synced lyrics; **Board 2** (touch display) and Board 1 (lyrics) read
the result. No Raspberry Pi, no on-device fingerprinting.

This is the **canonical, frozen contract** the ESP32 firmware codes against. It
supersedes the now-stale cloud bits in the appliance repo's design docs (see
[Provenance](#provenance)). The single architectural decision behind the stack
choice is recorded in `nowplaying/docs/adr/0002-cloud-service-laravel-songrec.md`.

> **Vocabulary** (matches the appliance design docs): **Board 1** = visualizer
> (HUB75 + mic + knobs, the room ear, uploads audio). **Board 2** = touch display
> (the 5" panel, reads state). One enclosure = one **appliance** = one tenant.

---

## 1. Stack (decided)

- **Laravel (PHP 8.3)** — the kiwi house standard. Sanctum auth, Eloquent, the
  `database` queue, Traefik HTTPS via `app-provisioner`. See ADR-0002 for why
  Laravel over a Python/FastAPI app that could reuse the modules directly.
- **Recognition = the `songrec` binary**, shelled out (not shazamio). `songrec`
  emits the exact Shazam JSON the appliance's `recognizer.py` already parses;
  containerized via the `songid` repo's proven two-stage build.
- **The appliance's Python (`recognizer.py`, `np_idle`, `np_album`, `np_progress`)
  is a *port spec + test oracle*, not a runtime dependency.** Re-implemented in PHP,
  tested against the Python modules (and `songid/web/server.py`) as twin references.
- **Storage:** Eloquent on **SQLite (local) / Postgres (prod, `10.0.0.2`)**.
- **Cover art:** **Cloudinary** fetch/transform delivery URLs.

---

## 2. Topology

```
Board 1 (room ear) ──HTTPS POST /ingest (WAV, RMS-gated)──► ┌────────────────────┐
Board 1 (lyrics)   ──HTTPS GET  /lyrics ──────────────────► │  nowplaying-cloud  │
Board 2 (display)  ──HTTPS GET  /nowplaying, /album ───────► │  Laravel + songrec │
                                                             └─────────┬──────────┘
                          songrec (recognize) · iTunes (duration/tracklist)
                          NetEase yrc / LRCLIB (lyrics) · Cloudinary (art CDN)
```

The service has **no ears** — it fingerprints audio Board 1 uploads. All flaky
external vendor calls (Shazam-via-songrec, iTunes, NetEase, LRCLIB) stay
server-side and **best-effort: never raise onto a request path.**

---

## 3. The contract (frozen)

Five endpoints. **Auth: `Authorization: Bearer <device_secret>` on all but
`/health`** (Sanctum → resolves to the `Device` tenant; unknown/expired → `401`).

### 3.1 `POST /ingest` — Board 1 uploads a mic window

- **Body:** `multipart/form-data`, field **`file`** = WAV (16 kHz mono S16, ~8–18 s,
  well under 1 MB). Board 1 RMS-gates uploads, so a silent room ≈ zero ingests.
  Optional field **`recheck`** (truthy) forces a fresh recognition — Board 1 sends it
  when the user presses re-check (see the throttle below).
- **Behavior:** recognize **inline** (await `songrec`) → update this device's state →
  **dispatch `FetchTrackMetadata` to the queue** (duration → tracklist → lyrics, off
  the request path). Returns a minimal ack; the boards read everything from the GET
  endpoints.
- **Re-recognition throttle:** once a track is matched, the service trusts it keeps
  playing for its full length and **skips `songrec`** on subsequent uploads until that
  length passes — it just keeps the track fresh and marches `position_s` forward. It
  re-recognizes when the length elapses, or immediately on `recheck`. (Silence needs
  no handling: Board 1 RMS-gates, so a quiet room sends nothing.) A suppressed upload
  returns the same `matched:true` ack as the original match. Duration comes from the
  async worker, so the first ~1–2 s of a brand-new track may still re-recognize until
  its length is known. *Ear-side upload suppression (Board 1 stops uploading at all
  for the track length) is a planned follow-up that also saves bandwidth.*
- **200:**
  ```json
  { "matched": true, "track_id": "1440905766", "title": "…", "artist": "…" }
  ```
  `matched:false` ⇒ a **miss** (room had sound, no recognition) with the other
  fields `null`. `401` bad token · `422` missing/undecodable audio.

### 3.2 `GET /nowplaying` — Board 2 (and Board 1) poll, ~3–5 s

```json
{
  "state": "playing",
  "track_id": "1440905766",
  "title": "Today",
  "artist": "…",
  "album": "…",
  "cover_url": "https://res.cloudinary.com/<cloud>/image/fetch/…",
  "duration_s": 225,
  "position_s": 47.3,
  "lyrics_available": true,
  "recent": [ { "id": "1440905766", "cover_url": "https://res.cloudinary.com/…" } ]
}
```

- **`state` ∈ `setup | playing | idle`** — derived server-side (§4); Board 2 renders
  it dumb. `setup`: all track fields `null`, `recent` empty. `idle`: track fields
  `null`, `recent` populated (the mosaic).
- **`position_s` is server-relative** — the track position *as of this response*
  (`offset + (now − ingest_received_at)`). **No `anchor_epoch_ms`.** The board starts
  a local `millis()` timer at receipt and advances `position_s` from there; it
  re-anchors on the next poll. Immune to ESP32 clock skew; lyrics stay in sync.
- **`track_id`** is the stable current-track key (the match's `apple_id`, else a
  synthetic `artist|title` hash). Board 1 watches it to know when to refetch lyrics.
- **`recent[]`** tiles: `id` = the tile's representative `apple_id` (**nullable**),
  `cover_url` = tile-sized Cloudinary URL. Tap `id` → `/album/{id}`.

### 3.3 `GET /album/{id}` — tap-a-cover detail page

`{id}` = a track's **`apple_id`**. Server resolves its Apple **`collectionId`**,
fetches the tracklist (iTunes), caches **by `collectionId`** (fleet-wide).

```json
{
  "id": "1440905766",
  "title": "…", "artist": "…",
  "cover_url": "https://res.cloudinary.com/…",
  "tracks": [ { "number": 1, "title": "…", "apple_id": "…", "heard": true } ]
}
```

`heard` reflects this device's recent ring (which tracks off the album it has
actually heard). Unresolvable / null `id` → `200 { "id": …, "tracks": [] }` →
Board 2 draws "Tracklist unavailable."

### 3.4 `GET /lyrics?track_id=…` — Board 1 only, on track change

```json
{ "track_id": "1440905766", "lyrics": "[00:12.30]…", "pending": false }
```

- **`lyrics` is the raw lrc/yrc string; the server never parses it.** Board 1's
  firmware (the `np_lyrics` port) auto-detects yrc-vs-LRC and builds the timeline.
- Fetched best-effort in the worker (**NetEase `yrc` word-level → LRCLIB line-level →
  none**). Before it lands: `{ "lyrics": null, "pending": true }`. Board 1 polls
  `lyrics_available` in `/nowplaying`, then GETs this once `track_id` changes.
- No lyrics for the track ⇒ `{ "lyrics": null, "pending": false }`; Board 1 falls
  back to its `lyrics_fallback_mode` spectrum.

### 3.5 `GET /health` — Traefik / fleet

`200 { "status": "ok", "min_supported_version": "1.0.0" }` (no auth). The version
lets old firmware show "update me" instead of failing mysteriously.

### 3.6 `POST /stop` — Board 2's STOP button (added 2026-10-10, additive)

No body → `204`. Folds the device to `idle` now (`miss_count = IDLE_AFTER`) instead of
holding the song for its whole length under the §3.1 throttle; an idle device skips the
throttle, so the next upload is recognized and a match clears it.

---

## 4. State machine (server-derived, per device)

Stored per device: `current_track` (JSON), `last_ingest_at`, `miss_count`. The
**`state` is computed on read — never stored as an enum.** This is the `np_idle`
logic ported; `np_silence`/`np_setup` are **not** ported (silence-gating is Board 1's
job; onboarding is the boards' job).

| Condition (checked in order) | `state` |
|---|---|
| Device has never had a successful ingest | `setup` |
| `now − last_ingest_at > T` (**freshness timeout**) | `idle` |
| `miss_count ≥ IDLE_AFTER` | `idle` |
| otherwise (a recent match) | `playing` |

- On a **match**: `current_track = …`, `miss_count = 0`, `last_ingest_at = now`.
- On a **miss** (ingest, no recognition): `miss_count++`, `last_ingest_at = now`.
- **Freshness timeout `T`** is the server-side stand-in for the Pi's silence
  shortcut: when the room goes quiet, Board 1 stops ingesting, so *no signal
  arrives*; `T` keeps a track from showing "playing" forever. `T` must exceed
  Board 1's normal ingest cadence (so an ordinary gap doesn't flip to idle).
- `IDLE_AFTER` and `T` are **config** (`config/nowplaying.php`), defaults
  `IDLE_AFTER=3`, `T=90 s` — tune once Board 1's real cadence is known.

---

## 5. Recognition & metadata pipeline

**On `/ingest` (inline):** write the WAV to a temp file → `songrec
audio-file-to-recognized-song <wav>` → parse the Shazam JSON (PHP port of
`recognizer.extract` / `match_offset` / `apple_music_id`):
`title`, `artist (subtitle)`, `album`/`year` (from `sections[].metadata`),
`apple_id` (`hub.actions[type=applemusicplay].id`), `offset` (`matches[].offset`),
`cover_source_url` (`images.coverarthq || coverart`). Update state; enqueue metadata.

**`FetchTrackMetadata` job (queued, best-effort, idempotent, cached):**
1. **Duration** — iTunes lookup by `apple_id` → text-search fallback
   (`recognizer.lookup_duration`), `clamp_duration` to [30, 900] s.
2. **Tracklist** — resolve `collectionId` → iTunes lookup → `parse_tracklist`
   (`recognizer.lookup_tracklist` + `np_album`). Cache by `collectionId`.
3. **Lyrics** — NetEase `yrc` (needs `Referer: https://music.163.com`) → LRCLIB
   (`recognizer.lookup_lyrics`). Cache raw string by track.
On completion, set the device's `duration_s` and flip `lyrics_available`.

---

## 6. Data model (Eloquent)

- **`devices`** — the tenant: `id`, `name`, timestamps. Secrets live in Sanctum's
  `personal_access_tokens` (a token's `tokenable` is the `Device`).
- **per-device state** — `current_track` (JSON: title/artist/album/apple_id/offset/
  cover_source_url), `last_ingest_at`, `miss_count` (columns on `devices` or a 1:1
  `device_states`).
- **`recent_plays`** — the `np_idle` ring, **per device**: `device_id`, `album_key`
  (the `_album_key` string — `("album",artist,album)` or `("track",artist,title)`),
  `title`, `artist`, `album`, `apple_id`, `cover_source_url`, `heard` (JSON list of
  `{apple_id,title}`), `created_at`. **Dedup by `(device_id, album_key)`**, newest
  first, **cap `RECENT_MAX = 90`**.
- **`albums`** (fleet-wide cache) — `collection_id` PK, `title`, `artist`,
  `cover_source_url`, `payload` (JSON tracklist), `fetched_at`.
- **`tracks`** (fleet-wide cache) — `apple_id` PK (or normalized `artist|title` when
  no id), `duration_s`, `lyrics` (text), `lyrics_source`
  (`netease_yrc|lrclib|null`), `fetched_at`.

**Three identities, each its own job** (do not collapse them):
**dedup** the mosaic by `album_key` · **tap/look-up** by `apple_id` (track) ·
**cache** the tracklist by `collectionId`.

---

## 7. Cover art (Cloudinary)

`cover_url` is a **Cloudinary fetch/transform delivery URL** built by the server
from the Apple `cover_source_url`. Cloudinary lazily fetches the Apple artwork on
first hit, caches it on its CDN, and serves a panel-sized JPEG — so **no art bytes
touch this service** and the **Apple CDN is hidden from the device** (the "device
talks only to our API" thesis, with Cloudinary as *our* CDN — a deliberate
carve-out, not a flaky third-party).

- **Two transforms from one source:** card-sized for `/nowplaying.cover_url` &
  `/album.cover_url` (e.g. `w_480,c_fill,f_auto,q_auto`), tile-sized for `recent[]`
  (e.g. `w_160,c_fill,f_auto,q_auto`).
- **Env:** `CLOUDINARY_URL` (or `CLOUDINARY_CLOUD_NAME` / `_API_KEY` / `_API_SECRET`).
  Use signed fetch URLs. Reversible — swapping image hosts touches only the URL
  builder (one helper).

---

## 8. Port map (Python → PHP)

| Appliance module | Cloud responsibility | Status |
|---|---|---|
| `recognizer.extract`/`match_offset`/`apple_music_id` | parse `songrec` JSON | **port** (field-for-field; 2 references) |
| `recognizer.lookup_duration`/`lookup_tracklist` + `np_album.parse_tracklist` | metadata worker | **port** |
| `recognizer.lookup_lyrics` (+ `_title_variants`/`_norm_title`) | lyrics worker | **port** |
| `np_idle` (`remember`, `_album_key`, `mosaic_entries`, `IDLE_AFTER`) | recent ring + idle decision | **port** |
| `np_progress.live_position`/`clamp_duration` | `position_s`/`duration_s` | **port** |
| `np_silence`, `np_setup` | — | **dropped** (Board 1 / boards own these) |
| `np_display`, `np_store`, framebuffer/touch IO | — | **dropped** (firmware) |
| lyrics yrc-vs-LRC detection (`np_lyrics.build_timeline`) | — | **firmware** (Board 1), not server |

The Python modules and their `test_*.py` stay canonical in the appliance repo; the
PHP port is verified against them with Pest.

---

## 9. E2E-local acceptance gate (before any deploy)

```bash
php artisan serve            # API on localhost:8000  (SQLite, one seeded Device token)
php artisan queue:work       # database-queue metadata worker
# /usr/bin/songrec 0.7.3 already present locally
TOKEN=…; WAV=tests/fixtures/today.wav
curl -H "Authorization: Bearer $TOKEN" -F file=@$WAV  localhost:8000/ingest
curl -H "Authorization: Bearer $TOKEN"  localhost:8000/nowplaying        # playing + cover_url + position_s
curl -H "Authorization: Bearer $TOKEN" "localhost:8000/nowplaying"       # position_s advanced a few s later
curl -H "Authorization: Bearer $TOKEN" "localhost:8000/lyrics?track_id=…"
```

**Green when:** a recorded WAV round-trips `/ingest → /nowplaying` (state `playing`,
a Cloudinary `cover_url`, an advancing `position_s`), the worker populates
`duration_s` + `lyrics_available`, `/lyrics` returns the raw string, and `/album/{id}`
returns a tracklist. **Plus the container gate:** `songrec` recognizes a fixture WAV
*inside the built image* (keep songid's `songrec --help || exit 1` build assertion).

---

## 10. Deploy (after e2e-local is green)

- **Dockerfile:** Laravel runtime (kiwi house template) **+ songid's two-stage
  headless-`songrec` build** (`rust:1-trixie` → copy the binary into the PHP image;
  trixie base for `libsoup-3.0 ≥ 3.4`).
- **Provision:** `cd kiwi-tech-lab-infra/app-provisioner && ./provision.py` — Laravel
  profile, a `800X` port, Traefik route, env file. Size **LG** (`songrec` decode +
  fingerprint). Postgres DB + `database` queue worker (supervisor `queue:work`).
- **Env:** `DB_*` (Postgres `10.0.0.2`), `CLOUDINARY_URL`, the seeded device token(s).
  **Redact real tokens/keys from commits.**

---

## Provenance

This doc is the **current** cloud contract. Where the appliance repo's older docs
disagree, this wins:
- `nowplaying/docs/backend-service.md` — stateless `/v1/identify` proxy: **superseded**
  (we chose a stateful per-device contract).
- `nowplaying/docs/esp32-appliance-design.md §3`, `esp32-migration.md` — FastAPI,
  `anchor_epoch_ms`, inline `lyrics`, `shazamio`, server-side `np_silence`/`np_setup`:
  **superseded** (Laravel, server-relative `position_s`, separate `/lyrics`, `songrec`,
  `np_idle`-only + freshness timeout, Cloudinary).
- `nowplaying/docs/adr/0002-cloud-service-laravel-songrec.md` — the stack decision.
