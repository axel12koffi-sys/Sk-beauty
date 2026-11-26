/* SK Beauty — sélecteur de jour et d'heure (créneaux réellement libres) */
(function () {
  "use strict";

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }

  function parseDay(iso) {
    var p = iso.split("-");
    return new Date(+p[0], +p[1] - 1, +p[2]);
  }

  function frLong(iso) {
    return parseDay(iso).toLocaleDateString("fr-CA", { weekday: "long", day: "numeric", month: "long" });
  }

  function frTime(t) {
    var p = t.split(":");
    return (+p[0]) + " h " + p[1];
  }

  var uid = 0;

  /**
   * Monte le sélecteur dans `root`.
   * opts.params() -> objet de paramètres pour /espace/api/creneaux.php (service, stylist, appt, admin…)
   * opts.onChange({date, time, dateLabel, timeLabel, stylistId})
   */
  function mount(root, opts) {
    var id = ++uid;
    var state = { date: "", time: "", key: "" };
    root.innerHTML = "";

    var daysBox = el("fieldset", "slot-block");
    daysBox.appendChild(el("legend", null, "Jour"));
    var daysGrid = el("div", "day-grid");
    daysBox.appendChild(daysGrid);

    var timesBox = el("fieldset", "slot-block");
    timesBox.appendChild(el("legend", null, "Heure"));
    var timesGrid = el("div", "slot-grid");
    timesBox.appendChild(timesGrid);

    var status = el("p", "slot-status");
    status.setAttribute("aria-live", "polite");

    root.appendChild(daysBox);
    root.appendChild(timesBox);
    root.appendChild(status);

    function emit(stylistId) {
      if (!opts.onChange) return;
      opts.onChange({
        date: state.date,
        time: state.time,
        dateLabel: state.date ? frLong(state.date) : "",
        timeLabel: state.time ? frTime(state.time) : "",
        stylistId: stylistId || 0
      });
    }

    function query(extra) {
      var p = opts.params();
      Object.keys(extra || {}).forEach(function (k) { p[k] = extra[k]; });
      var qs = Object.keys(p).filter(function (k) { return p[k] !== "" && p[k] != null; })
        .map(function (k) { return encodeURIComponent(k) + "=" + encodeURIComponent(p[k]); }).join("&");
      return fetch("/espace/api/creneaux.php?" + qs, { credentials: "same-origin", headers: { Accept: "application/json" } })
        .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || "Erreur"); return j; }); });
    }

    function setStatus(msg) { status.textContent = msg || ""; }

    function loadTimes(date) {
      timesGrid.innerHTML = "";
      state.time = "";
      emit();
      setStatus("Chargement des heures…");
      query({ date: date }).then(function (res) {
        if (date !== state.date) return;
        setStatus(res.slots.length ? "" : "Plus de créneau libre ce jour-là. Choisissez un autre jour.");
        res.slots.forEach(function (s) {
          var wrap = el("div", "choice slot");
          var input = el("input");
          input.type = "radio";
          input.name = "time";
          input.value = s.time;
          input.id = "t" + id + "-" + s.time.replace(":", "");
          input.dataset.stylist = s.stylist_id;
          input.addEventListener("change", function () {
            state.time = s.time;
            emit(s.stylist_id);
          });
          var label = el("label", null, frTime(s.time));
          label.htmlFor = input.id;
          wrap.appendChild(input);
          wrap.appendChild(label);
          timesGrid.appendChild(wrap);
        });
      }).catch(function (e) { setStatus(e.message + " Réessayez."); });
    }

    function refresh() {
      var p = opts.params();
      var key = JSON.stringify(p);
      if (key === state.key) return;
      state.key = key;
      state.date = "";
      state.time = "";
      emit();
      daysGrid.innerHTML = "";
      timesGrid.innerHTML = "";
      setStatus("Chargement des disponibilités…");
      query({}).then(function (res) {
        if (key !== state.key) return;
        if (!res.days.length) {
          setStatus("Aucun créneau libre pour le moment. Écrivez-nous sur WhatsApp au (819) 635-3783, nous trouverons une solution.");
          return;
        }
        setStatus("");
        var FIRST = 14;
        res.days.forEach(function (iso, idx) {
          var d = parseDay(iso);
          var wrap = el("div", "choice day");
          var input = el("input");
          input.type = "radio";
          input.name = "date";
          input.value = iso;
          input.id = "d" + id + "-" + iso;
          input.addEventListener("change", function () {
            state.date = iso;
            loadTimes(iso);
          });
          var label = el("label");
          label.htmlFor = input.id;
          label.setAttribute("aria-label", frLong(iso));
          label.appendChild(el("span", "wd", d.toLocaleDateString("fr-CA", { weekday: "short" }).replace(".", "")));
          label.appendChild(el("span", "num", String(d.getDate())));
          label.appendChild(el("span", "mo", d.toLocaleDateString("fr-CA", { month: "short" }).replace(".", "")));
          wrap.appendChild(input);
          wrap.appendChild(label);
          if (idx >= FIRST) wrap.hidden = true;
          daysGrid.appendChild(wrap);
        });
        if (res.days.length > FIRST) {
          var more = el("button", "btn btn-outline btn-sm slot-more", "Voir plus de dates (" + (res.days.length - FIRST) + ")");
          more.type = "button";
          more.addEventListener("click", function () {
            Array.prototype.forEach.call(daysGrid.children, function (c) { c.hidden = false; });
            more.remove();
            var next = daysGrid.children[FIRST] && daysGrid.children[FIRST].querySelector("input");
            if (next) next.focus();
          });
          daysBox.appendChild(more);
        }
      }).catch(function (e) { setStatus(e.message + " Réessayez."); });
    }

    refresh();
    return { refresh: refresh, state: state };
  }

  window.SKSlots = { mount: mount, frLong: frLong, frTime: frTime };

  // Montage automatique : <div class="slot-picker" data-auto data-appt="12" data-admin="1" data-stylist-input="#sel">
  document.querySelectorAll(".slot-picker[data-auto]").forEach(function (root) {
    var stylistInput = root.dataset.stylistInput ? document.querySelector(root.dataset.stylistInput) : null;
    var serviceInput = root.dataset.serviceInput ? document.querySelector(root.dataset.serviceInput) : null;
    var durationInput = root.dataset.durationInput ? document.querySelector(root.dataset.durationInput) : null;
    var submit = root.dataset.submit ? document.querySelector(root.dataset.submit) : null;
    var picker = mount(root, {
      params: function () {
        return {
          appt: root.dataset.appt || "",
          admin: root.dataset.admin || "",
          service: serviceInput ? serviceInput.value : (root.dataset.service || ""),
          duration: durationInput ? durationInput.value : "",
          stylist: stylistInput ? stylistInput.value : ""
        };
      },
      onChange: function (s) { if (submit) submit.disabled = !(s.date && s.time); }
    });
    [stylistInput, serviceInput, durationInput].forEach(function (i) {
      if (i) i.addEventListener("change", function () { picker.refresh(); });
    });
    if (submit) submit.disabled = true;
  });
})();
