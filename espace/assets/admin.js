/* SK Beauty — petits comportements de l'espace salon */
(function () {
  "use strict";
  // Nouveau RDV : la durée suit la prestation choisie
  var svc = document.getElementById("service_id");
  var dur = document.getElementById("duration_min");
  if (svc && dur) {
    svc.addEventListener("change", function () {
      var opt = svc.options[svc.selectedIndex];
      if (opt && opt.dataset.duration) {
        dur.value = opt.dataset.duration;
        dur.dispatchEvent(new Event("change"));
      }
    });
  }
  // Horaires : griser les heures d'un jour fermé
  document.querySelectorAll("[data-day-toggle]").forEach(function (cb) {
    function sync() {
      var row = cb.closest("[data-day-row]");
      row.querySelectorAll('input[type="time"]').forEach(function (i) { i.disabled = !cb.checked; });
    }
    cb.addEventListener("change", sync);
    sync();
  });
  // Confirmation sur un bouton précis : <button data-confirm="…">
  document.querySelectorAll("button[data-confirm]").forEach(function (b) {
    b.addEventListener("click", function (e) {
      if (!window.confirm(b.getAttribute("data-confirm"))) e.preventDefault();
    });
  });

  // Photos : réduction avant l'envoi (photos de téléphone lourdes), côté le plus long à 2000 px
  var MAX = 2000;
  function shrink(file) {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type) || typeof createImageBitmap !== "function") return Promise.resolve(file);
    return createImageBitmap(file, { imageOrientation: "from-image" }).catch(function () { return createImageBitmap(file); }).then(function (bmp) {
      var scale = Math.min(1, MAX / Math.max(bmp.width, bmp.height));
      if (scale === 1 && file.size < 2.5 * 1024 * 1024) return file;
      var c = document.createElement("canvas");
      c.width = Math.round(bmp.width * scale);
      c.height = Math.round(bmp.height * scale);
      var ctx = c.getContext("2d");
      ctx.fillStyle = "#fff";
      ctx.fillRect(0, 0, c.width, c.height);
      ctx.drawImage(bmp, 0, 0, c.width, c.height);
      return new Promise(function (res) {
        c.toBlob(function (blob) {
          if (!blob) return res(file);
          var name = file.name.replace(/\.[^.]+$/, "") + ".jpg";
          try { res(new File([blob], name, { type: "image/jpeg" })); } catch (e) { res(file); }
        }, "image/jpeg", 0.86);
      });
    }).catch(function () { return file; });
  }
  document.querySelectorAll("input[type=file][data-resize]").forEach(function (input) {
    var form = input.form;
    var status = form && form.querySelector("[data-upload-status]");
    var submit = form && form.querySelector('button[type="submit"]');
    var busy = false;
    input.addEventListener("change", function () {
      if (!input.files.length || typeof DataTransfer !== "function") return;
      busy = true;
      if (submit) submit.disabled = true;
      if (status) status.textContent = "Préparation des photos…";
      Promise.all(Array.prototype.map.call(input.files, shrink)).then(function (files) {
        try {
          var dt = new DataTransfer();
          files.forEach(function (f) { dt.items.add(f); });
          input.files = dt.files;
        } catch (e) { /* le navigateur garde les fichiers d'origine */ }
        var n = files.length;
        if (status) status.textContent = n + " photo" + (n > 1 ? "s prêtes" : " prête") + " à envoyer.";
      }).finally(function () {
        busy = false;
        if (submit) submit.disabled = false;
      });
    });
    if (form) form.addEventListener("submit", function (e) {
      if (busy) { e.preventDefault(); return; }
      if (status && input.files.length) status.textContent = "Envoi en cours…";
      if (submit) setTimeout(function () { submit.disabled = true; }, 0);
    });
  });
})();
