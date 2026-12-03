(function () {
  'use strict';

  /* ---------- Daftar barang dinamis (halaman peminjaman) ---------- */
  var box = document.getElementById('items');
  if (box) {
    var tpl = document.getElementById('item-template');
    var addBtn = document.getElementById('add-item');
    var counter = document.getElementById('item-count');
    var max = parseInt(box.getAttribute('data-max'), 10) || 20;

    var refresh = function () {
      var rows = box.querySelectorAll('.item-row');
      if (counter) { counter.textContent = '(' + rows.length + '/' + max + ')'; }
      if (addBtn) { addBtn.disabled = rows.length >= max; }
      for (var i = 0; i < rows.length; i++) {
        var x = rows[i].querySelector('.btn-x');
        if (x) { x.style.visibility = rows.length > 1 ? 'visible' : 'hidden'; }
      }
    };

    if (addBtn && tpl) {
      addBtn.addEventListener('click', function () {
        if (box.querySelectorAll('.item-row').length >= max) { return; }
        box.appendChild(tpl.content.cloneNode(true));
        var rows = box.querySelectorAll('.item-row');
        var sel = rows[rows.length - 1].querySelector('select');
        if (sel) { sel.focus(); }
        refresh();
      });
    }
    box.addEventListener('click', function (ev) {
      var t = ev.target;
      if (t && t.classList && t.classList.contains('btn-x')) {
        var row = t.closest('.item-row');
        if (row && box.querySelectorAll('.item-row').length > 1) {
          row.remove();
          refresh();
        }
      }
    });
    refresh();
  }

  /* ---------- Pengecekan keterlambatan otomatis ----------
     Server hanya mengirim pesan untuk peminjaman yang terlambat dan BELUM pernah diingatkan,
     serta dibatasi jeda minimal, jadi aman dipanggil berulang. */
  var base = document.body.getAttribute('data-base') || '';
  var ping = function () {
    try {
      var last = parseInt(sessionStorage.getItem('ping_t') || '0', 10);
      if (Date.now() - last < 45000) { return; }
      sessionStorage.setItem('ping_t', String(Date.now()));
    } catch (e) { /* sessionStorage diblokir: tetap lanjut */ }
    if (window.fetch) {
      fetch(base + 'pengingat_auto.php', { method: 'POST', credentials: 'omit', keepalive: true }).catch(function () {});
    }
  };
  ping();
  if (document.body.getAttribute('data-auto') === '1') {
    setInterval(ping, 60000);
  }
})();
