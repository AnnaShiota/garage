document.addEventListener('DOMContentLoaded', () => {
  const roomCountInput = document.querySelector('[data-room-count]');
  const roomsContainer = document.querySelector('[data-rooms-container]');

  if (roomCountInput && roomsContainer) {
    const parseState = () => {
      try {
        return JSON.parse(roomsContainer.dataset.roomState || '[]');
      } catch (error) {
        return [];
      }
    };

    let roomState = parseState();

    const collectCurrentState = () => {
      const rows = roomsContainer.querySelectorAll('[data-room-row]');
      if (!rows.length) {
        return;
      }

      roomState = Array.from(rows).map((row) => ({
        name: row.querySelector('[name="room_name[]"]')?.value || '',
        description: row.querySelector('[name="room_description[]"]')?.value || '',
        capacity: row.querySelector('[name="room_capacity[]"]')?.value || '1',
      }));
    };

    const renderRooms = () => {
      collectCurrentState();
      const count = Math.max(1, Math.min(20, Number.parseInt(roomCountInput.value || '1', 10)));
      const fragment = document.createDocumentFragment();

      for (let index = 0; index < count; index += 1) {
        const state = roomState[index] || {};
        const row = document.createElement('div');
        row.className = 'room-builder-row';
        row.dataset.roomRow = String(index);
        row.innerHTML = `
          <div class="room-builder-index">${index + 1}</div>
          <div class="row g-3 flex-grow-1">
            <div class="col-md-5">
              <label class="form-label" for="room_name_${index}">Telpas nosaukums</label>
              <input type="text" class="form-control" id="room_name_${index}" name="room_name[]" value="${escapeHtml(state.name || `Telpa ${index + 1}`)}" required>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="room_capacity_${index}">Vietu skaits</label>
              <input type="number" class="form-control" id="room_capacity_${index}" name="room_capacity[]" min="1" max="50" value="${escapeHtml(state.capacity || '1')}" required>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="room_description_${index}">Apraksts</label>
              <input type="text" class="form-control" id="room_description_${index}" name="room_description[]" value="${escapeHtml(state.description || '')}">
            </div>
          </div>
        `;
        fragment.appendChild(row);
      }

      roomsContainer.replaceChildren(fragment);
    };

    roomCountInput.addEventListener('input', renderRooms);
    renderRooms();
  }

  document.querySelectorAll('[data-info-fields-container]').forEach((container) => {
    const wrapper = container.closest('[data-info-fields]');
    const addButton = wrapper?.querySelector('[data-add-info-field]');

    const parseState = () => {
      try {
        return JSON.parse(container.dataset.infoFieldState || '[]');
      } catch (error) {
        return [];
      }
    };

    let fieldState = parseState();
    if (!fieldState.length) {
      fieldState = [{ name: '', value: '' }];
    }

    const collectCurrentState = () => {
      const rows = container.querySelectorAll('[data-info-field-row]');
      if (!rows.length) {
        return;
      }

      fieldState = Array.from(rows).map((row) => ({
        name: row.querySelector('[name="info_field_name[]"]')?.value || '',
        value: row.querySelector('[name="info_field_value[]"]')?.value || '',
      }));
    };

    const renderFields = () => {
      const fragment = document.createDocumentFragment();

      fieldState.forEach((field, index) => {
        const row = document.createElement('div');
        row.className = 'info-field-row';
        row.dataset.infoFieldRow = String(index);
        row.innerHTML = `
          <div>
            <label class="form-label" for="info_field_name_${index}">Lauka nosaukums</label>
            <input type="text" class="form-control" id="info_field_name_${index}" name="info_field_name[]" value="${escapeHtml(field.name || '')}">
          </div>
          <div>
            <label class="form-label" for="info_field_value_${index}">Dati</label>
            <textarea class="form-control" id="info_field_value_${index}" name="info_field_value[]" rows="2">${escapeHtml(field.value || '')}</textarea>
          </div>
          <div class="align-self-end">
            <button type="button" class="btn btn-outline-danger btn-sm" data-remove-info-field>Noņemt</button>
          </div>
        `;
        fragment.appendChild(row);
      });

      container.replaceChildren(fragment);
    };

    addButton?.addEventListener('click', () => {
      collectCurrentState();
      fieldState.push({ name: '', value: '' });
      renderFields();
    });

    container.addEventListener('click', (event) => {
      const button = event.target.closest('[data-remove-info-field]');
      if (!button) {
        return;
      }

      collectCurrentState();
      const row = button.closest('[data-info-field-row]');
      const index = Number.parseInt(row?.dataset.infoFieldRow || '-1', 10);
      fieldState.splice(index, 1);
      if (!fieldState.length) {
        fieldState.push({ name: '', value: '' });
      }
      renderFields();
    });

    renderFields();
  });

  document.querySelectorAll('[data-theme-preset]').forEach((button) => {
    button.addEventListener('click', () => {
      let preset = {};

      try {
        preset = JSON.parse(button.dataset.themePreset || '{}');
      } catch (error) {
        preset = {};
      }

      setThemeInput('primary', preset.primary);
      setThemeInput('accent', preset.accent);
      setThemeInput('surface', preset.surface);
      applyThemePreview();
    });
  });

  document.querySelectorAll('[data-theme-palette]').forEach((card) => {
    card.addEventListener('click', () => {
      let palette = {};

      try {
        palette = JSON.parse(card.dataset.themePalette || '{}');
      } catch (error) {
        palette = {};
      }

      setThemeInput('primary', palette.primary);
      setThemeInput('accent', palette.accent);
      setThemeInput('surface', palette.surface);
      applyThemePreview();

      document.querySelectorAll('[data-theme-palette]').forEach((item) => {
        item.classList.toggle('is-selected', item === card);
      });
    });
  });

  document.querySelectorAll('[data-theme-input]').forEach((input) => {
    input.addEventListener('input', applyThemePreview);
  });

  document.querySelectorAll('[data-copy-target]').forEach((button) => {
    button.addEventListener('click', async () => {
      const input = document.querySelector(button.dataset.copyTarget || '');
      if (!input) {
        return;
      }

      try {
        await navigator.clipboard.writeText(input.value);
        button.textContent = 'Nokopēts';
        window.setTimeout(() => {
          button.textContent = 'Kopēt';
        }, 1400);
      } catch (error) {
        input.select();
        document.execCommand('copy');
      }
    });
  });

  document.querySelectorAll('[data-auto-open-modal]').forEach((modal) => {
    if (window.bootstrap?.Modal) {
      window.bootstrap.Modal.getOrCreateInstance(modal).show();
    }
  });

  setupPwaManifest();
  setupPwaInstallPrompt();
  setupPwaNotifications();
});

