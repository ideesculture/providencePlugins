/* statisticsViewer: the table and the chart of one report */
(function() {
	'use strict';

	var table = document.getElementById('svTable');
	if (table && window.DataTable) {
		var rows = parseInt(table.getAttribute('data-rows'), 10) || 0;
		var options = Object.assign({}, window.svDataTableOptions || {}, {
			order: [],                      // keep the order of the query
			paging: rows > 25, pageLength: 25,
			searching: rows > 10, info: rows > 25
		});
		new DataTable(table, options);
	}

	var holder = document.getElementById('svChart'), source = document.getElementById('svData');
	if (!holder || !source || !window.Chart) { return; }
	var data = JSON.parse(source.textContent);

	// Categorical colours, always given in this order; a ninth mark is never a new colour
	var SERIES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
	var OTHER = '#9aa0a6', SURFACE = '#ffffff', TEXT = '#191919', TEXT_2 = '#666666', GRID = '#e6e8ea';
	var locale = document.documentElement.lang || 'fr';
	var number = function(v) { return (v === null || v === undefined) ? '' : Number(v).toLocaleString(locale, { maximumFractionDigits: 2 }); };

	Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
	Chart.defaults.font.size = 12;
	Chart.defaults.color = TEXT_2;

	var whole = data.series.every(function(s) { return s.values.every(function(v) { return v === null || Number.isInteger(v); }); });

	/** A pie reads only a few slices: the smallest ones are folded into "Other" */
	function pieData() {
		var values = data.series[0].values.map(function(v) { return (v > 0) ? v : 0; });
		var items = data.labels.map(function(label, i) { return { label: label, value: values[i] }; });
		if (items.length > SERIES.length) {
			var ranked = items.slice().sort(function(a, b) { return b.value - a.value; });
			var kept = ranked.slice(0, SERIES.length - 1);
			var rest = ranked.slice(SERIES.length - 1).reduce(function(sum, item) { return sum + item.value; }, 0);
			items = items.filter(function(item) { return kept.indexOf(item) !== -1; });
			items.push({ label: data.other, value: rest, other: true });
		}
		return items;
	}

	function config(type) {
		if (type === 'pie') {
			var items = pieData(), total = items.reduce(function(sum, item) { return sum + item.value; }, 0) || 1;
			var share = function(v) { return (v / total).toLocaleString(locale, { style: 'percent', maximumFractionDigits: 1 }); };
			var next = 0;
			return {
				type: 'pie',
				data: {
					labels: items.map(function(item) { return item.label; }),
					datasets: [{
						data: items.map(function(item) { return item.value; }),
						backgroundColor: items.map(function(item) { return item.other ? OTHER : SERIES[next++]; }),
						borderColor: SURFACE, borderWidth: 2, hoverOffset: 6
					}]
				},
				options: {
					maintainAspectRatio: false,
					plugins: {
						legend: {
							position: (holder.clientWidth < 640) ? 'bottom' : 'right',   // a narrow screen has no room beside the pie
							labels: {
								color: TEXT, usePointStyle: true, pointStyle: 'rectRounded', padding: 12,
								generateLabels: function(chart) {
									var set = chart.data.datasets[0];
									return chart.data.labels.map(function(label, i) {
										return { text: label + ' : ' + number(set.data[i]) + ' (' + share(set.data[i]) + ')', fillStyle: set.backgroundColor[i], strokeStyle: SURFACE, lineWidth: 0, hidden: !chart.getDataVisibility(i), index: i, fontColor: TEXT };
									});
								}
							}
						},
						tooltip: { callbacks: { label: function(ctx) { return ' ' + number(ctx.parsed) + ' (' + share(ctx.parsed) + ')'; } } }
					}
				}
			};
		}

		var horizontal = (type === 'bar'), bars = horizontal || (type === 'column');
		var several = data.series.length > 1;
		var datasets = data.series.slice(0, SERIES.length).map(function(series, i) {
			var color = SERIES[i];
			var set = { label: series.name, data: series.values, backgroundColor: color, borderColor: color };
			if (bars) {
				set.borderRadius = 4; set.maxBarThickness = 44; set.borderWidth = 0;
				set.categoryPercentage = 0.8; set.barPercentage = several ? 0.9 : 0.8;
			} else {
				set.borderWidth = 2; set.pointRadius = 4; set.pointHoverRadius = 6;
				set.pointBackgroundColor = color; set.pointBorderColor = SURFACE; set.pointBorderWidth = 2;
				set.tension = 0; set.stepped = (type === 'step') ? 'middle' : false;
				if (type === 'area') { set.fill = 'origin'; set.backgroundColor = color + '2e'; }
			}
			return set;
		});
		var measure = { beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { precision: whole ? 0 : undefined, callback: function(v) { return number(v); } } };
		var category = { grid: { display: false }, border: { color: '#b8bfc4' }, ticks: { color: TEXT } };
		return {
			type: bars ? 'bar' : 'line',
			data: { labels: data.labels, datasets: datasets },
			options: {
				maintainAspectRatio: false,
				indexAxis: horizontal ? 'y' : 'x',
				interaction: { mode: 'index', intersect: false, axis: horizontal ? 'y' : 'x' },
				scales: horizontal ? { x: measure, y: category } : { x: category, y: measure },
				plugins: {
					// one series is named by the title of the report: no legend for it
					legend: { display: several, position: 'top', align: 'start', labels: { color: TEXT, usePointStyle: true, pointStyle: 'rectRounded' } },
					tooltip: { callbacks: { label: function(ctx) { return ' ' + ctx.dataset.label + ' : ' + number(horizontal ? ctx.parsed.x : ctx.parsed.y); } } }
				}
			}
		};
	}

	var chart = null;
	function draw(type) {
		if (chart) { chart.destroy(); chart = null; }
		holder.hidden = (type === 'none');
		if (type === 'none') { return; }
		// horizontal bars need room for each label
		holder.style.height = (type === 'bar') ? Math.max(220, 34 * data.labels.length * Math.min(data.series.length, 3) + 70) + 'px' : '';
		chart = new Chart(document.getElementById('svCanvas'), config(type));
	}

	var buttons = document.querySelectorAll('[data-sv-chart]');
	buttons.forEach(function(button) {
		button.addEventListener('click', function() {
			buttons.forEach(function(other) { other.setAttribute('aria-pressed', other === button ? 'true' : 'false'); });
			draw(button.getAttribute('data-sv-chart'));
		});
	});
	draw(data.type);
})();
