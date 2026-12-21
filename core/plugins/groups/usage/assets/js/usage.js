/**
 * @package    hubzero-cms
 * @copyright  Copyright (c) 2005-2020 The Regents of the University of California.
 * @license    http://opensource.org/licenses/MIT MIT
 */

if (!jq) {
	var jq = $;
}

//on document ready
jQuery(document).ready(function(jq){
	var $ = jq;

	//setup datepicker
	$('.datepicker').datepicker({
		format: 'm/d/Y'
	});

	var chartEl = document.getElementById('page_views_chart');
	if (!chartEl) {
		return;
	}

	var traffic = JSON.parse(chartEl.getAttribute('data-traffic') || '[]'),
		labels  = JSON.parse(chartEl.getAttribute('data-labels') || '{}');

	//export menu
	var button = $('#page_views_toolbar .dropbtn'),
		menu   = $('#toolbar-dropdown');

	function toggleMenu(open) {
		menu.toggleClass('show', open);
		button.toggleClass('open', open).attr('aria-expanded', open ? 'true' : 'false');
	}

	button.on('click', function(e) {
		e.stopPropagation();
		toggleMenu(!menu.hasClass('show'));
	});

	$(document).on('click', function() {
		toggleMenu(false);
	});

	//CSV export is built from the raw data, so it doesn't depend on the chart.
	//period_start/period_end are the days actually counted for each period.
	var csv = ['period_start,period_end,partial,pageviews,unique_visitors'];
	for (var i = 0; i < traffic.length; i++) {
		csv.push([
			traffic[i].from,
			traffic[i].to,
			traffic[i].partial ? 1 : 0,
			traffic[i].views,
			traffic[i].visitors
		].join(','));
	}
	$('#toolbar-csv').attr('href', 'data:text/csv;charset=utf-8,' + encodeURIComponent(csv.join('\n') + '\n'));

	if (typeof google === 'undefined' || !google.charts) {
		return;
	}

	//Dates are Y-m-d; build them in local time so the axis shows the right day
	function toDate(ymd) {
		var d = ymd.split('-');
		return new Date(parseInt(d[0], 10), parseInt(d[1], 10) - 1, parseInt(d[2], 10));
	}

	var dayFormat   = new Intl.DateTimeFormat(undefined, {month: 'short', day: 'numeric', year: 'numeric'}),
		monthFormat = new Intl.DateTimeFormat(undefined, {month: 'long', year: 'numeric'});

	//Tooltip heading for a period: the day, the month, or the days counted
	function periodLabel(row) {
		var from = toDate(row.from),
			to   = toDate(row.to),
			label;

		if (row.from == row.to) {
			label = dayFormat.format(from);
		} else if (!row.partial && from.getDate() == 1 && to.getDate() > 27) {
			label = monthFormat.format(from);
		} else if (dayFormat.formatRange) {
			label = dayFormat.formatRange(from, to);
		} else {
			label = dayFormat.format(from) + ' \u2013 ' + dayFormat.format(to);
		}

		if (row.partial) {
			label += ' (' + (labels.partial || 'partial') + ')';
		}

		return label;
	}

	google.charts.load('current', {
		packages: ['corechart']
	});

	google.charts.setOnLoadCallback(function() {
		var data = new google.visualization.DataTable();
		data.addColumn('date', labels.date || 'Date');
		data.addColumn('number', labels.views || 'Pageviews');
		data.addColumn({type: 'string', role: 'style'});
		data.addColumn('number', labels.visitors || 'Unique Visitors');
		data.addColumn({type: 'string', role: 'style'});

		//Partial periods (cut short by the date range) get hollow points
		var colors = ['#3366cc', '#dc3912'];
		function pointStyle(partial, color) {
			return partial ? 'point { fill-color: #fff; stroke-color: ' + color + '; stroke-width: 2 }' : null;
		}

		for (var i = 0; i < traffic.length; i++) {
			data.addRow([
				{v: toDate(traffic[i].date), f: periodLabel(traffic[i])},
				traffic[i].views,
				pointStyle(traffic[i].partial, colors[0]),
				traffic[i].visitors,
				pointStyle(traffic[i].partial, colors[1])
			]);
		}

		var options = {
			height: 240,
			colors: colors,
			focusTarget: 'category',
			legend: {
				position: 'top'
			},
			pointSize: 6,
			axisTitlesPosition: 'none',
			explorer: {
				actions: ['dragToZoom', 'rightClickToReset'],
				keepInBounds: true
			},
			hAxis: {
				textStyle: {
					fontSize: 10
				}
			},
			vAxis: {
				minValue: 5,
				format: '0'
			},
			chartArea: {
				width: '92%'
			}
		};

		var chart = new google.visualization.LineChart(chartEl);

		//image exports are available once the chart has rendered
		google.visualization.events.addListener(chart, 'ready', function() {
			$('#toolbar-png').attr('href', chart.getImageURI());

			var svg = chartEl.querySelector('svg');
			if (svg) {
				var markup = new XMLSerializer().serializeToString(svg);
				$('#toolbar-svg').attr('href', 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(markup));
			}
		});

		// [a11y] Google Charts adds aria-label on bare div without role;
		// observe the chart container and add role=img when they appear
		new MutationObserver(function(mutations, obs) {
			var divs = chartEl.querySelectorAll('div[aria-label]:not([role])');
			for (var i = 0; i < divs.length; i++) {
				divs[i].setAttribute('role', 'img');
			}
			if (divs.length) obs.disconnect();
		}).observe(chartEl, {childList: true, subtree: true, attributes: true});

		chart.draw(data, options);

		//redraw at the new width when the window is resized
		var resizeTimer;
		$(window).on('resize', function() {
			clearTimeout(resizeTimer);
			resizeTimer = setTimeout(function() {
				chart.draw(data, options);
			}, 250);
		});
	});
});