function setupPwaManifest() {
  if (document.querySelector('link[rel="manifest"]')) {
    return;
  }

  const origin = window.location.origin;
  const manifest = {
    name: 'Garāžas sistēma',
    short_name: 'Garāža',
    description: 'Garāžas telpu un okupācijas pieteikumu pārvaldība.',
    lang: 'lv',
    id: origin + '/',
    start_url: origin + '/',
    scope: origin + '/',
    display: 'standalone',
    orientation: 'portrait',
    background_color: '#f3f8ff',
    theme_color: '#0d47ff',
    icons: [
      { src: origin + '/assets/icon-192.png', sizes: '192x192', type: 'image/png' },
      { src: origin + '/assets/icon-512.png', sizes: '512x512', type: 'image/png' },
      { src: origin + '/assets/icon.svg', sizes: 'any', type: 'image/svg+xml', purpose: 'any maskable' },
    ],
  };

  const blob = new Blob([JSON.stringify(manifest)], { type: 'application/manifest+json' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('link');
  link.rel = 'manifest';
  link.href = url;
  link.type = 'application/manifest+json';
  document.head.appendChild(link);

  window.addEventListener('unload', () => {
    URL.revokeObjectURL(url);
  });
}

function setThemeInput(name, value) {
  if (!value) {
    return;
  }

  const input = document.querySelector(`[data-theme-input="${name}"]`);
  if (input) {
    input.value = value;
  }
}

function applyThemePreview() {
  const map = {
    primary: '--app-primary',
    accent: '--app-accent',
    surface: '--app-surface',
  };

  Object.entries(map).forEach(([name, variable]) => {
    const input = document.querySelector(`[data-theme-input="${name}"]`);
    if (input) {
      document.body.style.setProperty(variable, input.value);
    }
  });
}

function escapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function setupPwaInstallPrompt() {
  if (window.matchMedia('(display-mode: standalone)').matches) {
    return;
  }

  let deferredPrompt = null;
  const installButton = document.createElement('button');
  installButton.type = 'button';
  installButton.className = 'btn btn-primary btn-sm position-fixed bottom-0 end-0 m-3 shadow';
  installButton.style.zIndex = '1050';
  installButton.textContent = 'Instalēt aplikāciju';
  installButton.setAttribute('aria-label', 'Instalēt aplikāciju');
  installButton.hidden = true;

  installButton.addEventListener('click', async () => {
    if (!deferredPrompt) {
      return;
    }

    deferredPrompt.prompt();
    await deferredPrompt.userChoice;
    deferredPrompt = null;
    installButton.hidden = true;
  });

  document.body.appendChild(installButton);

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredPrompt = event;
    installButton.hidden = false;
  });

  window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    installButton.hidden = true;
  });
}

