/* SimplePage – Sicherheitsschlüssel (YubiKey & Co.) im Browser: Base64url ↔ Bytes und die beiden WebAuthn-Abläufe.
   window.SPWA.register(url, csrf, name) · window.SPWA.login(url, csrf) – beide liefern die JSON-Antwort des Servers. */
(function () {
    'use strict';
    const toBuf = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((s.length + 3) % 4)), (c) => c.charCodeAt(0)).buffer;
    const toB64u = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    async function post(url, csrf, a, body) {
        const r = await fetch(url + '?a=' + a, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf }, body: JSON.stringify(body || {}) });
        let j = {};
        try { j = await r.json(); } catch (e) { throw new Error('Unerwartete Antwort vom Server (' + r.status + ').'); }
        if (!r.ok) { const err = new Error(j.error || 'Fehler'); err.restart = j.restart; throw err; }
        return j;
    }
    const supported = () => !!(window.PublicKeyCredential && navigator.credentials && window.isSecureContext);
    const friendly = (e) => (e && e.name === 'NotAllowedError') ? new Error('Abgebrochen oder Zeit abgelaufen – bitte erneut versuchen und den Schlüssel antippen.')
        : (e && e.name === 'InvalidStateError') ? new Error('Dieser Schlüssel ist schon eingerichtet.') : e;

    async function register(url, csrf, name) {
        if (!supported()) throw new Error('Dieser Browser bzw. diese Verbindung unterstützt keine Sicherheitsschlüssel (HTTPS nötig).');
        const o = (await post(url, csrf, 'reg_options')).options;
        o.challenge = toBuf(o.challenge);
        o.user.id = toBuf(o.user.id);
        o.excludeCredentials = (o.excludeCredentials || []).map((c) => Object.assign({}, c, { id: toBuf(c.id) }));
        let cred;
        try { cred = await navigator.credentials.create({ publicKey: o }); } catch (e) { throw friendly(e); }
        return post(url, csrf, 'reg_verify', { name, credential: {
            id: cred.id, clientDataJSON: toB64u(cred.response.clientDataJSON), attestationObject: toB64u(cred.response.attestationObject) } });
    }

    async function login(url, csrf) {
        if (!supported()) throw new Error('Dieser Browser bzw. diese Verbindung unterstützt keine Sicherheitsschlüssel (HTTPS nötig).');
        const o = (await post(url, csrf, 'login_options')).options;
        o.challenge = toBuf(o.challenge);
        o.allowCredentials = (o.allowCredentials || []).map((c) => Object.assign({}, c, { id: toBuf(c.id) }));
        let a;
        try { a = await navigator.credentials.get({ publicKey: o }); } catch (e) { throw friendly(e); }
        return post(url, csrf, 'login_verify', { credential: {
            id: toB64u(a.rawId), clientDataJSON: toB64u(a.response.clientDataJSON),
            authenticatorData: toB64u(a.response.authenticatorData), signature: toB64u(a.response.signature) } });
    }

    window.SPWA = { register, login, supported };
})();
