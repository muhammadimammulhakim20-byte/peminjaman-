/* =====================================================================
   tema.js — animasi kursor, cahaya kartu, tombol magnetik, reveal,
   dan Rough Notation untuk judul. Letakkan sebelum </body>.
   Judul: <span data-rough="underline">Meminjam</span>
   Tipe: underline | box | circle | highlight | bracket | strike-through | crossed-off
   Opsi: data-rough-color, data-rough-delay (ms), data-rough-width, data-rough-pad
   ===================================================================== */
(function () {
  "use strict";
  if (window.__temaAktif) return; window.__temaAktif = true;
  var d = document, root = d.documentElement;
  var fine = window.matchMedia("(hover: hover) and (pointer: fine)").matches;
  var reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  root.classList.add("js");

  /* ---------- 0. Tandai header halaman ---------- */
  var hd = d.querySelector("body > header, header, .topbar, .navbar, .site-header");
  if (hd) hd.classList.add("tema-nav");

  /* ---------- 1. Kursor kustom ---------- */
  if (fine && !reduce) {
    var dot = d.createElement("div"), ring = d.createElement("div"), aura = d.createElement("div");
    dot.className = "cur-dot"; ring.className = "cur-ring"; aura.className = "cur-aura";
    [aura, ring, dot].forEach(function (n) { n.setAttribute("aria-hidden", "true"); d.body.appendChild(n); });
    root.classList.add("has-cursor");

    var mx = innerWidth / 2, my = innerHeight / 2, rx = mx, ry = my, ax = mx, ay = my, shown = false;
    d.addEventListener("mousemove", function (e) {
      mx = e.clientX; my = e.clientY;
      if (!shown) { shown = true; rx = ax = mx; ry = ay = my; [dot, ring, aura].forEach(function (n) { n.classList.add("cur-on"); }); }
    }, { passive: true });
    d.addEventListener("mouseleave", function () { shown = false; [dot, ring, aura].forEach(function (n) { n.classList.remove("cur-on"); }); });
    d.addEventListener("mousedown", function () { ring.classList.add("is-down"); });
    d.addEventListener("mouseup", function () { ring.classList.remove("is-down"); });

    var LINK = "a, button, label, select, summary, [role=button], [data-cursor], input[type=submit], input[type=checkbox], input[type=radio], input[type=file]";
    var TEXT = "input:not([type=submit]):not([type=checkbox]):not([type=radio]):not([type=file]):not([type=button]), textarea";
    d.addEventListener("mouseover", function (e) {
      var t = e.target;
      ring.classList.toggle("is-text", !!(t.closest && t.closest(TEXT)));
      ring.classList.toggle("is-link", !!(t.closest && t.closest(LINK)) && !(t.closest && t.closest(TEXT)));
    }, { passive: true });

    (function loop() {
      rx += (mx - rx) * 0.2;  ry += (my - ry) * 0.2;
      ax += (mx - ax) * 0.07; ay += (my - ay) * 0.07;
      dot.style.transform = "translate3d(" + mx + "px," + my + "px,0)";
      ring.style.transform = "translate3d(" + rx + "px," + ry + "px,0)";
      aura.style.transform = "translate3d(" + ax + "px," + ay + "px,0)";
      requestAnimationFrame(loop);
    })();

    /* ---------- 2. Cahaya mengikuti kursor di kartu ---------- */
    d.querySelectorAll(".card").forEach(function (c) {
      c.addEventListener("mousemove", function (e) {
        var r = c.getBoundingClientRect();
        c.style.setProperty("--mx", (e.clientX - r.left) + "px");
        c.style.setProperty("--my", (e.clientY - r.top) + "px");
      }, { passive: true });
    });

    /* ---------- 3. Tombol magnetik ---------- */
    d.querySelectorAll(".btn, button[type=submit], input[type=submit]").forEach(function (b) {
      b.addEventListener("mousemove", function (e) {
        var r = b.getBoundingClientRect();
        var x = (e.clientX - (r.left + r.width / 2)) * 0.22, y = (e.clientY - (r.top + r.height / 2)) * 0.28;
        b.style.transform = "translate(" + x.toFixed(1) + "px," + y.toFixed(1) + "px)";
      });
      b.addEventListener("mouseleave", function () { b.style.transform = ""; });
    });
  }

  /* ---------- 4. Muncul saat scroll ---------- */
  var rev = d.querySelectorAll(".reveal");
  if ("IntersectionObserver" in window && !reduce) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add("in"); io.unobserve(en.target); } });
    }, { threshold: 0.12 });
    rev.forEach(function (el) { io.observe(el); });
  } else { rev.forEach(function (el) { el.classList.add("in"); }); }

  /* ---------- 5. Rough Notation pada judul ---------- */
  function annotateAll() {
    var RN = window.RoughNotation;
    if (!RN || !RN.annotate) return;
    var targets = d.querySelectorAll("[data-rough]");
    var seen = "IntersectionObserver" in window && !reduce
      ? new IntersectionObserver(function (es) {
          es.forEach(function (en) {
            if (!en.isIntersecting) return;
            var a = en.target._rn, delay = +(en.target.getAttribute("data-rough-delay") || 450);
            seen.unobserve(en.target);
            setTimeout(function () { a.show(); }, delay);
          });
        }, { threshold: 0.6 })
      : null;
    targets.forEach(function (el) {
      var type = el.getAttribute("data-rough") || "underline";
      var color = el.getAttribute("data-rough-color") ||
        (type === "highlight" ? "rgba(255,127,0,.38)" : "#FFA500");
      el._rn = RN.annotate(el, {
        type: type, color: color, multiline: true, iterations: 2,
        strokeWidth: +(el.getAttribute("data-rough-width") || 2.4),
        padding: +(el.getAttribute("data-rough-pad") || (type === "box" || type === "circle" ? 7 : 2)),
        animate: !reduce, animationDuration: 900
      });
      if (seen) seen.observe(el); else el._rn.show();
    });
  }
  function loadRough() {
    if (window.RoughNotation) return annotateAll();
    var s = d.createElement("script");
    s.src = "https://cdn.jsdelivr.net/npm/rough-notation@0.5.1/lib/rough-notation.iife.js";
    s.onload = annotateAll;
    d.head.appendChild(s);
  }
  // tunggu font selesai dimuat agar posisi coretan pas
  (d.fonts && d.fonts.ready ? d.fonts.ready : Promise.resolve()).then(loadRough);
})();
