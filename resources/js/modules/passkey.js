/*
 * Passkeys (WebAuthn): the two ceremonies the server checks
 * (App\Domain\Auth\WebAuthn). Loaded by js/enhance.js on the sign-in page
 * ([data-passkey-login]) and on Güvenlik ([data-passkey-add]).
 *
 * Sign-in: js/enhance.js sends a cancellable "passkey:login" event when the
 * button is pressed; this script answers it (preventDefault), asks the
 * server for a challenge, lets the device sign it and sends the answer;
 * the server signs the customer in and says where to go.
 * Adding: the form[data-passkey-add] asks for options (data-options-url),
 * the device makes a key pair, the form's own action stores the public key.
 * A cancelled prompt is not an error: nothing is shown.
 */
(function () {
  'use strict';
  var E = window.Enhance;
  if (!E) return;
  var $ = E.$, t = E.t, each = E.each;

  function toBuffer(text) {
    var base = text.replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(base + '==='.slice((base.length + 3) % 4));
    return Uint8Array.from(raw, function (c) { return c.charCodeAt(0); }).buffer;
  }

  function toText(buffer) {
    var raw = String.fromCharCode.apply(null, new Uint8Array(buffer));
    return btoa(raw).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }

  function token() {
    var field = $('input[name="_token"]');
    return field ? field.value : '';
  }

  function post(url, body) {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token() },
      body: JSON.stringify(body || {})
    }).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (data) {
        if (response.status === 423 && data.redirect) { window.location.assign(data.redirect); throw new Error('cancelled'); }
        if (!response.ok) throw new Error(data.message || 'failed');
        return data;
      });
    });
  }

  function note(anchor, text) {
    var line = anchor.matches('[data-passkey-note]') ? anchor : (anchor.nextElementSibling && anchor.nextElementSibling.matches('[data-passkey-note]') ? anchor.nextElementSibling : null);
    if (!line) {
      line = document.createElement('p');
      line.className = 'text-sm text-secondary';
      line.setAttribute('role', 'status');
      line.setAttribute('data-passkey-note', '');
      anchor.insertAdjacentElement('afterend', line);
    }
    line.hidden = false;
    line.textContent = text;
  }

  function cancelled(error) {
    return error && (error.name === 'NotAllowedError' || error.name === 'AbortError' || error.message === 'cancelled');
  }

  function signIn(button) {
    var base = button.getAttribute('data-options-url') || '';
    var done = button.getAttribute('data-login-url') || '';
    button.setAttribute('aria-busy', 'true');
    post(base).then(function (options) {
      options.challenge = toBuffer(options.challenge);
      return navigator.credentials.get({ publicKey: options });
    }).then(function (credential) {
      if (!credential) return null;
      var response = credential.response;
      return post(done, {
        id: credential.id,
        clientDataJSON: toText(response.clientDataJSON),
        authenticatorData: toText(response.authenticatorData),
        signature: toText(response.signature)
      });
    }).then(function (result) {
      if (result && result.redirect) window.location.assign(result.redirect);
    }).catch(function (error) {
      if (!cancelled(error)) note(button, error && error.message && error.message !== 'failed' ? error.message : t('Geçiş anahtarıyla giriş şu an yapılamıyor. Şifrenizle ya da e-postanıza gelen kodla girin.'));
    }).then(function () { button.removeAttribute('aria-busy'); });
  }

  document.addEventListener('passkey:login', function (event) {
    var button = event.target.closest ? event.target.closest('[data-passkey-login]') : null;
    if (!button || !button.getAttribute('data-options-url')) return;
    event.preventDefault();
    signIn(button);
  });

  function mountAdd(form) {
    var button = $('[data-passkey-add-button]', form);
    if (!button) return;
    if (!window.PublicKeyCredential) { form.hidden = true; return; }
    button.addEventListener('click', function (event) {
      event.preventDefault();
      button.setAttribute('aria-busy', 'true');
      post(form.getAttribute('data-options-url')).then(function (options) {
        options.challenge = toBuffer(options.challenge);
        options.user.id = toBuffer(options.user.id);
        (options.excludeCredentials || []).forEach(function (item) { item.id = toBuffer(item.id); });
        return navigator.credentials.create({ publicKey: options });
      }).then(function (credential) {
        if (!credential) return null;
        return post(form.getAttribute('action'), {
          id: credential.id,
          clientDataJSON: toText(credential.response.clientDataJSON),
          attestationObject: toText(credential.response.attestationObject)
        });
      }).then(function (result) {
        if (result && result.redirect) window.location.assign(result.redirect);
      }).catch(function (error) {
        if (!cancelled(error)) note($('[data-passkey-note]', form) || button, error && error.message && error.message !== 'failed' ? error.message : t('Geçiş anahtarı eklenemedi. Tarayıcınız ya da cihazınız desteklemiyor olabilir.'));
      }).then(function () { button.removeAttribute('aria-busy'); });
    });
  }

  window.EnhanceModules = window.EnhanceModules || {};
  window.EnhanceModules.passkey = function (scope) { each(scope, 'form[data-passkey-add]', 'passkeyAdd', mountAdd); };
})();
