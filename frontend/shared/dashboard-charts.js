/* Dependency-free charts with exact, readable table values. */
(function () {
  'use strict';
  window.EquipifyDashboardChart = function (container, label, points) {
    if (!container) return;
    container.replaceChildren();
    var maximum = Math.max.apply(null, points.map(function (p) { return p.count; }).concat([1]));
    var empty = points.every(function (p) { return p.count === 0; });
    var message = document.createElement('p');
    message.textContent = empty ? 'No records in this date range.' : 'Daily counts. Expand values for exact dates and totals.';
    container.appendChild(message);
    if (!empty) {
      var ns = 'http://www.w3.org/2000/svg', svg = document.createElementNS(ns, 'svg');
      svg.setAttribute('viewBox', '0 0 640 190'); svg.setAttribute('role', 'img');
      svg.setAttribute('aria-label', label + '. Maximum daily count ' + maximum + '. Exact values follow.');
      var line = document.createElementNS(ns, 'polyline');
      line.setAttribute('points', points.map(function (p, i) { return (20+i*600/Math.max(1,points.length-1))+','+(165-p.count*140/maximum); }).join(' '));
      line.setAttribute('fill', 'none'); line.setAttribute('stroke', '#006c4e'); line.setAttribute('stroke-width', '3'); svg.appendChild(line);
      points.forEach(function (p, i) {
        var dot = document.createElementNS(ns, 'circle'), title = document.createElementNS(ns, 'title');
        dot.setAttribute('cx', String(20+i*600/Math.max(1,points.length-1))); dot.setAttribute('cy', String(165-p.count*140/maximum));
        dot.setAttribute('r', '3'); dot.setAttribute('fill', '#006c4e'); title.textContent = p.date + ': ' + p.count;
        dot.appendChild(title); svg.appendChild(dot);
      });
      container.appendChild(svg);
    }
    var details = document.createElement('details'), summary = document.createElement('summary');
    summary.textContent = 'Daily values: ' + label; details.appendChild(summary);
    var table = document.createElement('table'), caption = document.createElement('caption');
    caption.textContent = label + ' (Asia/Colombo)'; table.appendChild(caption);
    var head = document.createElement('tr');
    ['Date', 'Count'].forEach(function (label) { var th=document.createElement('th'); th.setAttribute('scope','col'); th.textContent=label; head.appendChild(th); }); table.appendChild(head);
    points.forEach(function (p) { var row=document.createElement('tr');
      [p.date,p.count.toLocaleString()].forEach(function (value) { var cell=document.createElement('td'); cell.textContent=value; row.appendChild(cell); }); table.appendChild(row);
    });
    details.appendChild(table); container.appendChild(details);
  };
})();
