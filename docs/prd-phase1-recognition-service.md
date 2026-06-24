# PRD — Phase 1: Now Playing cloud recognition service (Laravel + songrec)

> **Status:** ready to build. Frozen contract: [`cloud-service-design.md`](cloud-service-design.md).
> Stack decision: `nowplaying/docs/adr/0002-cloud-service-laravel-songrec.md`. Glossary:
> [`../CONTEXT.md`](../CONTEXT.md).

## Problem Statement

The now-playing appliance is migrating off the Raspberry Pi to two ESP32-S3 boards.
Those boards can't fingerprint audio or safely call flaky third-party vendors — and
every later migration step (Board 2 display bring-up, the inter-board UART link,
Board 1's ingest task) is **blocked until a cloud "brain" exists**: something that
hears nothing itself but recognizes audio the room ear uploads and serves now-playing
state to dumb clients. Today that recognition + metadata + lyrics logic lives in
Python on the Pi, with vendor keys and brittle vendor calls sitting on an extractable
SD card.

## Solution

A multi-tenant **Laravel (PHP 8.3)** service on the kiwi infra that accepts a mic WAV
from Board 1, recognizes the song via the **songrec** binary, derives per-device
now-playing state, and serves it to both boards over five HTTPS endpoints. All vendor
calls (songrec / iTunes / NetEase / LRCLIB) and keys stay server-side; cover art is
delivered through **Cloudinary**. The appliance's already-tested Python
(`recognizer.py` / `np_*`) is the *port spec + test oracle*, not a runtime dependency.
**Hard gate: the full flow must work end-to-end locally (curl + a recorded WAV) before
anything is deployed.**

## User Stories

1. As Board 1 (the room ear), I want to POST a mic WAV window to `/ingest`, so that the cloud recognizes whatever is playing without the board doing any fingerprinting.
2. As Board 1, I want my ingest authenticated by my device token, so that my upload updates only my appliance's state.
3. As Board 1, I want `/ingest` to return quickly with a minimal ack, so that my ingest task never blocks my render loop.
4. As Board 1, I want to skip uploads while the room is silent (RMS-gated on my side), so that a quiet room produces ~zero cloud calls.
5. As Board 2 (the touch display), I want to GET `/nowplaying` every few seconds, so that I can render the current card, idle mosaic, or setup screen without any local logic.
6. As Board 2, I want the server to tell me the `state` (setup / playing / idle), so that I stay dumb and just render what I'm told.
7. As Board 2, I want a server-relative `position_s`, so that I can animate the progress bar locally from my own clock without depending on a synced epoch.
8. As Board 2, I want the now-playing cover as a ready-to-fetch `cover_url`, so that I can decode a panel-sized JPEG straight into PSRAM without touching a vendor CDN.
9. As Board 2, I want a `recent[]` list of album tiles when idle, so that I can show the recently-played mosaic and let the user swipe it.
10. As Board 2, I want each idle tile to carry an `id`, so that tapping a cover can open its album detail page.
11. As Board 2, I want to GET `/album/{id}` for a tapped cover, so that I can show the album's tracklist.
12. As Board 2, I want tracks the appliance has actually heard flagged in the tracklist, so that I can highlight them on the album page.
13. As Board 2, I want `/album/{id}` to return an empty tracklist gracefully when none resolves, so that I can draw "Tracklist unavailable" instead of failing.
14. As Board 1 (lyrics renderer), I want to GET `/lyrics?track_id=` when the current track changes, so that I can flash synced words without re-downloading lyrics on every poll.
15. As Board 1, I want the raw lrc/yrc string returned untouched, so that my firmware does the yrc-vs-LRC detection and timeline build.
16. As Board 1, I want a `pending`/`lyrics_available` signal, so that I can retry once the background fetch lands instead of giving up.
17. As Board 1, I want a clean "no lyrics" answer, so that I can fall back to the spectrum visualization.
18. As an appliance (tenant), I want my state isolated by my device token, so that another appliance's tracks never leak into mine.
19. As an appliance, I want my recent-plays ring to persist across server restarts, so that my idle mosaic survives a redeploy.
20. As the operator, I want the server to fold a stale "playing" track into idle after a freshness timeout, so that a track doesn't show as playing forever once the room goes quiet and ingests stop.
21. As the operator, I want idle to trigger on recognition misses (not silence), so that a talking room never reads as music.
22. As the operator, I want duration/tracklist/lyrics resolved on a background queue, so that the ingest request path stays fast and resilient to flaky vendors.
23. As the operator, I want duration/tracklist/lyrics/art cached fleet-wide by track/album, so that popular tracks resolve without repeat vendor calls.
24. As the operator, I want all vendor calls best-effort (never raising onto a request path), so that a vendor outage degrades gracefully instead of erroring the boards.
25. As the operator, I want vendor keys and the Cloudinary secret held only in server env, so that no secret ships on a device.
26. As the operator, I want a `/health` endpoint with a min-supported-version, so that Traefik can health-check and old firmware can show "update me".
27. As the developer, I want recognition to be the songrec binary shelled out, so that the API language is free and shazamio's datacenter-IP risk is retired.
28. As the developer, I want the six pure modules ported from the Python with matching unit tests, so that the PHP behaves identically to the proven appliance logic.
29. As the developer, I want SQLite locally and Postgres in prod via config, so that I can run the whole thing on my machine with no DB container.
30. As the developer, I want the full flow verified by curl against a recorded WAV before any deploy, so that "it works" is proven locally, not in production.
31. As the developer, I want songrec proven to recognize a fixture WAV inside the built container, so that the deploy image is known-good, not just compiled.

## Implementation Decisions

- **Stack:** Laravel (PHP 8.3); Sanctum auth, Eloquent, the `database` queue; Traefik HTTPS via the kiwi `app-provisioner`. (See ADR-0002 for Laravel-over-FastAPI.)
- **Recognition:** shell out to `songrec audio-file-to-recognized-song <wav>` (Rust Shazam client) — not shazamio. songrec emits the same Shazam JSON `recognizer.py` parses. Containerized via the songid repo's two-stage headless-songrec build.
- **Five endpoints** (frozen contract; auth = Bearer device token on all but `/health`):
  - `POST /ingest` — multipart `file` = WAV (16 kHz mono S16). Recognize *inline*, update state, dispatch the metadata job. Returns `{matched, track_id, title, artist}`.
  - `GET /nowplaying` — lean: `{state, track_id, title, artist, album, cover_url, duration_s, position_s, lyrics_available, recent:[{id, cover_url}]}`. **No `anchor_epoch_ms`** — `position_s` is server-relative.
  - `GET /album/{id}` — `{id}` = a track's `apple_id`; resolve `collectionId`, return `{id, title, artist, cover_url, tracks:[{number, title, apple_id, heard}]}`; cache by `collectionId`; unresolved → `tracks: []`.
  - `GET /lyrics?track_id=` — `{track_id, lyrics, pending}`; raw lrc/yrc string, server never parses.
  - `GET /health` — `{status, min_supported_version}`, no auth.
- **State machine** (derived on read, never stored): never-ingested → `setup`; `now − last_ingest_at > T` → `idle`; `miss_count ≥ IDLE_AFTER` → `idle`; else `playing`. A match resets `miss_count`; a miss increments it; both stamp `last_ingest_at`. `T` and `IDLE_AFTER` are config (defaults `T=90s`, `IDLE_AFTER=3`). Only `np_idle` ports; `np_silence`/`np_setup` do not.
- **Metadata worker** (`FetchTrackMetadata`, database queue, idempotent, cached): duration (iTunes) → tracklist (collectionId → iTunes → parse) → lyrics (NetEase `yrc` → LRCLIB). On completion sets `duration_s` and flips `lyrics_available`.
- **Auth/tenant:** Sanctum personal access token on a `Device` model; `auth:sanctum` resolves Bearer → the `Device` tenant; both boards share one token.
- **Persistence:** Eloquent on SQLite (local) / Postgres (prod, `10.0.0.2`). Tables: `devices` (+ per-device `current_track`/`last_ingest_at`/`miss_count`), `recent_plays` (the ring, dedup by `(device_id, album_key)`, cap 90, with a `heard` list), fleet caches `albums` (by `collectionId`) and `tracks` (by `apple_id`).
- **Three identities, three jobs:** dedup the mosaic by **album-key**; tap/look-up by **apple_id**; cache the tracklist by **collectionId**. Do not collapse them.
- **Cover art:** `cover_url` = a Cloudinary fetch/transform delivery URL built from the Apple source (card-size for the card/album, tile-size for `recent[]`). No self-hosted art bytes. Creds in `CLOUDINARY_URL` env. The URL builder is the one swap-point.
- **Deep modules to build** (the testable seams, each a Python twin): RecognitionParser, RecentRing, StateDeriver, ProgressCalculator, TracklistParser, CloudinaryUrlBuilder. Thin/IO modules: SongrecRecognizer, iTunesClient, LyricsResolver, FetchTrackMetadata job, the five controllers, Sanctum middleware, Eloquent models.

## Testing Decisions

- **Scope (decided): deep ports only.** Pest **unit tests for the six deep modules** — RecognitionParser, RecentRing, StateDeriver, ProgressCalculator, TracklistParser, CloudinaryUrlBuilder. The endpoints' end-to-end flow is verified **manually via curl** (the e2e-local gate), not with automated feature tests in this phase.
- **What makes a good test here:** assert external behavior through each module's public interface (input value → output value), never its internals. These six are pure functions of their inputs, so tests are plain value-in/value-out — no mocks, no framework, no DB.
- **Oracle / prior art:** port the appliance repo's existing `test_np_idle.py`, `test_np_progress.py`, `test_np_album.py`, and the recognizer parsing cases as the **specification the PHP must match**. Reuse their fixtures (a real songrec/Shazam JSON response, an iTunes lookup JSON) as the PHP test fixtures. `songid/web/server.py` is a second reference parser.
- **Explicitly not unit-tested this phase:** the IO wrappers (songrec runner, iTunes/lyrics HTTP clients), the job, controllers, auth, and models — covered by the manual e2e gate instead.

## Out of Scope

- **Any deploy.** Containerization is built and the songrec-in-container gate runs, but provisioning/Traefik/Postgres go-live is a follow-up — Phase 1 ends at green e2e-local.
- **Automated endpoint/feature tests** (deferred by the testing decision; manual curl is the gate).
- **Phase 2: licensed recognition** (AudD/ACRCloud) — songrec is the Phase-1 engine.
- **Board firmware** (Board 1 ingest/lyrics, Board 2 display), the **UART link**, and **WiFi onboarding** — later migration phases.
- **Device-fleet provisioning / token issuance UI** — Phase 1 seeds one device token by hand; the registry/expiry business model is Phase 3.
- **Postgres-scale concerns** beyond the config switch; **audio-retention cache** tuning; **Musixmatch richsync** lyrics.

## Further Notes

- `match_offset` risk is retired: songrec returns `matches[].offset` exactly like shazamio (verified), so the progress bar and lyrics anchor work.
- `songrec 0.7.3` is installed locally (`/usr/bin/songrec`), so e2e-local needs no container for recognition.
- `T` (freshness timeout) must exceed Board 1's real ingest cadence; the default is a placeholder to tune once the firmware cadence is known.
- The "device talks only to our API" thesis takes one deliberate carve-out: Cloudinary's CDN (our infra) serves art — Apple's CDN stays hidden from the device.
- Redact any real device tokens / Cloudinary secrets from commits.
