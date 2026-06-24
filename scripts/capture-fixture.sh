#!/usr/bin/env bash
#
# Throwaway test-fixture capture. Transcodes a window of any audio file to the
# WAV format Board 1 uploads (16 kHz mono S16 LE), runs songrec on it, and — on
# a match — saves the WAV + the raw Shazam JSON under tests/fixtures/.
#
# Usage: scripts/capture-fixture.sh <input-audio> [start-seconds] [duration] [name]
#   <input-audio>   any file ffmpeg can read (flac/mp3/m4a/wav/…)
#   start-seconds   offset into the track to grab (default 40 — into the song)
#   duration        seconds to capture (default 12; Board 1 uses ~8–18 s)
#   name            fixture basename (default "today")
#
set -euo pipefail

IN=${1:?usage: capture-fixture.sh <input-audio> [start] [dur] [name]}
START=${2:-40}
DUR=${3:-12}
NAME=${4:-today}

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
FIX="$ROOT/tests/fixtures"
WAV="$FIX/$NAME.wav"
mkdir -p "$FIX"

echo "→ transcoding ${DUR}s @ ${START}s of: $IN"
ffmpeg -nostdin -loglevel error -y \
  -ss "$START" -t "$DUR" -i "$IN" \
  -ac 1 -ar 16000 -sample_fmt s16 \
  "$WAV"
echo "  wrote $WAV ($(du -h "$WAV" | cut -f1))"

echo "→ recognizing with songrec…"
JSON="$(songrec audio-file-to-recognized-song "$WAV")"

TITLE="$(echo "$JSON" | python3 -c 'import sys,json; t=json.load(sys.stdin).get("track"); print(t.get("title") if t else "")' 2>/dev/null || true)"
ARTIST="$(echo "$JSON" | python3 -c 'import sys,json; t=json.load(sys.stdin).get("track"); print(t.get("subtitle") if t else "")' 2>/dev/null || true)"

if [ -z "$TITLE" ]; then
  echo "✗ no match (try a different start offset, e.g. deeper into the song)"
  exit 1
fi

echo "$JSON" > "$FIX/$NAME-recognized.json"
echo "✓ matched: \"$TITLE\" — $ARTIST"
echo "  saved $FIX/$NAME.wav + $FIX/$NAME-recognized.json"
