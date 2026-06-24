# Now-Playing cloud service

The multi-tenant recognition "brain" for the ESP32 appliance. Board 1 (the room
ear) uploads mic audio; this Laravel service recognizes the song and serves now-
playing state, art, tracklist, and synced lyrics to both boards. See
[`docs/cloud-service-design.md`](docs/cloud-service-design.md) for the frozen
contract; `nowplaying/docs/adr/0002-…` for the stack decision.

## Language

**Appliance**:
One physical unit (one guitar body = Board 1 + Board 2). The unit of tenancy: one
appliance = one tenant, one `device_secret`. Both boards authenticate as the same
tenant.
_Avoid_: "device" when you mean the whole unit — a board is also a device.

**Tenant**:
The isolation boundary for now-playing state. Keyed by the `Device` a Sanctum token
resolves to. The service never mixes two appliances' tracks.

**Ingest**:
A `POST /ingest` — Board 1 uploading one mic WAV window. The recognition trigger,
and the *only* signal the server receives about the room. Board 1 RMS-gates it, so
a silent room sends none.

**Miss**:
An ingest that arrived (room was non-silent — Board 1 already gated it) but did not
recognize. Misses drive the idle decision; they are **not** silence.
_Avoid_: conflating a miss with silence — the server never sees silence, only the
absence of ingests.

**Freshness timeout (`T`)**:
The wall-clock since the last ingest past which a `playing` track folds into `idle`.
The server-side stand-in for the appliance's old silence-shortcut: when the room
goes quiet, ingests stop and *no signal arrives*, so `T` is what ends "playing".

**State** (`setup` / `playing` / `idle`):
The mode the server reports for a device, **derived on read** from stored signals
(`current_track`, `last_ingest_at`, `miss_count`) — never stored as an enum. Board 2
renders it dumb. `idle` covers both "run of misses" and "stale" (one screen: the
mosaic).

**Recent ring**:
The per-device newest-first list of heard albums backing the idle mosaic. A port of
the appliance's `np_idle` ring (cap 90). Deduped by **album-key**, not by Apple id.

**Album-key vs apple_id vs collectionId** (three identities, three jobs):
- **album-key** — `(artist, album-name)` (or `(artist, title)` for a single): how the
  mosaic **dedups** tiles. Known at match time.
- **apple_id** — the iTunes **trackId**: how a tile is **tapped** (`/album/{id}`) and
  how the track cache is keyed.
- **collectionId** — the iTunes **albumId**: how a tracklist is **cached** fleet-wide.
  Resolved lazily from an `apple_id`.
_Avoid_: a single "album id" — collapsing these splits albums or breaks tap.

**Server-relative position**:
`position_s` reported as the track position *at the moment of the response*; the
board advances it locally from receipt. No shared clock, no `anchor_epoch_ms` —
immune to ESP32 clock skew. Re-anchored every poll.

**songrec**:
The Rust Shazam-client **binary** the service shells out to for recognition (not
shazamio). Emits the same Shazam JSON the appliance's `recognizer.py` parses.

**Metadata worker**:
The queued `FetchTrackMetadata` job that resolves duration → tracklist → lyrics
**off the request path**, best-effort and cached. `/ingest` recognizes inline but
never waits on metadata.

**Cover URL**:
A **Cloudinary** fetch/transform delivery URL the server hands the boards. Cloudinary
fetches + caches + resizes the Apple artwork; the device never touches the Apple CDN.

**Port spec / test oracle**:
The appliance's Python (`recognizer.py`, `np_idle`, `np_album`, `np_progress`) — not
a runtime dependency here, but the **specification** the PHP port is written and
tested against. `np_silence`/`np_setup` are explicitly **not** ported.
