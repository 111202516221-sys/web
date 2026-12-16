/* ============================================================
   Banner produk: navigasi panah, drag/swipe, dan keyboard.
   Slide diatur dengan transform (bukan scroll), jadi panah dan
   geser pada jari sama hasilnya. Tidak ada autoplay supaya
   pengguna yang membaca tidak terburu-buru.
   ============================================================ */
(function () {
  'use strict';

  var root = document.querySelector('[data-banner-produk]');
  if (!root) return;

  var track = root.querySelector('.banner-produk__track');
  var slides = Array.prototype.slice.call(track.children);
  var prev = root.querySelector('[data-banner-prev]');
  var next = root.querySelector('[data-banner-next]');
  var status = root.querySelector('[data-banner-status]');

  if (slides.length < 2) return;

  var index = 0;
  var drag = null;
  var resizeTimer = 0;
  var suppressClick = false;

  function slideWidth() {
    return root.clientWidth;
  }

  function render(animate) {
    if (!animate) track.style.transition = 'none';
    track.style.transform = 'translate3d(' + (-index * slideWidth()) + 'px, 0, 0)';

    slides.forEach(function (slide, i) {
      var aktif = i === index;
      slide.setAttribute('aria-hidden', aktif ? 'false' : 'true');
      if ('inert' in slide) slide.inert = !aktif;
    });

    if (status) {
      status.textContent = 'Produk ' + (index + 1) + ' dari ' + slides.length;
    }
    root.setAttribute('aria-label',
      'Produk unggulan, ' + (index + 1) + ' dari ' + slides.length);

    if (!animate) {
      // Beri browser satu frame untuk menerapkan transform tanpa animasi.
      void track.offsetWidth;
      track.style.transition = '';
    }
  }

  function goTo(nextIndex) {
    index = (nextIndex + slides.length) % slides.length;
    render(true);
  }

  prev.addEventListener('click', function () { goTo(index - 1); });
  next.addEventListener('click', function () { goTo(index + 1); });

  root.addEventListener('keydown', function (event) {
    // Panah hanya dipakai saat bingkaan banner difokuskan, bukan
    // saat fokus ada di tautan atau tombol di dalamnya.
    if (event.target !== root) return;
    if (event.key === 'ArrowLeft') {
      event.preventDefault();
      goTo(index - 1);
    } else if (event.key === 'ArrowRight') {
      event.preventDefault();
      goTo(index + 1);
    }
  });

  // Drag atau swipe. Tombol panah tidak memulai drag; klik biasa
  // pada gambar tetap boleh membuka halaman detail.
  root.addEventListener('pointerdown', function (event) {
    if (event.pointerType === 'mouse' && event.button !== 0) return;
    suppressClick = false;
    if (event.target.closest('button')) return;

    drag = {
      id: event.pointerId,
      startX: event.clientX,
      startY: event.clientY,
      deltaX: 0,
      active: false
    };
    track.style.transition = 'none';
  });

  root.addEventListener('pointermove', function (event) {
    if (!drag || event.pointerId !== drag.id) return;

    var dx = event.clientX - drag.startX;
    var dy = event.clientY - drag.startY;

    if (!drag.active && Math.sqrt(dx * dx + dy * dy) > 6) {
      drag.active = true;
    }
    if (!drag.active) return;

    drag.deltaX = dx;
    track.style.transform =
      'translate3d(' + (-index * slideWidth() + dx) + 'px, 0, 0)';
  });

  function endDrag(event) {
    if (!drag || event.pointerId !== drag.id) return;

    // Hilangkan kendali sementara, supaya perpindahan slide
    // berikutnya memakai animasi CSS seperti biasa.
    track.style.transition = '';

    if (drag.active && Math.abs(drag.deltaX) > 40) {
      suppressClick = true;
      goTo(index + (drag.deltaX < 0 ? 1 : -1));
    } else {
      render(true);
    }
    drag = null;
  }

  root.addEventListener('pointerup', endDrag);
  root.addEventListener('pointercancel', endDrag);
  // Cadangan kalau pointer dilepas di luar bingkai banner.
  window.addEventListener('pointerup', endDrag);
  window.addEventListener('pointercancel', endDrag);

  // Klik yang menyusul setelah drag tidak boleh membuka detail.
  root.addEventListener('click', function (event) {
    if (!suppressClick) return;
    suppressClick = false;
    event.preventDefault();
    event.stopPropagation();
  }, true);

  // Saat ukuran berubah (rotasi HP, resize window), geser kembali
  // ke slide aktif tanpa animasi agar tidak terhalang.
  window.addEventListener('resize', function () {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(function () {
      render(false);
    }, 100);
  });

  render(false);
})();