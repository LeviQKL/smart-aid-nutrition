(function () {
  'use strict';

  const body = document.body;

  function openMenu() {
    body.classList.add('menu-open');
    document.querySelectorAll('[data-menu-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'true');
      btn.setAttribute('aria-label', 'Tutup menu');
    });
    const overlay = document.querySelector('.sidebar-overlay');
    if (overlay) overlay.hidden = false;
    const firstLink = document.querySelector('#sidebar a, #primary-nav a');
    if (firstLink) firstLink.focus({ preventScroll: true });
  }

  function closeMenu() {
    body.classList.remove('menu-open');
    document.querySelectorAll('[data-menu-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'false');
      btn.setAttribute('aria-label', 'Buka menu');
    });
    const overlay = document.querySelector('.sidebar-overlay');
    if (overlay) overlay.hidden = true;
  }

  document.querySelectorAll('[data-menu-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (body.classList.contains('menu-open')) closeMenu();
      else openMenu();
    });
  });

  document.querySelectorAll('[data-menu-close]').forEach(function (el) {
    el.addEventListener('click', closeMenu);
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && body.classList.contains('menu-open')) {
      closeMenu();
      document.querySelector('[data-menu-toggle]').focus({ preventScroll: true });
    }
  });

  document.querySelectorAll('.public-nav a').forEach(function (link) {
    link.addEventListener('click', closeMenu);
  });

  window.addEventListener('resize', function () {
    if (window.innerWidth > 1080) closeMenu();
  });

  const header = document.querySelector('.site-header');
  if (header) {
    const onScroll = function () {
      header.classList.toggle('is-scrolled', window.scrollY > 8);
    };
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
  }

  document.querySelectorAll('[data-dismiss]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const target = btn.closest('.flash');
      if (target) target.remove();
    });
  });

  document.querySelectorAll('form[data-confirm], a[data-confirm], button[data-confirm]').forEach(function (el) {
    el.addEventListener(el.tagName === 'FORM' ? 'submit' : 'click', function (event) {
      const message = el.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';
      if (!window.confirm(message)) event.preventDefault();
    });
  });

  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (event.defaultPrevented || !form.checkValidity()) return;
      const button = form.querySelector('button[type="submit"]');
      if (!button || button.dataset.noLock !== undefined) return;
      window.setTimeout(function () {
        button.disabled = true;
        button.classList.add('is-loading');
        button.textContent = button.getAttribute('data-loading') || 'Memproses…';
      }, 0);
    });
  });

  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const input = document.getElementById(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
  });

  document.querySelectorAll('[data-table-filter]').forEach(function (input) {
    const table = document.querySelector(input.getAttribute('data-table-filter'));
    if (!table) return;
    input.addEventListener('input', function () {
      const term = input.value.toLowerCase().trim();
      table.querySelectorAll('tbody tr').forEach(function (row) {
        row.hidden = term !== '' && !row.textContent.toLowerCase().includes(term);
      });
    });
  });

  document.querySelectorAll('input[type="file"]').forEach(function (input) {
    input.addEventListener('change', function () {
      const label = input.closest('.upload-field');
      if (!label) return;
      const output = label.querySelector('[data-file-name]');
      if (output) output.textContent = input.files && input.files[0] ? input.files[0].name : 'Belum ada berkas dipilih';
    });
  });

  document.querySelectorAll('input[data-min-today]').forEach(function (input) {
    const today = new Date();
    const iso = new Date(today.getTime() - today.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    input.setAttribute('min', iso);
    if (!input.value) input.value = iso;
  });

  document.querySelectorAll('[data-print]').forEach(function (btn) {
    btn.addEventListener('click', function () { window.print(); });
  });

  document.querySelectorAll('[data-role-choice]').forEach(function (radio) {
    radio.addEventListener('change', syncRoleFields);
  });

  function syncRoleFields() {
    const selected = document.querySelector('[data-role-choice]:checked');
    const role = selected ? selected.value : '';
    document.querySelectorAll('[data-role-fields]').forEach(function (block) {
      const allowed = (block.getAttribute('data-role-fields') || '').split(/\s+/);
      const show = role !== '' && allowed.indexOf(role) !== -1;
      block.hidden = !show;
      block.querySelectorAll('input, select, textarea').forEach(function (field) {
        field.disabled = !show;
      });
    });
  }

  if (document.querySelector('[data-role-choice]')) syncRoleFields();

  document.querySelectorAll('[data-repeater]').forEach(function (container) {
    const list = container.querySelector('[data-repeater-list]');
    const template = container.querySelector('template[data-repeater-template]');
    const add = container.querySelector('[data-repeater-add]');
    if (!list) return;

    function reindex() {
      list.querySelectorAll('[data-repeater-row]').forEach(function (row, index) {
        row.querySelectorAll('[name]').forEach(function (field) {
          field.name = field.name.replace(/\[\d+\]/, '[' + index + ']');
        });
      });
    }

    if (add && template) {
      add.addEventListener('click', function () {
        list.appendChild(template.content.cloneNode(true));
        reindex();
        const last = list.lastElementChild;
        const focusable = last ? last.querySelector('select, input') : null;
        if (focusable) focusable.focus();
      });
    }

    container.addEventListener('click', function (event) {
      const remove = event.target.closest('[data-repeater-remove]');
      if (!remove) return;
      if (list.querySelectorAll('[data-repeater-row]').length <= 1) return;
      const row = remove.closest('[data-repeater-row]');
      if (row) row.remove();
      reindex();
    });
  });

  document.addEventListener('change', function (event) {
    const select = event.target.closest('select[data-food-unit]');
    if (!select) return;
    const row = select.closest('[data-repeater-row]') || select.closest('.form-grid') || select.parentElement;
    const output = row ? row.querySelector('[data-unit-output]') : null;
    if (output) {
      const option = select.selectedOptions[0];
      output.value = option && option.dataset.unit ? option.dataset.unit : '';
    }
  });

  document.querySelectorAll('[data-toggle-reveal]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const target = document.getElementById(btn.getAttribute('data-toggle-reveal'));
      if (!target) return;
      const show = target.hidden;
      target.hidden = !show;
      btn.setAttribute('aria-expanded', show ? 'true' : 'false');
      if (show) {
        const focusable = target.querySelector('input, select, textarea, button');
        if (focusable) focusable.focus({ preventScroll: true });
      }
    });
  });

  document.querySelectorAll('[data-video-toggle]').forEach(function (btn) {
    const video = document.getElementById(btn.getAttribute('data-video-toggle'));
    if (!video) return;
    const label = btn.querySelector('[data-video-label]');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    let userPaused = reduced.matches;

    btn.hidden = false;

    function sync() {
      const paused = video.paused;
      btn.setAttribute('aria-pressed', paused ? 'true' : 'false');
      if (label) label.textContent = paused ? 'Putar latar' : 'Jeda latar';
    }
    function play() {
      const attempt = video.play();
      if (attempt && attempt.catch) attempt.catch(sync);
    }

    btn.addEventListener('click', function () {
      userPaused = !video.paused;
      if (userPaused) video.pause(); else play();
    });
    video.addEventListener('play', sync);
    video.addEventListener('pause', sync);

    /* The hero clip keeps looping while scrolling; only the user (or an
       explicit reduced-motion preference) can pause it. */
    if (userPaused) video.pause(); else play();
    sync();
  });
})();
