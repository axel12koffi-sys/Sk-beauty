/* SK Beauty — scripts communs de l'espace */
(function () {
  "use strict";
  var toggle = document.querySelector(".menu-toggle");
  var nav = document.getElementById("nav");
  if (toggle && nav) {
    toggle.addEventListener("click", function () {
      var open = nav.classList.toggle("is-open");
      toggle.setAttribute("aria-expanded", String(open));
      toggle.setAttribute("aria-label", open ? "Fermer le menu" : "Ouvrir le menu");
    });
  }
  // Espace salon : menu latéral (tiroir sur mobile)
  var side = document.getElementById("admin-side");
  var sideToggles = document.querySelectorAll("[data-side-toggle]");
  var scrim = document.querySelector(".side-scrim");
  var opener = document.querySelector(".side-toggle");
  function setSide(open) {
    document.body.classList.toggle("side-open", open);
    if (scrim) scrim.hidden = !open;
    if (opener) { opener.setAttribute("aria-expanded", String(open)); }
    if (open) { var first = side && side.querySelector("a, button"); if (first) first.focus(); }
    else if (opener && side && side.contains(document.activeElement)) opener.focus();
  }
  if (side) {
    sideToggles.forEach(function (b) {
      b.addEventListener("click", function () { setSide(!document.body.classList.contains("side-open")); });
    });
    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && document.body.classList.contains("side-open")) setSide(false);
    });
  }
  // Confirmation des actions importantes : <form data-confirm="Annuler ce rendez-vous ?">
  document.querySelectorAll("form[data-confirm]").forEach(function (f) {
    f.addEventListener("submit", function (e) {
      if (!window.confirm(f.dataset.confirm)) e.preventDefault();
    });
  });
  // Envoi automatique des filtres : <select data-autosubmit>
  document.querySelectorAll("[data-autosubmit]").forEach(function (s) {
    s.addEventListener("change", function () { s.form.submit(); });
  });
})();
