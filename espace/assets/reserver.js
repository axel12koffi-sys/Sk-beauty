/* SK Beauty — parcours de réservation */
(function () {
  "use strict";
  var form = document.getElementById("booking-form");
  if (!form) return;

  var panels = Array.prototype.slice.call(form.querySelectorAll(".panel"));
  var steps = panels.map(function (p) { return p.dataset.step; });
  var current = 0;
  var picker = null;
  var slot = { date: "", time: "", dateLabel: "", timeLabel: "" };

  var $ = function (id) { return document.getElementById(id); };
  var els = { stepper: $("stepper"), back: $("btn-back"), next: $("btn-next"), hint: $("form-hint"), summary: $("summary"), recap: $("recap"), alert: $("form-alert") };
  var deposit = parseInt(form.dataset.deposit || "0", 10);
  var DASH = "—";

  function val(name) {
    var i = form.querySelector('input[name="' + name + '"]:checked');
    return i ? i.value : "";
  }
  function checked(name) { return form.querySelector('input[name="' + name + '"]:checked'); }
  function money(c) { return (c / 100).toFixed(2).replace(".", ",") + " $"; }
  function dur(min) {
    var h = Math.floor(min / 60), m = min % 60;
    return h ? h + " h" + (m ? " " + String(m).padStart(2, "0") : "") : m + " min";
  }

  /* ---- Catégories ---- */
  function filterServices() {
    var cat = val("category");
    form.querySelectorAll(".service-choice").forEach(function (c) {
      var show = c.dataset.cat === cat;
      c.hidden = !show;
      if (!show) c.querySelector("input").checked = false;
    });
  }

  /* ---- Récapitulatif ---- */
  function rows(full) {
    var svc = checked("service_id");
    var sty = checked("stylist_id");
    var extras = Array.prototype.map.call(form.querySelectorAll('input[name="extras[]"]:checked'), function (i) { return i.value; });
    var catInput = checked("category");
    var r = [
      ["Pour", catInput ? catInput.nextElementSibling.textContent : DASH],
      ["Coiffure", svc ? svc.dataset.name : DASH],
      ["Prix indicatif", svc && svc.dataset.price ? svc.dataset.price : DASH],
      ["Durée estimée", svc ? dur(+svc.dataset.duration) : DASH]
    ];
    if (full) {
      r.push(["Longueur", val("hair_length") || DASH], ["Grosseur", val("braid_size") || DASH], ["Mèches", val("hair_supply") || DASH], ["Options", extras.length ? extras.join(", ") : "Aucune"]);
      var photo = $("photo");
      if (photo && photo.files[0]) r.push(["Photo", photo.files[0].name]);
    }
    if (sty && sty.value !== "0") r.push(["Coiffeuse", sty.dataset.name]);
    r.push(["Date", slot.dateLabel || DASH], ["Heure", slot.timeLabel || DASH]);
    if (full && deposit) r.push(["Acompte en ligne", money(deposit)]);
    return r;
  }
  function fill(dl, list) {
    dl.innerHTML = "";
    list.forEach(function (row) {
      var d = document.createElement("div");
      var dt = document.createElement("dt");
      var dd = document.createElement("dd");
      dt.textContent = row[0];
      dd.textContent = row[1];
      d.appendChild(dt);
      d.appendChild(dd);
      dl.appendChild(d);
    });
  }

  /* ---- Validation ---- */
  function problem(step) {
    if (step === "coiffure" && !val("service_id")) return "Choisissez une coiffure pour continuer.";
    if (step === "details") {
      var f = $("photo") && $("photo").files[0];
      if (f && f.size > 5 * 1024 * 1024) return "La photo dépasse 5 Mo.";
    }
    if (step === "date" && !(slot.date && slot.time)) return "Choisissez un jour et une heure.";
    if (step === "recap" && !$("accept").checked) return "Acceptez les conditions pour continuer.";
    return "";
  }

  /* ---- Rendu ---- */
  function renderStepper() {
    els.stepper.innerHTML = "";
    steps.forEach(function (s, i) {
      var li = document.createElement("li");
      li.className = i < current ? "is-done" : (i === current ? "is-current" : "");
      var b = document.createElement("button");
      b.type = "button";
      b.disabled = i >= current;
      if (i === current) b.setAttribute("aria-current", "step");
      var dot = document.createElement("span");
      dot.className = "dot";
      dot.textContent = i < current ? "✓" : String(i + 1);
      var lab = document.createElement("span");
      lab.textContent = panels[i].dataset.label;
      b.appendChild(dot);
      b.appendChild(lab);
      b.addEventListener("click", function () { if (i < current) go(i); });
      li.appendChild(b);
      els.stepper.appendChild(li);
    });
  }

  function update() {
    fill(els.summary, rows(false));
    var msg = problem(steps[current]);
    els.hint.textContent = msg;
    els.next.setAttribute("aria-disabled", msg ? "true" : "false");
    els.back.hidden = current === 0;
    var last = current === steps.length - 1;
    els.next.textContent = last ? (deposit ? "Payer l'acompte de " + money(deposit) + " →" : "Confirmer mon rendez-vous") : "Continuer";
  }

  function go(i) {
    current = i;
    panels.forEach(function (p, k) { p.hidden = k !== i; });
    var step = steps[i];
    if (step === "date") {
      if (!picker) {
        picker = window.SKSlots.mount($("slot-picker"), {
          params: function () { return { service: val("service_id"), stylist: val("stylist_id") || "0" }; },
          onChange: function (s) { slot = s; update(); }
        });
      } else {
        picker.refresh();
      }
    }
    if (step === "recap") fill(els.recap, rows(true));
    renderStepper();
    update();
    var h = panels[i].querySelector("h2");
    if (h) h.focus({ preventScroll: true });
    var top = form.getBoundingClientRect().top + window.scrollY - 110;
    if (window.scrollY > top) window.scrollTo({ top: top, behavior: "smooth" });
  }

  /* ---- Événements ---- */
  form.addEventListener("change", function (e) {
    if (e.target.name === "category") filterServices();
    if ((e.target.name === "service_id" || e.target.name === "stylist_id") && picker) {
      slot = { date: "", time: "", dateLabel: "", timeLabel: "" };
      if (steps[current] === "date") picker.refresh();
    }
    update();
  });
  els.back.addEventListener("click", function () { if (current > 0) go(current - 1); });
  els.next.addEventListener("click", function () {
    var msg = problem(steps[current]);
    if (msg) { els.hint.textContent = msg; return; }
    if (current < steps.length - 1) { go(current + 1); return; }
    els.next.disabled = true;
    els.back.disabled = true;
    els.next.textContent = deposit ? "Redirection vers le paiement…" : "Confirmation…";
    form.submit();
  });
  form.addEventListener("submit", function (e) {
    if (current < steps.length - 1 || problem("recap")) { e.preventDefault(); els.next.click(); }
  });

  filterServices();
  var pre = checked("service_id");
  if (pre) pre.closest(".service-choice").hidden = false;
  go(0);
  window.scrollTo(0, 0);
})();
