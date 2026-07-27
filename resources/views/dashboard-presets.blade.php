<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $device->name }} — WLED presets</title>
    {{-- NOTE (mixed content): the browser talks to the WLED board over http:// directly (WLED
         serves Access-Control-Allow-Origin: *). This works only while THIS dashboard is served
         over http on the LAN — an https dashboard would block the browser→board calls. --}}
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #0b0d12; color: #e7e9ee; font: 14px/1.45 system-ui, sans-serif; }
        a { color: #60a5fa; text-decoration: none; } a:hover { text-decoration: underline; }
        header { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 14px;
            flex-wrap: wrap; padding: 12px 20px; background: #0e1117ee; backdrop-filter: blur(6px);
            border-bottom: 1px solid #1d232e; }
        header h1 { font-size: 16px; margin: 0; font-weight: 600; }
        .spacer { flex: 1; }
        .dim { color: #6b7280; }
        button.link, .btn { background: none; border: 1px solid #2a3340; color: #b6bdca; padding: 5px 11px;
            border-radius: 8px; font-size: 12px; cursor: pointer; }
        .btn:hover { border-color: #3a4658; color: #e7e9ee; }
        .btn.primary { background: #1d3a6b; border-color: #285091; color: #dbe6fb; }
        .btn.danger { border-color: #4a2530; color: #f0a0ac; }
        .btn:disabled { opacity: .4; cursor: not-allowed; }
        main { padding: 20px; max-width: 1000px; margin: 0 auto; }
        .panel { background: #141821; border: 1px solid #1f2632; border-radius: 14px; padding: 16px; margin-bottom: 16px; }
        .panel h3 { margin: 0 0 12px; font-size: 12px; text-transform: uppercase; letter-spacing: .05em; color: #8b93a4; font-weight: 600; }
        .row { display: flex; align-items: center; gap: 10px; padding: 8px 6px; border-bottom: 1px solid #171c26; }
        .row:last-child { border: 0; }
        .row .name { font-weight: 600; }
        .row .meta { color: #8b93a4; font-size: 12px; }
        .row .grow { flex: 1; }
        .badge { font-size: 10px; text-transform: uppercase; letter-spacing: .04em; padding: 2px 7px;
            border-radius: 999px; font-weight: 700; background: #14361f; color: #4ade80; }
        input[type=text], input[type=search], input[type=number], select { background: #0c0f15; color: #e7e9ee; border: 1px solid #2a3340;
            border-radius: 8px; padding: 6px 9px; font: inherit; font-size: 13px; }
        input[type=range] { width: 100%; }
        input[type=color] { width: 44px; height: 30px; border: 1px solid #2a3340; border-radius: 6px; background: #0c0f15; }
        label.fld { display: block; margin: 12px 0; font-size: 12px; color: #9aa3b2; }
        label.fld .lv { color: #e7e9ee; float: right; font-variant-numeric: tabular-nums; }
        .note { color: #8b93a4; font-size: 12px; margin: 4px 0 0; }
        .modal { display: none; position: fixed; inset: 0; background: #000a; z-index: 20; padding: 40px 20px; overflow: auto; }
        .modal.open { display: block; }
        .sheet { max-width: 560px; margin: 0 auto; background: #141821; border: 1px solid #262d3a; border-radius: 14px; }
        .sheet-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 16px 18px;
            border-bottom: 1px solid #1f2632; position: sticky; top: 0; background: #141821; border-radius: 14px 14px 0 0; }
        .sheet-body { padding: 16px 18px; }
        .sheet-foot { display: flex; gap: 10px; justify-content: flex-end; padding: 14px 18px; border-top: 1px solid #1f2632; }
        .colors { display: flex; gap: 14px; margin: 12px 0; }
        .pallist { margin-top: 4px; max-height: 240px; overflow: auto; border: 1px solid #2a3340;
            border-radius: 8px; background: #0c0f15; }
        .pal { padding: 5px 8px; cursor: pointer; }
        .pal:hover { background: #1a2130; }
        .pal.sel { background: #1e3a5f; }
        .pal .nm { font-size: 12px; color: #e7e9ee; }
        .pal .bar { height: 10px; border-radius: 3px; margin-top: 3px; }
        .err { color: #f87171; } .ok { color: #4ade80; }
        .hostbar { display: flex; gap: 10px; align-items: center; }
    </style>
</head>
<body>
    <header>
        <a href="/dashboard/device/{{ $device->id }}">‹ {{ $device->name }}</a>
        <h1>WLED presets</h1>
        <span class="spacer"></span>
        <span id="status" class="dim">—</span>
        <button class="btn" onclick="loadAll()">Refresh</button>
        <form method="POST" action="/logout">@csrf<button class="link">Sign out</button></form>
    </header>

    <main>
        {{-- Host settings: where the board's WLED lives on the LAN. --}}
        <div class="panel">
            <h3>Board WLED host</h3>
            <form method="POST" action="/dashboard/device/{{ $device->id }}/wled-host" class="hostbar">
                @csrf
                <input type="text" name="wled_host" placeholder="192.168.1.117"
                       value="{{ rtrim(preg_replace('#^https?://#i', '', trim((string) $device->wled_host)), '/') }}" style="flex:1">
                <button class="btn primary">Save host</button>
            </form>
            <p class="note">The browser talks to <code>http://&lt;host&gt;</code> directly. Keep this dashboard on http (not https) or the browser blocks board calls.</p>
        </div>

        <div id="app" style="display:none">
            {{-- (a) Saved presets --}}
            <div class="panel">
                <h3>Saved presets <button class="btn primary" style="float:right" onclick="openEditor(null)">+ Add preset</button></h3>
                <div id="presetList"><div class="dim">—</div></div>
            </div>

            {{-- (b) Cycle order (needs the firmware npcycle support to take effect on the board) --}}
            <div class="panel">
                <h3>Mode-knob cycle order</h3>
                <div id="cycleList"></div>
                <div class="row" style="border:0">
                    <select id="cycleAdd"></select>
                    <button class="btn" onclick="cycleAddSel()">Add to cycle</button>
                    <span class="grow"></span>
                    <label style="font-size:13px"><input type="checkbox" id="cycleLyrics"> append Lyrics</label>
                    <button class="btn primary" onclick="saveCycle()">Save order</button>
                </div>
                <p class="note" id="cycleNote"></p>
            </div>
        </div>

        <div id="offline" class="panel" style="display:none">
            <span class="err">Can't reach the board.</span> Set the host above and make sure WLED is on the LAN, then Refresh.
        </div>
    </main>

    {{-- (c) Add/Edit effect editor --}}
    <div class="modal" id="editor">
        <div class="sheet">
            <div class="sheet-head">
                <span class="lm-title" id="edTitle">Add preset</span>
                <button class="btn" onclick="closeEditor()">Close</button>
            </div>
            <div class="sheet-body">
                <label class="fld">Name<br><input type="text" id="edName" style="width:100%;margin-top:4px" placeholder="My look"></label>
                <label class="fld">Effect<br>
                    <input type="search" id="edFxFilter" placeholder="Search effects…" style="width:100%;margin-top:4px" oninput="renderFxOptions(this.value)">
                    <select id="edFx" size="8" style="width:100%;margin-top:4px"></select></label>
                <div id="edPalWrap"><label class="fld">Palette<br>
                    <input type="search" id="edPalFilter" placeholder="Search palettes…" style="width:100%;margin-top:4px" oninput="renderPalOptions(this.value)">
                    <div id="edPal" class="pallist"></div></label></div>
                <div id="edSliders"></div>
                <div class="colors" id="edColors"></div>
                <p class="note">Live preview writes segment 0 on the board as you edit — it stays on the last preview until you Activate a preset or turn the knob.</p>
            </div>
            <div class="sheet-foot">
                <span id="edMsg" class="note" style="margin-right:auto"></span>
                <button class="btn danger" id="edDelete" onclick="deleteEditing()" style="display:none">Delete</button>
                <button class="btn primary" onclick="savePreset()">Save preset</button>
            </div>
        </div>
    </div>

    <script>
        {{-- Tolerate a stored host that already has a scheme/trailing slash so we never build
             http://http://… (which reads as unreachable). saveWledHost also strips it on write. --}}
        @php $wledHost = rtrim(preg_replace('#^https?://#i', '', trim((string) $device->wled_host)), '/'); @endphp
        const WLED = @json($wledHost ? 'http://'.$wledHost : null);
        const setStatus = (t, cls) => { const s = document.getElementById('status'); s.textContent = t; s.className = cls || 'dim'; };

        // --- board state (fetched browser-direct; CORS *) ---
        let effNames = [], fxData = [], palNames = [], presets = {}, cycle = { cycle: [], lyrics: true };
        let palDefs = {};                // palette id -> /json/palx colour definition (for the swatch gradients)
        let lyricsOn = false;            // board's live lyrics mode (state.nplyrics); knob can change it too
        let editingSlot = null;          // null = new preset; else the slot id being edited
        let previewTimer = null;

        const wget = p => fetch(WLED + p).then(r => r.ok ? r.json() : Promise.reject(r.status));
        // WLED reserves blank preset slots (preset 0, deleted ids) as whitespace runs, so
        // /presets.json is NOT strictly valid JSON once any preset is saved ({<spaces>,"10":…}).
        // Strip the blank-slot artifacts before parsing, or JSON.parse throws and the page dies.
        const wgetPresets = () => fetch(WLED + '/presets.json').then(r => r.ok ? r.text() : Promise.reject(r.status))
            .then(t => JSON.parse(t.replace(/\{\s*,/g, '{').replace(/,\s*,/g, ',').replace(/,\s*\}/g, '}')));
        const wpost = obj => fetch(WLED + '/json/state', {
            method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(obj),
        });
        const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

        async function loadAll() {
            if (!WLED) { document.getElementById('offline').style.display = ''; setStatus('no host set'); return; }
            setStatus('loading…');
            try {
                // npcycle.json may 404 before the firmware/seed lands — tolerate it (empty cycle).
                const [eff, fxd, pal, ps, st] = await Promise.all([
                    wget('/json/eff'), wget('/json/fxdata'), wget('/json/pal'), wgetPresets(),
                    wget('/json/state').catch(() => ({})),   // nplyrics needs the usermod build; tolerate older firmware
                ]);
                effNames = eff; fxData = fxd; palNames = pal; presets = ps;
                lyricsOn = st.nplyrics === true;
                await loadPalx();
                cycle = await wget('/npcycle.json').catch(() => ({ cycle: [], lyrics: true }));
                if (!Array.isArray(cycle.cycle)) cycle = { cycle: [], lyrics: true };
                document.getElementById('app').style.display = '';
                document.getElementById('offline').style.display = 'none';
                renderPresets(); renderCycle();
                setStatus('connected', 'ok');
            } catch (e) {
                document.getElementById('offline').style.display = '';
                document.getElementById('app').style.display = 'none';
                setStatus('unreachable', 'err');
            }
        }

        // Preset slots present on the board (skip 0 = reserved / the "current state" slot).
        const presetEntries = () => Object.entries(presets)
            .filter(([id, p]) => +id > 0 && p && (p.n || p.seg)).map(([id, p]) => [+id, p]);
        const fxOf = p => (p.seg && p.seg[0] && p.seg[0].fx != null) ? p.seg[0].fx : null;

        function renderPresets() {
            const rows = presetEntries().map(([id, p]) => {
                const fx = fxOf(p);
                const inCycle = cycle.cycle.includes(id);
                return `<div class="row">
                    <span class="name">${esc(p.n || 'Preset ' + id)}</span>
                    <span class="meta">#${id}${fx != null ? ' · ' + esc(effNames[fx] || 'fx ' + fx) : ''}</span>
                    ${inCycle ? '<span class="badge">in cycle</span>' : ''}
                    <span class="grow"></span>
                    <button class="btn" onclick="activate(${id})">Activate</button>
                    <button class="btn" onclick="openEditor(${id})">Edit</button>
                    <button class="btn danger" onclick="delPreset(${id})">Delete</button>
                </div>`;
            });
            // Lyrics isn't a preset — it's the virtual mode the knob cycles to, so it gets its own
            // row rather than a slot. Activating any real preset leaves it (same as press-home).
            const lyr = `<div class="row">
                <span class="name">Lyrics</span>
                <span class="meta">synced words over ${esc(cycle.cycle.length ? nameOfSlot(cycle.cycle[0]) : 'the running look')}</span>
                ${lyricsOn ? '<span class="badge">on</span>' : ''}
                <span class="grow"></span>
                <button class="btn${lyricsOn ? '' : ' primary'}" onclick="setLyrics(${!lyricsOn})">${lyricsOn ? 'Stop' : 'Activate'}</button>
            </div>`;
            document.getElementById('presetList').innerHTML = lyr +
                (rows.length ? rows.join('') : '<div class="dim">No presets saved on the board.</div>');
        }
        const nameOfSlot = id => (presets[id] && presets[id].n) || ('preset ' + id);

        async function setLyrics(on) {
            await wpost({ nplyrics: on });
            lyricsOn = on;
            renderPresets();
        }
        async function activate(id) {
            await wpost({ ps: id, nplyrics: false });   // picking a look leaves lyrics mode
            lyricsOn = false;
            renderPresets();
        }
        async function delPreset(id) {
            if (!confirm('Delete preset #' + id + '?')) return;
            await wpost({ pdel: id });
            presets = await wgetPresets();
            renderPresets(); renderCycle();
        }

        // --- (b) cycle order ---
        function renderCycle() {
            document.getElementById('cycleLyrics').checked = cycle.lyrics !== false;
            const list = cycle.cycle.map((id, i) => {
                const p = presets[id];
                const nm = p ? (p.n || 'Preset ' + id) : 'Look ' + id + ' (missing)';
                return `<div class="row">
                    <span class="dim">${i + 1}.</span>
                    <span class="name">${esc(nm)}</span><span class="meta">#${id}</span>
                    <span class="grow"></span>
                    <button class="btn" onclick="cycleMove(${i},-1)" ${i === 0 ? 'disabled' : ''}>↑</button>
                    <button class="btn" onclick="cycleMove(${i},1)" ${i === cycle.cycle.length - 1 ? 'disabled' : ''}>↓</button>
                    <button class="btn danger" onclick="cycleRemove(${i})">✕</button>
                </div>`;
            });
            document.getElementById('cycleList').innerHTML = list.length ? list.join('') : '<div class="dim">Empty — add presets below.</div>';
            // "add to cycle" dropdown = presets not already in the cycle
            const avail = presetEntries().filter(([id]) => !cycle.cycle.includes(id));
            document.getElementById('cycleAdd').innerHTML = avail.length
                ? avail.map(([id, p]) => `<option value="${id}">${esc(p.n || 'Preset ' + id)} (#${id})</option>`).join('')
                : '<option value="">— all presets in cycle —</option>';
            document.getElementById('cycleNote').textContent =
                'Order the mode knob steps through (and the labels Board 2 shows). "Save order" writes it live to the board — needs the npcycle firmware.';
        }
        function cycleMove(i, d) {
            const j = i + d; if (j < 0 || j >= cycle.cycle.length) return;
            [cycle.cycle[i], cycle.cycle[j]] = [cycle.cycle[j], cycle.cycle[i]];
            renderCycle();
        }
        function cycleRemove(i) { cycle.cycle.splice(i, 1); renderCycle(); }
        function cycleAddSel() {
            const v = document.getElementById('cycleAdd').value;
            if (v) { cycle.cycle.push(+v); renderCycle(); }
        }
        async function saveCycle() {
            cycle.lyrics = document.getElementById('cycleLyrics').checked;
            const r = await wpost({ npcycle: { cycle: cycle.cycle, lyrics: cycle.lyrics } });
            setStatus(r.ok ? 'cycle saved' : 'cycle save failed', r.ok ? 'ok' : 'err');
        }

        // --- (c) effect editor ---
        // fxdata metadata for effect i: "sliders;colors;palette;flags;defaults".
        //   sliders  comma-split → [Speed(sx), Intensity(ix), c1, c2, c3]; ''=unused, '!'=default label
        //   colors   comma-split → up to 3 col[] pickers; ''=unused
        //   palette  non-empty   → show palette dropdown
        //   defaults comma-split k=v → seed sx/ix/pal/c1..c3
        function parseFx(i) {
            const m = (fxData[i] || '').split(';');
            const defaults = {};
            (m[4] || '').split(',').forEach(kv => { const [k, v] = kv.split('='); if (k) defaults[k] = +v; });
            return {
                sliders: (m[0] || '').split(','),
                colors: (m[1] || '').split(','),
                pal: (m[2] || ''),
                defaults,
            };
        }
        const SLIDER_KEYS = ['sx', 'ix', 'c1', 'c2', 'c3'];
        const SLIDER_DEF = ['Speed', 'Intensity', 'Custom 1', 'Custom 2', 'Custom 3'];
        const COLOR_DEF = ['Color', 'Background', 'Tertiary'];

        // /json/palx is paginated ({m: last page index, p: {id: def}}) — walk it once at load.
        // Sequential on purpose: 10 parallel fetches at an ESP32 is rude for a cosmetic feature.
        async function loadPalx() {
            for (let p = 0, max = 0; p <= max; p++) {
                const pg = await wget('/json/palx?page=' + p).catch(() => null);
                if (!pg) break;
                max = pg.m || 0;
                Object.assign(palDefs, pg.p || {});
            }
        }

        // A palx entry is a list of [pos,r,g,b] stops, or of tokens: 'r' = random,
        // 'c1'..'c3' = the segment's own colours (so those previews track the pickers below).
        function palCss(def) {
            if (!Array.isArray(def) || !def.length) return '#333';
            const segCol = i => (editSeg.col && editSeg.col[i]) ? rgbToHex(editSeg.col[i]) : ['#ff0000', '#000000', '#ffffff'][i] ;
            const stops = def.map((e, i) => {
                if (Array.isArray(e)) return `${rgbToHex(e.slice(1))} ${(e[0] / 255 * 100).toFixed(1)}%`;
                const c = e === 'r' ? `hsl(${Math.round(i * 360 / def.length)} 90% 55%)` : segCol(+String(e)[1] - 1);
                return `${c} ${def.length > 1 ? (i / (def.length - 1) * 100).toFixed(1) : 0}%`;
            });
            if (stops.length === 1) stops.push(stops[0].replace(/ [\d.]+%$/, ' 100%'));
            return `linear-gradient(90deg,${stops.join(',')})`;
        }

        // Palette picker: every palette the board reports, name-filtered, each with its gradient.
        function renderPalOptions(q = '') {
            q = q.trim().toLowerCase();
            const cur = editSeg.pal ?? 0;
            document.getElementById('edPal').innerHTML = palNames
                .map((n, i) => [n, i])
                .filter(([n, i]) => i === cur || n.toLowerCase().includes(q))
                .map(([n, i]) => `<div class="pal${i === cur ? ' sel' : ''}" onclick="pickPal(${i})">
                    <div class="nm">${esc(n)}</div><div class="bar" style="background:${palCss(palDefs[i])}"></div></div>`).join('');
            document.querySelector('#edPal .sel')?.scrollIntoView({ block: 'nearest' });
        }
        function pickPal(i) { editSeg.pal = i; renderPalOptions(document.getElementById('edPalFilter').value); preview(); }

        // Effect list sorted by name + substring filter — 200+ effects in firmware order is unfindable.
        // The selected effect is always kept in the list so filtering can never silently reset it to fx 0.
        function renderFxOptions(q = '', keepFx) {
            const sel = document.getElementById('edFx');
            const cur = keepFx != null ? keepFx : +sel.value;
            q = q.trim().toLowerCase();
            sel.innerHTML = effNames
                .map((n, i) => [n, i])
                .filter(([n, i]) => i === cur || n.toLowerCase().includes(q))
                .sort((a, b) => a[0].localeCompare(b[0], undefined, { numeric: true }))
                .map(([n, i]) => `<option value="${i}">${esc(n)}</option>`).join('');
            sel.value = cur;
        }

        function openEditor(slot) {
            editingSlot = slot;
            const p = slot != null ? presets[slot] : null;
            const seg = p && p.seg && p.seg[0] ? p.seg[0] : {};
            document.getElementById('edTitle').textContent = slot != null ? ('Edit preset #' + slot) : 'Add preset';
            document.getElementById('edName').value = p ? (p.n || '') : '';
            document.getElementById('edDelete').style.display = slot != null ? '' : 'none';
            document.getElementById('edMsg').textContent = '';
            // effect dropdown
            const fxSel = document.getElementById('edFx');
            document.getElementById('edFxFilter').value = '';
            renderFxOptions('', seg.fx != null ? seg.fx : 0);
            editSeg = { ...seg };   // working copy of the segment we preview/save
            document.getElementById('edPalFilter').value = '';
            fxSel.onchange = () => { applyFxDefaults(+fxSel.value); renderEditorControls(); preview(); };
            renderEditorControls();
            document.getElementById('editor').classList.add('open');
        }
        let editSeg = {};

        // When the effect changes, seed any missing slider/palette values from its fxdata defaults.
        function applyFxDefaults(fx) {
            const f = parseFx(fx);
            SLIDER_KEYS.forEach((k, i) => { if (f.sliders[i] && f.sliders[i] !== '') editSeg[k] = editSeg[k] ?? (f.defaults[k] ?? 128); });
            if (f.pal && f.pal !== '') editSeg.pal = editSeg.pal ?? (f.defaults.pal ?? 0);
        }

        function renderEditorControls() {
            const fx = +document.getElementById('edFx').value;
            const f = parseFx(fx);
            // palette
            document.getElementById('edPalWrap').style.display = (f.pal && f.pal !== '') ? '' : 'none';
            renderPalOptions(document.getElementById('edPalFilter').value);
            // sliders
            document.getElementById('edSliders').innerHTML = SLIDER_KEYS.map((key, i) => {
                const tok = f.sliders[i];
                if (tok === undefined || tok === '') return '';
                const lbl = (tok === '!' ? SLIDER_DEF[i] : tok);
                const val = editSeg[key] ?? (f.defaults[key] ?? 128);
                editSeg[key] = val;
                return `<label class="fld">${esc(lbl)}<span class="lv" id="lv_${key}">${val}</span>
                    <input type="range" min="0" max="255" value="${val}" oninput="onSlider('${key}',this.value)"></label>`;
            }).join('');
            // colors
            document.getElementById('edColors').innerHTML = COLOR_DEF.map((def, i) => {
                const tok = f.colors[i];
                if (tok === undefined || tok === '') return '';
                const lbl = (tok === '!' ? def : tok);
                const cur = (editSeg.col && editSeg.col[i]) ? rgbToHex(editSeg.col[i]) : (i === 0 ? '#ffffff' : '#000000');
                return `<label class="fld" style="margin:0">${esc(lbl)}<br>
                    <input type="color" value="${cur}" oninput="onColor(${i},this.value)"></label>`;
            }).join('');
        }
        function onSlider(key, v) { editSeg[key] = +v; document.getElementById('lv_' + key).textContent = v; preview(); }
        function onColor(i, hex) {
            editSeg.col = editSeg.col || [[255,255,255],[0,0,0],[0,0,0]];
            editSeg.col[i] = hexToRgb(hex);
            renderPalOptions(document.getElementById('edPalFilter').value);   // the * Color N palettes preview these
            preview();
        }
        const hexToRgb = h => [1, 3, 5].map(o => parseInt(h.substr(o, 2), 16));
        const rgbToHex = a => '#' + a.slice(0, 3).map(x => (+x).toString(16).padStart(2, '0')).join('');

        // Build the segment payload from the working copy + current effect.
        function buildSeg() {
            const fx = +document.getElementById('edFx').value;
            const seg = { id: 0, fx, on: true };
            SLIDER_KEYS.forEach(k => { if (editSeg[k] != null) seg[k] = editSeg[k]; });
            if (editSeg.pal != null) seg.pal = editSeg.pal;
            if (editSeg.col) seg.col = editSeg.col;
            return seg;
        }
        // Debounced live preview onto segment 0.
        function preview() {
            clearTimeout(previewTimer);
            previewTimer = setTimeout(() => wpost({ seg: [buildSeg()] }), 150);
        }

        async function savePreset() {
            const name = document.getElementById('edName').value.trim() || ('Preset');
            const slot = editingSlot != null ? editingSlot : firstFreeSlot();
            if (slot == null) { document.getElementById('edMsg').innerHTML = '<span class="err">No free preset slot (1–250 full).</span>'; return; }
            const r = await wpost({ psave: slot, n: name, seg: [buildSeg()] });
            if (!r.ok) { document.getElementById('edMsg').innerHTML = '<span class="err">Save failed.</span>'; return; }
            presets = await wgetPresets();
            closeEditor(); renderPresets(); renderCycle();
        }
        async function deleteEditing() {
            if (editingSlot == null) return;
            await delPreset(editingSlot);
            closeEditor();
        }
        const firstFreeSlot = () => { for (let i = 1; i <= 250; i++) if (!presets[i]) return i; return null; };
        const closeEditor = () => document.getElementById('editor').classList.remove('open');

        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeEditor(); });
        loadAll();
    </script>
</body>
</html>
