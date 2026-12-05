/* =====================================================================
   SimplePage – GLB (glTF 2.0) → Punktwolke für die Hintergrund-Animation (assets/js/animation.js)
   Läuft komplett im Browser: Die .glb-Datei verlässt den Rechner nie, zum Server geht nur die fertige Punktwolke.

   window.SPGlb.convert(arrayBuffer, opts, onProgress) → Promise<data>
     opts: { points: 5000..40000, name, credit, edges: 0..0.6 (Anteil der Punkte auf Knickkanten; Standard .45), fixNormals: true }
     onProgress(anteil 0..1, text)
     data: { n, w: [], p, t, o, m: { name, credit } } – genau das Format von window.SP_POINTS[schlüssel] (Art „Objekt“)
   window.SPGlb.inspect(arrayBuffer) → { meshes, triangles, compressed, generator } (nur die JSON-Beschreibung)

   - liest Knoten-Hierarchie (Matrix/TRS), alle Dreiecke (TRIANGLES, indiziert oder nicht)
   - verteilt Punkte flächengewichtet auf der Oberfläche, ein Teil liegt auf Knickkanten (Form wirkt gezeichnet)
   - Typ je Knoten-/Materialname: Glas → 1, Lichter → 2, sonst 0
   - Ausgabe: x = Länge (längste waagerechte Ausdehnung, vorn +), y = Höhe, z = Breite; auf ±1000 normiert
   Große Dateien: Berechnung in einem Web Worker (glb2points-worker.js), damit der Tab nicht einfriert.
   ===================================================================== */