async function setupPwaNotifications() {
  if ('serviceWorker' in navigator) {
    try {
      await navigator.serviceWorker.register('sw.js');
    } catch (error) {
      // The app still works without PWA notifications.
    }
  }

  const enableButtons = document.querySelectorAll('[data-enable-notifications]');
  const supported = 'Notification' in window && 'serviceWorker' in navigator && window.isSecureContext;

  updateNotificationPermissionStatus(supported);

  enableButtons.forEach((button) => {
    if (!supported) {
      button.disabled = true;
      return;
    }

    button.addEventListener('click', async () => {
      const permission = await Notification.requestPermission();
      updateNotificationPermissionStatus(supported);

      if (permission === 'granted') {
        await pollNotifications(true);
      }
    });
  });

  await pollNotifications(supported && Notification.permission === 'granted');

  window.setInterval(() => {
    pollNotifications(supported && Notification.permission === 'granted');
  }, supported && Notification.permission === 'granted' ? 30000 : 60000);
}

async function pollNotifications(showBrowserNotifications) {
  if (!window.fetch) {
    return;
  }

  const url = new URL('notifications_api.php', window.location.href);
  if (showBrowserNotifications) {
    url.searchParams.set('browser', '1');
  }

  try {
    const response = await fetch(url, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
      return;
    }

    const data = await response.json();
    updateNotificationBadge(Number.parseInt(data.unread_count || '0', 10));

    if (!showBrowserNotifications || Notification.permission !== 'granted') {
      return;
    }

    for (const notification of data.notifications || []) {
      await showBrowserNotification(notification);
    }
  } catch (error) {
    // Polling is best-effort and should never block page use.
  }
}

async function showBrowserNotification(notification) {
  const options = {
    body: notification.body || '',
    icon: 'assets/icon.svg',
    badge: 'assets/icon.svg',
    tag: `garage-notification-${notification.id}`,
    data: {
      url: notification.url || 'notifications.php',
    },
  };

  if ('serviceWorker' in navigator) {
    const registration = await navigator.serviceWorker.ready;
    await registration.showNotification(notification.title || 'Paziņojums', options);
    return;
  }

  new Notification(notification.title || 'Paziņojums', options);
}

function updateNotificationBadge(count) {
  document.querySelectorAll('[data-notification-count]').forEach((badge) => {
    badge.textContent = String(Math.max(0, count));
    badge.classList.toggle('d-none', count <= 0);
  });
}

function updateNotificationPermissionStatus(supported) {
  const statusNodes = document.querySelectorAll('[data-notification-status]');
  if (!statusNodes.length) {
    return;
  }

  let message = 'Paziņojumi nav ieslēgti.';

  if (!supported) {
    message = 'Telefona paziņojumiem vajag atbalstītu pārlūku un HTTPS savienojumu.';
  } else if (Notification.permission === 'granted') {
    message = 'Telefona paziņojumi ir ieslēgti.';
  } else if (Notification.permission === 'denied') {
    message = 'Paziņojumi ir bloķēti pārlūka iestatījumos.';
  }

  statusNodes.forEach((node) => {
    node.textContent = message;
  });
}
