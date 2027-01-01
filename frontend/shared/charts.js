/* ==========================================================================
   Equipify — shared column chart (vanilla JS, load with charts.css)

     EquipifyCharts.columns(container, {
       label:  'New rental requests',        what is counted, for screen readers
       points: [{date: '2026-12-31' | '2026-12', value: 3}, ...],
       format: function (value) { ... }      how a value reads, e.g. as LKR
     })

   One series over days or months, drawn as SVG at the container's own width and
   again when that changes. Each column shows its date and value on hover and on
   keyboard focus (arrow keys move along), and a table under the chart holds the
   same numbers. Drawing into the same container again replaces the chart.
   ========================================================================== */

(function () {
  'use strict';

  var SVG = 'http://www.w3.org/2000/svg';
  var HEIGHT = 200;
  var TOP = 12;
  var BOTTOM = 26;       // room for the dates
  var MAX_COLUMN = 24;
  var GAP = 2;
  var LABEL_WIDTH = 64;  // a date needs this much to stand clear of the next
  var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function shape(tag, attributes, text) {
    var node = document.createElementNS(SVG, tag);
    Object.keys(attributes).forEach(function (name) { node.setAttribute(name, attributes[name]); });
    if (text !== undefined) node.textContent = text;
    return node;
  }

  /** '2026-12-31' -> '31 Dec' ('31 Dec 2026' in full), '2026-12' -> 'Dec' ('Dec 2026') */
  function dateText(date, full) {
    var parts = date.split('-');
    var month = MONTHS[Number(parts[1]) - 1];
    return (parts[2] ? Number(parts[2]) + ' ' : '') + month + (full ? ' ' + parts[0] : '');
  }

  /** The round number at or above max that splits into `steps` whole, round steps. */
  function niceTop(max) {
    if (max <= 4) return 4;
    var size = Math.pow(10, Math.floor(Math.log10(max / 4)));
    var step = [1, 2, 2.5, 5, 10].filter(function (n) {
      return n * size * 4 >= max && (size >= 10 || n !== 2.5);
    })[0];
    return step * size * 4;
  }

  /** Axis numbers: in full under 10,000, else 20K or 1.5M, the same way along one axis. */
  function axisText(value, top) {
    if (top < 10000) return value.toLocaleString('en-LK');
    var unit = top < 1000000 ? [1000, 'K'] : [1000000, 'M'];
    return value === 0 ? '0' : Number((value / unit[0]).toFixed(2)).toLocaleString('en-LK') + unit[1];
  }

  /** A column with rounded top corners, flat on the baseline. */
  function columnPath(x, y, width, height) {
    var r = Math.min(4, width / 2, height);
    return 'M' + x + ',' + (y + height) + 'V' + (y + r) + 'Q' + x + ',' + y + ' ' + (x + r) + ',' + y +
      'H' + (x + width - r) + 'Q' + (x + width) + ',' + y + ' ' + (x + width) + ',' + (y + r) + 'V' + (y + height) + 'Z';
  }

  function draw(plot, options) {
    var points = options.points;
    var width = plot.clientWidth;
    if (!width) return;
    var top = niceTop(Math.max.apply(null, points.map(function (p) { return p.value; })));
    var left = 14 + axisText(top, top).length * 7;
    var band = (width - left) / points.length;
    var thick = Math.max(1, Math.min(MAX_COLUMN, band - GAP));
    var floor = HEIGHT - BOTTOM;
    var scale = (floor - TOP) / top;

    var svg = shape('svg', { width: width, height: HEIGHT, role: 'group', 'aria-label': options.label });
    for (var i = 0; i <= 4; i++) {
      var y = Math.round(floor - i * (floor - TOP) / 4) + 0.5;
      svg.appendChild(shape('line', { x1: left, x2: width, y1: y, y2: y, 'class': i ? 'chart-grid' : 'chart-base' }));
      svg.appendChild(shape('text', { x: left - 8, y: y + 4, 'class': 'chart-tick chart-tick--y' }, axisText(top * i / 4, top)));
    }

    var tip = el('div', 'chart-tip');
    tip.hidden = true;
    var tipValue = el('strong');
    var tipDate = el('span');
    tip.appendChild(tipValue);
    tip.appendChild(tipDate);

    var every = Math.ceil(points.length / Math.max(1, Math.floor((width - left) / LABEL_WIDTH)));
    var targets = points.map(function (point, n) {
      var x = left + n * band;
      var tall = point.value > 0 ? Math.max(2, point.value * scale) : 0;
      var column = shape('path', { d: tall ? columnPath(x + (band - thick) / 2, floor - tall, thick, tall) : '', 'class': 'chart-column' });
      svg.appendChild(column);

      // Counted back from the newest date, so that one always has its label.
      if ((points.length - 1 - n) % every === 0) {
        var last = n === points.length - 1 && points.length > 12;
        svg.appendChild(shape('text', {
          x: last ? width : x + band / 2, y: HEIGHT - 6, 'class': 'chart-tick' + (last ? ' chart-tick--end' : '')
        }, dateText(point.date)));
      }

      // The whole band answers, not only the painted column.
      var target = shape('rect', {
        x: x, y: TOP, width: band, height: floor - TOP, 'class': 'chart-target', tabindex: n === points.length - 1 ? 0 : -1,
        role: 'img', 'aria-label': dateText(point.date, true) + ': ' + options.format(point.value)
      });
      function show() {
        tipValue.textContent = options.format(point.value);
        tipDate.textContent = dateText(point.date, true);
        tip.hidden = false;
        var middle = x + band / 2;
        tip.style.left = Math.max(0, Math.min(width - tip.offsetWidth, middle - tip.offsetWidth / 2)) + 'px';
        tip.style.top = Math.max(0, floor - tall - tip.offsetHeight - 8) + 'px';
        column.classList.add('is-active');
      }
      function hide() {
        tip.hidden = true;
        column.classList.remove('is-active');
      }
      target.addEventListener('pointerenter', show);
      target.addEventListener('pointerleave', hide);
      target.addEventListener('focus', show);
      target.addEventListener('blur', hide);
      target.addEventListener('keydown', function (event) {
        var step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
        if (!step || !targets[n + step]) return;
        event.preventDefault();
        target.setAttribute('tabindex', -1);
        targets[n + step].setAttribute('tabindex', 0);
        targets[n + step].focus();
      });
      return target;
    });
    targets.forEach(function (target) { svg.appendChild(target); });
    plot.replaceChildren(svg, tip);
  }

  function table(options) {
    var box = el('details', 'chart-table');
    box.appendChild(el('summary', null, 'Show as a table'));
    var grid = el('table');
    grid.appendChild(el('caption', 'sr-only', options.label));
    var body = el('tbody');
    options.points.slice().reverse().forEach(function (point) {
      var row = el('tr');
      var date = el('th', null, dateText(point.date, true));
      date.scope = 'row';
      row.appendChild(date);
      row.appendChild(el('td', null, options.format(point.value)));
      body.appendChild(row);
    });
    grid.appendChild(body);
    box.appendChild(grid);
    return box;
  }

  function columns(container, options) {
    var old = container.querySelector('details');
    var plot = el('div', 'chart-plot');
    var numbers = table(options);
    numbers.open = Boolean(old && old.open);
    if (container.chartObserver) container.chartObserver.disconnect();
    container.replaceChildren(plot, numbers);

    var drawn = 0;
    container.chartObserver = new ResizeObserver(function () {
      if (plot.clientWidth === drawn) return;
      drawn = plot.clientWidth;
      draw(plot, options);
    });
    container.chartObserver.observe(plot);
  }

  window.EquipifyCharts = { columns: columns };
})();
