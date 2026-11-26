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
})();