(function (root) {
    'use strict';

    class GlbError extends Error {}
    const fail = (msg) => { throw new GlbError(msg); };

    /* ------------------------------------------------------------------ GLB lesen */
    function readGlb(ab) {
        if (!(ab instanceof ArrayBuffer)) fail('Keine Datei übergeben.');
        if (ab.byteLength < 20) fail('Die Datei ist zu klein für ein 3D-Modell.');
        const dv = new DataView(ab);
        if (dv.getUint32(0, true) !== 0x46546c67) fail('Das ist keine GLB-Datei (binäres glTF 2.0). Bitte das Modell als .glb exportieren – z. B. in Blender: Datei → Exportieren → glTF 2.0, Format „glTF Binary (.glb)“.');
        if (dv.getUint32(4, true) !== 2) fail('Nur glTF Version 2 wird unterstützt.');
        let off = 12, json = null, bin = null;
        while (off + 8 <= ab.byteLength) {
            const len = dv.getUint32(off, true), type = dv.getUint32(off + 4, true);
            if (off + 8 + len > ab.byteLength) fail('Die GLB-Datei ist unvollständig (abgebrochener Download?).');
            if (type === 0x4e4f534a) {
                try { json = JSON.parse(new TextDecoder('utf-8').decode(new Uint8Array(ab, off + 8, len))); } catch (e) { fail('Die Beschreibung im Modell (JSON) ist beschädigt.'); }
            } else if (type === 0x004e4942 && !bin) bin = new Uint8Array(ab, off + 8, len);
            off += 8 + len;
        }
        if (!json) fail('Die GLB-Datei enthält keine Modell-Beschreibung.');
        return { json, bin };
    }
    function compressedExt(json) {
        return (json.extensionsUsed || []).concat(json.extensionsRequired || []).filter((e) => /draco|meshopt/i.test(e));
    }
    function checkCompressed(json) {
        const c = compressedExt(json);
        if (c.length) fail('Dieses Modell ist komprimiert (' + [...new Set(c)].join(', ') + ') und kann im Browser nicht gelesen werden. '
            + 'Bitte ohne Kompression exportieren – in Blender beim glTF-Export „Komprimierung“ (Draco) ausschalten – oder mit einem Werkzeug wie gltf-transform entpacken.');
    }
    // Daten eines Buffers: 0 = BIN-Abschnitt der GLB, sonst eingebettete data:-Adresse (externe Dateien gehen nicht)
    function bufferData(json, bin, i) {
        const b = (json.buffers || [])[i];
        if (!b) fail('Das Modell verweist auf einen fehlenden Datenblock.');
        if (b.uri === undefined) { if (!bin) fail('Die GLB-Datei enthält keine Geometrie-Daten.'); return bin; }
        const m = /^data:[^;,]*;base64,(.*)$/.exec(b.uri);
        if (!m) fail('Das Modell lädt Daten aus einer zweiten Datei („' + String(b.uri).slice(0, 60) + '“). Bitte als einzelne .glb-Datei exportieren (alles eingebettet).');
        const s = atob(m[1]), u = new Uint8Array(s.length);
        for (let k = 0; k < s.length; k++) u[k] = s.charCodeAt(k);
        return u;
    }

    const COMP = { 5120: [1, 'getInt8', 127], 5121: [1, 'getUint8', 255], 5122: [2, 'getInt16', 32767], 5123: [2, 'getUint16', 65535], 5125: [4, 'getUint32', 1], 5126: [4, 'getFloat32', 1] };
    const NUM = { SCALAR: 1, VEC2: 2, VEC3: 3, VEC4: 4, MAT2: 4, MAT3: 9, MAT4: 16 };

    /* ------------------------------------------------------------------ Matrizen (4×4, spaltenweise wie glTF) */
    const I = () => [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1];
    function mul(a, b) { const o = new Array(16).fill(0); for (let c = 0; c < 4; c++) for (let r = 0; r < 4; r++) for (let k = 0; k < 4; k++) o[c * 4 + r] += a[k * 4 + r] * b[c * 4 + k]; return o; }
    function trs(n) {
        if (n.matrix) return n.matrix.slice();
        const [tx, ty, tz] = n.translation || [0, 0, 0], [x, y, z, w] = n.rotation || [0, 0, 0, 1], [sx, sy, sz] = n.scale || [1, 1, 1];
        return [(1 - 2 * (y * y + z * z)) * sx, (2 * (x * y + z * w)) * sx, (2 * (x * z - y * w)) * sx, 0,
            (2 * (x * y - z * w)) * sy, (1 - 2 * (x * x + z * z)) * sy, (2 * (y * z + x * w)) * sy, 0,
            (2 * (x * z + y * w)) * sz, (2 * (y * z - x * w)) * sz, (1 - 2 * (x * x + y * y)) * sz, 0, tx, ty, tz, 1];
    }
    const ap = (m, x, y, z) => [m[0] * x + m[4] * y + m[8] * z + m[12], m[1] * x + m[5] * y + m[9] * z + m[13], m[2] * x + m[6] * y + m[10] * z + m[14]];

    /* ------------------------------------------------------------------ Base64 ohne Node-Buffer */
    function b64(ta) {
        const u = new Uint8Array(ta.buffer, ta.byteOffset, ta.byteLength);
        let s = '';
        for (let i = 0; i < u.length; i += 0x8000) s += String.fromCharCode.apply(null, u.subarray(i, i + 0x8000));
        return btoa(s);
    }

    /* ------------------------------------------------------------------ Wachsende Felder (Millionen Dreiecke ohne Objekt-Berge) */
    function growF32(n) { let a = new Float32Array(n), len = 0; return { push(v) { if (len === a.length) { const b = new Float32Array(a.length * 2); b.set(a); a = b; } a[len++] = v; }, get len() { return len; }, get arr() { return a; } }; }
    function growI32(n) { let a = new Int32Array(n), len = 0; return { push(v) { if (len === a.length) { const b = new Int32Array(a.length * 2); b.set(a); a = b; } a[len++] = v; }, get len() { return len; }, get arr() { return a; } }; }

    /* Typ je Teil nach Namen (Knoten, Mesh, Material): Glas → 1, Lichter → 2, sonst 0 */
    function typeOf(s) {
        s = s.toLowerCase();
        if (/glass|window|windscreen|windshield|scheibe|glas/.test(s)) return 1;
        if (/light|lamp|led|emiss|leucht/.test(s)) return 2;
        return 0;
    }

    /* ------------------------------------------------------------------ Kurzinfo (ohne Umwandlung) */
    function inspect(ab) {
        const { json } = readGlb(ab);
        const acc = json.accessors || [];
        let tris = 0;
        (json.meshes || []).forEach((m) => (m.primitives || []).forEach((p) => {
            if ((p.mode ?? 4) !== 4) return;
            const a = p.indices !== undefined ? acc[p.indices] : acc[(p.attributes || {}).POSITION];
            if (a) tris += Math.floor(a.count / 3);
        }));
        const comp = compressedExt(json);
        return { meshes: (json.meshes || []).length, triangles: tris,
            compressed: comp.length ? [...new Set(comp)] : null, generator: (json.asset || {}).generator || '' };
    }

    /* ------------------------------------------------------------------ Umwandlung (synchron; im Worker oder als Rückfall im Tab) */
    function convertSync(ab, opts, onProgress) {
        opts = opts || {};
        const prog = typeof onProgress === 'function' ? onProgress : () => {};
        const N = Math.max(5000, Math.min(40000, Math.round(+opts.points || 20000)));
        const EDGE_SHARE = Math.max(0, Math.min(0.6, opts.edges != null && opts.edges !== '' ? +opts.edges : 0.45));
        const FIXN = opts.fixNormals !== false;
        const COS_MAX = Math.cos(38 * Math.PI / 180);

        prog(0.01, 'Datei wird gelesen …');
        const { json, bin } = readGlb(ab);
        checkCompressed(json);
        if (!json.meshes || !json.meshes.length) fail('Das Modell enthält keine Geometrie (keine Meshes).');
        const nodesAll = json.nodes || [];
        const views = json.bufferViews || [], accs = json.accessors || [];
        const bufCache = {};
        const bufOf = (i) => (bufCache[i] = bufCache[i] || bufferData(json, bin, i));

        function accessor(i) {
            const a = accs[i];
            if (!a) fail('Das Modell ist fehlerhaft (Accessor ' + i + ' fehlt).');
            const comp = COMP[a.componentType], n = NUM[a.type];
            if (!comp || !n) fail('Unbekanntes Datenformat im Modell.');
            const out = new Float64Array(a.count * n);
            if (a.bufferView !== undefined) {
                const bv = views[a.bufferView], buf = bufOf(bv.buffer || 0);
                const dv = new DataView(buf.buffer, buf.byteOffset, buf.byteLength);
                const [size, get, norm] = comp, stride = bv.byteStride || size * n, base = (bv.byteOffset || 0) + (a.byteOffset || 0);
                const div = a.normalized ? norm : 1, minus = a.normalized && (a.componentType === 5120 || a.componentType === 5122);
                if (base + (a.count - 1) * stride + n * size > buf.byteLength) fail('Das Modell ist beschädigt (Daten außerhalb der Datei).');
                if (a.componentType === 5126 && stride === 12 && n === 3 && (buf.byteOffset + base) % 4 === 0) {
                    out.set(new Float32Array(buf.buffer, buf.byteOffset + base, a.count * 3));   // schneller Weg: dicht gepackte Positionen
                } else {
                    for (let k = 0; k < a.count; k++) {
                        const p = base + k * stride;
                        for (let c = 0; c < n; c++) {
                            let v = dv[get](p + c * size, true);
                            if (div !== 1) { v /= div; if (minus && v < -1) v = -1; }
                            out[k * n + c] = v;
                        }
                    }
                }
            }
            if (a.sparse) {   // dünn besetzte Änderungen (selten, z. B. Morph-Ziele)
                const sp = a.sparse, ib = views[sp.indices.bufferView], vb = views[sp.values.bufferView];
                const ibuf = bufOf(ib.buffer || 0), vbuf = bufOf(vb.buffer || 0);
                const idv = new DataView(ibuf.buffer, ibuf.byteOffset, ibuf.byteLength), vdv = new DataView(vbuf.buffer, vbuf.byteOffset, vbuf.byteLength);
                const [isz, iget] = COMP[sp.indices.componentType], [vsz, vget, vnorm] = comp;
                for (let k = 0; k < sp.count; k++) {
                    const at = idv[iget]((ib.byteOffset || 0) + (sp.indices.byteOffset || 0) + k * isz, true);
                    for (let c = 0; c < n; c++) {
                        let v = vdv[vget]((vb.byteOffset || 0) + (sp.values.byteOffset || 0) + (k * n + c) * vsz, true);
                        if (a.normalized) v /= vnorm;
                        out[at * n + c] = v;
                    }
                }
            }
            return out;
        }

        // Wurzelknoten der Szene (ohne Szene: alle Knoten, die nirgends Kind sind)
        const rootNodes = (() => {
            const sc = json.scenes && json.scenes[json.scene || 0];
            if (sc && sc.nodes) return sc.nodes;
            const kids = new Set(); nodesAll.forEach((n) => (n.children || []).forEach((c) => kids.add(c)));
            return nodesAll.map((_, i) => i).filter((i) => !kids.has(i));
        })();

        /* ---------- Dreiecke einsammeln ---------- */
        prog(0.04, 'Dreiecke werden gelesen …');
        let totalTris = 0;
        (json.meshes || []).forEach((m) => (m.primitives || []).forEach((p) => {
            const a = p.indices !== undefined ? accs[p.indices] : accs[(p.attributes || {}).POSITION];
            if (a) totalTris += Math.floor(a.count / 3);
        }));
        const TP = growF32(Math.max(1024, Math.min(totalTris, 1e6) * 9));   // 9 Koordinaten je Dreieck
        const TA = [], TT = [];   // Fläche, Typ – als normale Felder, später in typisierte umgewandelt
        let doneTris = 0, lastProg = 0;
        const walk = (ni, parent, names, seen) => {
            const n = nodesAll[ni];
            if (!n || seen.has(ni)) return;
            seen.add(ni);
            const m = mul(parent, trs(n)), nm = names + '/' + (n.name || '');
            if (n.mesh !== undefined && json.meshes[n.mesh]) {
                const mesh = json.meshes[n.mesh];
                for (const p of mesh.primitives || []) {
                    if ((p.mode ?? 4) !== 4 || !p.attributes || p.attributes.POSITION === undefined) continue;
                    const mat = p.material !== undefined && json.materials && json.materials[p.material] ? (json.materials[p.material].name || '') : '';
                    const t = typeOf(nm + ' ' + (mesh.name || '') + ' ' + mat);
                    const pos = accessor(p.attributes.POSITION), idx = p.indices !== undefined ? accessor(p.indices) : null;
                    const cnt = idx ? idx.length : pos.length / 3;
                    const vert = (q) => ap(m, pos[q * 3], pos[q * 3 + 1], pos[q * 3 + 2]);
                    for (let k = 0; k + 2 < cnt; k += 3) {
                        const ia = idx ? idx[k] : k, ib = idx ? idx[k + 1] : k + 1, ic = idx ? idx[k + 2] : k + 2;
                        const va = vert(ia), vb = vert(ib), vc = vert(ic);
                        const ux = vb[0] - va[0], uy = vb[1] - va[1], uz = vb[2] - va[2], wx = vc[0] - va[0], wy = vc[1] - va[1], wz = vc[2] - va[2];
                        const A = Math.hypot(uy * wz - uz * wy, uz * wx - ux * wz, ux * wy - uy * wx) / 2;
                        if (A > 0 && isFinite(A)) {
                            TP.push(va[0]); TP.push(va[1]); TP.push(va[2]); TP.push(vb[0]); TP.push(vb[1]); TP.push(vb[2]); TP.push(vc[0]); TP.push(vc[1]); TP.push(vc[2]);
                            TA.push(A); TT.push(t);
                        }
                        if ((++doneTris & 0xffff) === 0 && totalTris) { const f = doneTris / totalTris; if (f - lastProg > 0.02) { lastProg = f; prog(0.04 + f * 0.36, 'Dreiecke werden gelesen … ' + Math.round(f * 100) + ' %'); } }
                    }
                }
            }
            for (const c of n.children || []) walk(c, m, nm, seen);
        };
        const seenWalk = new Set();
        for (const r of rootNodes) walk(r, I(), '', seenWalk);
        const T = TA.length;
        if (!T) fail('Keine verwertbaren Dreiecke gefunden.');
        const tp = TP.arr, tt = Int8Array.from(TT);
        TT.length = 0;

        /* ---------- Achsen ---------- */
        prog(0.42, 'Form wird vermessen …');
        const mn = [Infinity, Infinity, Infinity], mx = [-Infinity, -Infinity, -Infinity];
        for (let i = 0; i < T * 9; i++) { const c = i % 3, v = tp[i]; if (v < mn[c]) mn[c] = v; if (v > mx[c]) mx[c] = v; }
        const ext = mx.map((v, i) => v - mn[i]);
        if (!(Math.max(...ext) > 0)) fail('Das Modell hat keine Ausdehnung.');
        // längste waagerechte Ausdehnung = Länge
        const lenAx = ext[0] >= ext[2] ? 0 : 2, widAx = lenAx === 0 ? 2 : 0;

        /* ---------- Knickkanten (Fugen, Rahmen, Kanten): bekommen zusätzliche Punkte ---------- */
        const triNormal = (ti, o) => {
            const b = ti * 9;
            const ux = tp[b + 3] - tp[b], uy = tp[b + 4] - tp[b + 1], uz = tp[b + 5] - tp[b + 2], wx = tp[b + 6] - tp[b], wy = tp[b + 7] - tp[b + 1], wz = tp[b + 8] - tp[b + 2];
            let nx = uy * wz - uz * wy, ny = uz * wx - ux * wz, nz = ux * wy - uy * wx; const l = Math.hypot(nx, ny, nz) || 1;
            o[0] = nx / l; o[1] = ny / l; o[2] = nz / l; return o;
        };
        const sharp = []; let sharpLen = 0;   // [Dreieck, Kanten-Nr., anderes Dreieck, Länge]
        if (EDGE_SHARE > 0) {
            prog(0.44, 'Kanten werden gesucht …');
            const KS = 400000 / Math.max(...ext);
            const vid = new Map(); const triV = new Int32Array(T * 3);
            for (let ti = 0; ti < T; ti++) for (let c = 0; c < 3; c++) {
                const b = ti * 9 + c * 3;
                const k = Math.round(tp[b] * KS) + ',' + Math.round(tp[b + 1] * KS) + ',' + Math.round(tp[b + 2] * KS);
                let id = vid.get(k); if (id === undefined) { id = vid.size; vid.set(k, id); }
                triV[ti * 3 + c] = id;
                if ((ti & 0x3ffff) === 0 && c === 0 && ti) prog(0.44 + ti / T * 0.08, 'Kanten werden gesucht …');
            }
            const NV = vid.size; vid.clear();
            // Kante (a,b) → Eintrag; Felder: erstes Dreieck, Kanten-Nr., zweites Dreieck (-1 = offene Kante)
            const emap = new Map(); const E1 = growI32(T * 2), EE = growI32(T * 2), E2 = growI32(T * 2);
            for (let ti = 0; ti < T; ti++) {
                for (let e = 0; e < 3; e++) {
                    const a = triV[ti * 3 + e], b = triV[ti * 3 + (e + 1) % 3];
                    if (a === b) continue;
                    const key = a < b ? a * NV + b : b * NV + a;
                    const ix = emap.get(key);
                    if (ix === undefined) { emap.set(key, E1.len); E1.push(ti); EE.push(e); E2.push(-1); }
                    else if (E2.arr[ix] < 0) E2.arr[ix] = ti;
                }
                if ((ti & 0x3ffff) === 0 && ti) prog(0.52 + ti / T * 0.1, 'Kanten werden verglichen …');
            }
            emap.clear();
            const n1 = [0, 0, 0], n2 = [0, 0, 0];
            for (let ix = 0; ix < E1.len; ix++) {
                const t2 = E2.arr[ix]; if (t2 < 0) continue;   // offene Kanten (Teile-Grenzen im Modell) auslassen – zu viele
                const t1 = E1.arr[ix], e = EE.arr[ix];
                triNormal(t1, n1); triNormal(t2, n2);
                const dot = n1[0] * n2[0] + n1[1] * n2[1] + n1[2] * n2[2];
                if (Math.abs(dot) < COS_MAX) {
                    const a = t1 * 9 + e * 3, b = t1 * 9 + ((e + 1) % 3) * 3;
                    const L = Math.hypot(tp[b] - tp[a], tp[b + 1] - tp[a + 1], tp[b + 2] - tp[a + 2]);
                    sharp.push([t1, e, t2, L]); sharpLen += L;
                }
            }
        }

        /* ---------- Punkte ziehen: flächengewichtet + Anteil auf den Knickkanten ---------- */
        prog(0.64, 'Punkte werden verteilt …');
        const cum = new Float64Array(T); let total = 0;
        for (let i = 0; i < T; i++) { total += TA[i]; cum[i] = total; }
        TA.length = 0;
        // je Punkt: x,y,z, Typ, Normale (nx,ny,nz)
        const PX = new Float64Array(N * 3), PT = new Int8Array(N), PN = new Float64Array(N * 3);
        let np = 0;
        const nEdge = sharp.length && sharpLen > 0 ? Math.round(N * EDGE_SHARE) : 0;
        const n1 = [0, 0, 0], n2 = [0, 0, 0];
        for (const [t1, e, t2, L] of sharp) {
            const k = L / sharpLen * nEdge, cnt = Math.floor(k) + (Math.random() < k % 1 ? 1 : 0);
            if (!cnt) continue;
            const a = t1 * 9 + e * 3, b = t1 * 9 + ((e + 1) % 3) * 3;
            triNormal(t1, n1); triNormal(t2, n2);
            for (let j = 0; j < cnt && np < N; j++) {
                const u = Math.random();
                PX[np * 3] = tp[a] + (tp[b] - tp[a]) * u; PX[np * 3 + 1] = tp[a + 1] + (tp[b + 1] - tp[a + 1]) * u; PX[np * 3 + 2] = tp[a + 2] + (tp[b + 2] - tp[a + 2]) * u;
                PT[np] = tt[t1];
                PN[np * 3] = (n1[0] + n2[0]) / 2; PN[np * 3 + 1] = (n1[1] + n2[1]) / 2; PN[np * 3 + 2] = (n1[2] + n2[2]) / 2;
                np++;
            }
        }
        sharp.length = 0;
        for (; np < N; np++) {
            const r = Math.random() * total; let lo = 0, hi = T - 1;
            while (lo < hi) { const mid = (lo + hi) >> 1; if (cum[mid] < r) lo = mid + 1; else hi = mid; }
            const b = lo * 9; let a = Math.random(), c = Math.random(); if (a + c > 1) { a = 1 - a; c = 1 - c; }
            for (let k = 0; k < 3; k++) PX[np * 3 + k] = tp[b + k] + (tp[b + 3 + k] - tp[b + k]) * a + (tp[b + 6 + k] - tp[b + k]) * c;
            PT[np] = tt[lo];
            triNormal(lo, n1); PN[np * 3] = n1[0]; PN[np * 3 + 1] = n1[1]; PN[np * 3 + 2] = n1[2];
        }

        /* ---------- Ausrichten, normieren ---------- */
        prog(0.8, 'Punktwolke wird ausgerichtet …');
        // Vorn/hinten: die Seite mit mehr hohen Punkten ist hinten
        const midL = (mn[lenAx] + mx[lenAx]) / 2;
        let hiA = 0, hiB = 0;
        for (let i = 0; i < N; i++) if (PX[i * 3 + 1] > mn[1] + ext[1] * 0.75) { if (PX[i * 3 + lenAx] > midL) hiA++; else hiB++; }
        const flip = hiA > hiB ? -1 : 1;
        const S = 2000 / Math.max(ext[lenAx], ext[widAx], ext[1]);
        const cx = midL, cy = (mn[1] + mx[1]) / 2, cz = (mn[widAx] + mx[widAx]) / 2;
        const q = new Int16Array(N * 3), types = new Uint8Array(N), nrm = new Int8Array(N * 3);
        const ax = [0, 0, 0];
        for (let i = 0; i < N; i++) {
            const p0 = PX[i * 3], p1 = PX[i * 3 + 1], p2 = PX[i * 3 + 2], P = [p0, p1, p2];
            q[i * 3] = Math.round((P[lenAx] - cx) * S * flip); q[i * 3 + 1] = Math.round((p1 - cy) * S); q[i * 3 + 2] = Math.round((P[widAx] - cz) * S);
            types[i] = PT[i];
            const nl = Math.hypot(PN[i * 3], PN[i * 3 + 1], PN[i * 3 + 2]) || 1, nv = [PN[i * 3] / nl, PN[i * 3 + 1] / nl, PN[i * 3 + 2] / nl];
            // nach außen zeigen lassen: Richtung von der Mittelachse zum Punkt; falsch herum gedrehte Flächen im Modell umkehren
            if (FIXN) {
                ax[lenAx] = Math.min(Math.max(P[lenAx], mn[lenAx] + ext[lenAx] * 0.2), mx[lenAx] - ext[lenAx] * 0.2); ax[1] = mn[1] + ext[1] * 0.45; ax[widAx] = (mn[widAx] + mx[widAx]) / 2;
                if (nv[0] * (p0 - ax[0]) + nv[1] * (p1 - ax[1]) + nv[2] * (p2 - ax[2]) < 0) { nv[0] = -nv[0]; nv[1] = -nv[1]; nv[2] = -nv[2]; }
            }
            nrm[i * 3] = Math.round(nv[lenAx] * flip * 127); nrm[i * 3 + 1] = Math.round(nv[1] * 127); nrm[i * 3 + 2] = Math.round(nv[widAx] * 127);
        }

        const meta = {};
        if (opts.name) meta.name = String(opts.name).slice(0, 80);
        if (opts.credit) meta.credit = String(opts.credit).slice(0, 300);

        prog(0.98, 'Wird verpackt …');
        const data = { n: N, w: [], p: b64(q), t: b64(types), o: b64(nrm), m: meta };
        const counts = {}; for (let i = 0; i < N; i++) counts[types[i]] = (counts[types[i]] || 0) + 1;
        prog(1, 'Fertig', { triangles: T, extent: ext.map((v) => +v.toFixed(3)), types: counts });
        return data;
    }

    /* ------------------------------------------------------------------ Worker-Seite: Nachrichten beantworten */
    const IS_WORKER = typeof document === 'undefined' && typeof self !== 'undefined' && typeof self.postMessage === 'function' && typeof importScripts === 'function';
    function workerMain() {
        self.postMessage({ type: 'ready' });   // geladen – erst jetzt schickt der Tab die Datei (übertragen, nicht kopiert)
        self.onmessage = (e) => {
            const d = e.data || {};
            if (d.cmd !== 'convert') return;
            try {
                const data = convertSync(d.buffer, d.opts, (f, text, info) => self.postMessage({ type: 'progress', f, text, info }));
                self.postMessage({ type: 'done', data });
            } catch (err) {
                self.postMessage({ type: 'error', message: err instanceof GlbError ? err.message : 'Umwandlung fehlgeschlagen: ' + (err && err.message ? err.message : String(err)), expected: err instanceof GlbError });
            }
        };
    }

    /* ------------------------------------------------------------------ Tab-Seite: Worker starten (Rückfall: im Tab rechnen) */
    const SCRIPT_URL = (typeof document !== 'undefined' && document.currentScript && document.currentScript.src) || '';
    const WORKER_URL = SCRIPT_URL ? SCRIPT_URL.replace(/glb2points\.js(\?.*)?$/, 'glb2points-worker.js$1') : '';
    function convert(ab, opts, onProgress) {
        const prog = typeof onProgress === 'function' ? onProgress : () => {};
        const inTab = () => new Promise((resolve, reject) => {
            // ohne Worker: in kleinen Schritten ist das nicht teilbar – kurz warten, damit die Anzeige „läuft …“ noch erscheint
            setTimeout(() => { try { resolve(convertSync(ab, opts, prog)); } catch (e) { reject(e instanceof GlbError ? e : new Error('Umwandlung fehlgeschlagen: ' + (e && e.message ? e.message : e))); } }, 30);
        });
        if (typeof Worker === 'undefined' || !WORKER_URL) return inTab();
        return new Promise((resolve, reject) => {
            let w;
            try { w = new Worker(WORKER_URL); } catch (e) { inTab().then(resolve, reject); return; }
            let started = false;
            w.onmessage = (e) => {
                const d = e.data || {};
                if (d.type === 'ready') {
                    started = true;
                    // Datei an den Worker übergeben (transfer: kein zweites Exemplar im Speicher – wichtig bei 80 MB+)
                    w.postMessage({ cmd: 'convert', buffer: ab, opts: opts || {} }, [ab]);
                }
                else if (d.type === 'progress') prog(d.f, d.text, d.info);
                else if (d.type === 'done') { w.terminate(); resolve(d.data); }
                else if (d.type === 'error') { w.terminate(); reject(d.expected ? new GlbError(d.message) : new Error(d.message)); }
            };
            w.onerror = (e) => {
                w.terminate();
                // Worker ließ sich nicht laden (z. B. Pfad gesperrt) → im Tab rechnen, solange der Puffer noch da ist
                if (!started) { if (e && e.preventDefault) e.preventDefault(); inTab().then(resolve, reject); return; }
                reject(new Error('Umwandlung abgebrochen' + (e && e.message ? ': ' + e.message : ' (zu wenig Arbeitsspeicher?)')));
            };
        });
    }

    const api = { convert, convertSync, inspect, version: 2 };
    if (IS_WORKER) { root.SPGlb = api; workerMain(); }
    else root.SPGlb = api;
})(typeof self !== 'undefined' ? self : this);
