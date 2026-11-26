/* SK Beauty — commande : affiche le bloc du mode choisi et met à jour le total */
(function () {
  "use strict";
  var form = document.getElementById("order-form");
  if (!form) return;
  function money(c) { return (c / 100).toFixed(2).replace(".", ",") + " $"; }
  function sync() {
    var sel = form.querySelector('input[name="fulfillment"]:checked');
    var mode = sel ? sel.value : "";
    form.querySelectorAll(".mode-block").forEach(function (b) { b.hidden = b.dataset.mode !== mode; });
    if (!sel) return;
    var ship = document.getElementById("o-ship"), tax = document.getElementById("o-tax"), total = document.getElementById("o-total");
    if (ship) ship.textContent = money(+sel.dataset.shipping);
    if (tax) tax.textContent = money(+sel.dataset.tax);
    if (total) total.textContent = money(+sel.dataset.total);
  }
  form.addEventListener("change", function (e) { if (e.target.name === "fulfillment") sync(); });
  sync();
})();
