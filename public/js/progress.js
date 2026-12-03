(function () {
  var root = document.querySelector('[data-progress-url]');
  if (!root) { return; }
  var url = root.getAttribute('data-progress-url');

  function set(name, value) {
    var nodes = root.querySelectorAll('[data-field="' + name + '"]');
    for (var i = 0; i < nodes.length; i++) { nodes[i].textContent = value; }
  }

  function tick() {
    fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        ['total', 'processed', 'remaining', 'created', 'updated', 'unchanged', 'skipped', 'failed', 'percent', 'status']
          .forEach(function (k) { set(k, d[k]); });
        var bar = root.querySelector('.bar > span');
        if (bar) { bar.style.width = d.percent + '%'; }
        if (d.finished || d.stalled) { window.location.reload(); return; }
        setTimeout(tick, 1500);
      })
      .catch(function () { setTimeout(tick, 4000); });
  }

  setTimeout(tick, 1000);
})();
