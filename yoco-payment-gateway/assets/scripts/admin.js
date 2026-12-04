document.addEventListener('DOMContentLoaded', function() {
  const testKeyField     = document.getElementById('woocommerce_class_yoco_wc_payment_gateway_test_secret_key');
  const liveKeyField     = document.getElementById('woocommerce_class_yoco_wc_payment_gateway_live_secret_key');
  const testKeyFieldWrap = document.createElement('div');
  const liveKeyFieldWrap = document.createElement('div');

  const passButtonHTML = '<button type="button" class="button button-secondary yoco-hide-key hide-if-no-js" data-toggle="0" aria-label="Show password"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>';

  if (testKeyField) {
    wrap( testKeyField, testKeyFieldWrap);
    testKeyField.addEventListener('input', event => validateKeyField(event, 'test'));
    testKeyFieldWrap.insertAdjacentHTML('beforeend', passButtonHTML);
    testKeyFieldWrap.classList.add('yoco-api-key');
    testKeyFieldWrap.addEventListener('click', event => toggleAPIkey(event));
  }

  if (liveKeyField) {
    wrap( liveKeyField, liveKeyFieldWrap);
    liveKeyField.addEventListener('input', event => validateKeyField(event, 'live'));
    liveKeyFieldWrap.insertAdjacentHTML('beforeend', passButtonHTML);
    liveKeyFieldWrap.classList.add('yoco-api-key');
    liveKeyFieldWrap.addEventListener('click', event => toggleAPIkey(event));
  }

  const sendLogsButton = document.getElementById('yoco-send-logs');

  if (sendLogsButton) {
    sendLogsButton.addEventListener('click', () => sendLogs(sendLogsButton));
  }
});

function sendLogs(button) {
  const result = document.getElementById('yoco-send-logs-result');
  const body   = new URLSearchParams({ action: button.dataset.action, nonce: button.dataset.nonce });

  button.disabled    = true;
  result.textContent = 'Sending…';
  result.classList.remove('yoco-send-logs-error');

  fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body })
    .then(response => response.json())
    .then(response => {
      if (response.success && response.data?.reportId) {
        const found = 0 === response.data.entryCount
          ? 'No Yoco log entries were found on this site, only your plugin and platform versions were sent.'
          : 'Logs sent.';

        showSendLogsReference(result, `${found} Give this reference to Yoco support: `, response.data.reportId);
      } else {
        showSendLogsError(result, response.data?.message);
      }
    })
    .catch(() => showSendLogsError(result))
    .finally(() => { button.disabled = false; });
}

function showSendLogsReference(result, message, reference) {
  // The reference sits in its own element, so a click selects it without the sentence around it.
  // textContent: it comes from a server response, never render it as HTML.
  const code = document.createElement('code');

  code.className   = 'yoco-send-logs-reference';
  code.textContent = reference;

  result.textContent = message;
  result.append(code);

  // The clipboard is only there on a secure page, without it the reference can still be selected.
  if (! navigator.clipboard) {
    return;
  }

  const copy = document.createElement('button');

  copy.type        = 'button';
  copy.className   = 'button button-small yoco-send-logs-copy';
  copy.textContent = 'Copy';
  copy.addEventListener('click', () => {
    navigator.clipboard.writeText(reference)
      .then(() => { copy.textContent = 'Copied'; })
      .catch(() => { copy.textContent = 'Could not copy'; });
  });

  result.append(' ', copy);
}

function showSendLogsError(result, message) {
  result.textContent = message || 'The logs could not be sent. Please try again later, or download the Yoco logs from WooCommerce > Status > Logs and attach them to your support request.';
  result.classList.add('yoco-send-logs-error');
}

function toggleAPIkey(event) {
  const el = event.target;

  if ( ! el.classList.contains('yoco-hide-key') ) {
    return;
  };

  const toggle = 0 == el.dataset.toggle ? true : false;
  const input = el.previousSibling;
  const iconEl = el.firstChild;
  const icons = ['dashicons-visibility', 'dashicons-hidden'];
  const ico1 = toggle ? 0 : 1;
  const ico2 = toggle ? 1 : 0;

  el.dataset.toggle = toggle ? 1 : 0;
  el.ariaLabel = toggle ? 'Hide API key' : 'Show API key';
  input.type = toggle ? 'text' : 'password';
  iconEl.classList.replace(icons[ico1], icons[ico2]);
}

function wrap(elToWrap, wrapper) {
  elToWrap.parentNode.insertBefore(wrapper, elToWrap);
  wrapper.appendChild(elToWrap);
}

function validateKeyField(event, type) {
  const field = event.target;
  const key   = field.value;

  removeError(field);

  if ('' !== key && ! isKeyPrefixValid(key, type)) {
    displayError(field, `Please check the formatting of the ${type} secret key.`, true);
  } else if ('' !== key && ! isKeyLengthValid(key)) {
    displayError(field, `The ${type} secret key is usually 36 characters long, please double check it.`, false);
  }

  syncSaveButton();
}

function syncSaveButton() {
  if (document.querySelector('.yoco-woocommerce-settings-error.yoco-blocking')) {
    disableSaveButton();
  } else {
    enableSaveButton();
  }
}

function isKeyLengthValid(key) {
  return 36 === key.length;
}

function isKeyPrefixValid(key, type) {
  switch (type) {
    case 'test':
      return key.match(/^sk_test_/);

    case 'live':
      return key.match(/^sk_live_/);

    default:
      return false;
  }
}

function disableSaveButton() {
  document.querySelector('.woocommerce-save-button').setAttribute('disabled', true);
}

function enableSaveButton() {
  document.querySelector('.woocommerce-save-button').removeAttribute('disabled');
}

function displayError(field, message, blocking) {
  const span = document.createElement('span');

  span.classList.add('yoco-woocommerce-settings-error');

  if (blocking) {
    span.classList.add('yoco-blocking');
  }

  span.textContent = message;

  field.parentNode.append(span);
}

function removeError(field) {
  const error = field.parentNode.querySelector('.yoco-woocommerce-settings-error');

  if (error) {
    error.remove();
  }
}
