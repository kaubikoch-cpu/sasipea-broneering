(function () {
	'use strict';
	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function mins(v) { var m = /^(\d{1,2}):(\d{2})/.exec(v || ''); return m ? (+m[1]) * 60 + (+m[2]) : null; }

	// Kande vorm: kestuse kiirnupud ja jooksev kestus.
	var dur = document.querySelector('[data-sl-dur]');
	if (dur) {
		var form = dur.closest('form'), s = form.elements.start_time, e = form.elements.end_time, out = dur.querySelector('.sl-dur');
		var show = function () {
			var a = mins(s.value), b = mins(e.value);
			out.textContent = (a !== null && b !== null && b > a) ? ((b - a) / 60).toFixed(2).replace('.', ',') + ' h' : '';
			dur.querySelectorAll('.sl-chip').forEach(function (c) { c.classList.toggle('on', a !== null && b !== null && b - a === +c.dataset.min); });
		};
		dur.addEventListener('click', function (ev) {
			var c = ev.target.closest('.sl-chip');
			if (!c) { return; }
			var a = mins(s.value);
			if (a === null) { var d = new Date(); a = Math.max(0, d.getHours() * 60 + Math.floor(d.getMinutes() / 5) * 5 - (+c.dataset.min)); s.value = pad(Math.floor(a / 60)) + ':' + pad(a % 60); }
			var b = Math.min(a + (+c.dataset.min), 23 * 60 + 55);
			e.value = pad(Math.floor(b / 60)) + ':' + pad(b % 60);
			show();
		});
		s.addEventListener('input', show); e.addEventListener('input', show); show();
	}

	// Kinnitusküsimus enne pöördumatuid samme.
	document.querySelectorAll('form[data-sl-confirm]').forEach(function (f) {
		f.addEventListener('submit', function (ev) { if (!window.confirm(f.getAttribute('data-sl-confirm'))) { ev.preventDefault(); } });
	});

	// Vali kõik.
	var all = document.querySelector('[data-sl-all]');
	if (all) {
		all.addEventListener('change', function () {
			document.querySelectorAll('input[form="sl-bulk"]:not(:disabled)').forEach(function (c) { c.checked = all.checked; });
		});
	}

	// Telefonis: menüü avamine ja sulgemine.
	var burger = document.querySelector('.sl-burger'), shade = document.querySelector('.sl-shade');
	if (burger && shade) {
		var toggle = function (o) { document.body.classList.toggle('sl-open', o); burger.setAttribute('aria-expanded', o ? 'true' : 'false'); };
		burger.addEventListener('click', function () { toggle(!document.body.classList.contains('sl-open')); });
		shade.addEventListener('click', function () { toggle(false); });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { toggle(false); } });
	}

	// Aastaplaan: kalendrite sisse- ja väljalülitamine.
	document.querySelectorAll('[data-sl-cal]').forEach(function (cb) {
		cb.addEventListener('change', function () {
			document.querySelectorAll('.sl-ev[data-cal="' + cb.dataset.slCal + '"]').forEach(function (x) { x.classList.toggle('sl-hide', !cb.checked); });
		});
	});
	// Aastaplaan: tööülesannete filter töötaja järgi (valik jääb selles seadmes meelde).
	var empFilter = document.querySelector('[data-sl-emp-filter]');
	if (empFilter) {
		var applyEmp = function () {
			var v = empFilter.value;
			document.querySelectorAll('.sl-ev[data-emp]').forEach(function (x) { x.classList.toggle('sl-hide-emp', v !== '' && x.dataset.emp !== v); });
		};
		try {
			var saved = window.localStorage.getItem('slPlanEmp');
			if (saved && empFilter.querySelector('option[value="' + saved.replace(/[^0-9]/g, '') + '"]')) { empFilter.value = saved.replace(/[^0-9]/g, ''); }
		} catch (e) {}
		empFilter.addEventListener('change', function () {
			try { window.localStorage.setItem('slPlanEmp', empFilter.value); } catch (e) {}
			applyEmp();
		});
		applyEmp();
	}

	// 0.6.3: liiga suur fail peatatakse enne saatmist, et töö ei läheks kaduma.
	var mb = function (n) { return (Math.round(n / 104857.6) / 10).toString().replace('.', ',') + ' MB'; };
	document.querySelectorAll('input[type=file][data-sl-max]').forEach(function (inp) {
		var form = inp.form;
		if (!form) { return; }
		var note = document.createElement('p');
		note.className = 'sl-file-err';
		note.setAttribute('role', 'alert');
		note.hidden = true;
		inp.parentNode.appendChild(note);
		var check = function () {
			var max = parseInt(inp.dataset.slMax, 10) || 0, total = parseInt(inp.dataset.slTotal || '0', 10) || 0, sum = 0, msg = '';
			Array.prototype.forEach.call(inp.files || [], function (f) {
				sum += f.size;
				if (!msg && max && f.size > max) { msg = 'Fail "' + f.name + '" on ' + mb(f.size) + ', aga server võtab ühe failina kuni ' + mb(max) + '. Vali väiksem fail.'; }
			});
			if (!msg && total && sum > total - 200000) { msg = 'Valitud failid on kokku ' + mb(sum) + ', aga korraga mahub kuni ' + mb(total) + '. Laadi failid üles mitmes jaos.'; }
			note.textContent = msg;
			note.hidden = !msg;
			return !msg;
		};
		inp.addEventListener('change', check);
		form.addEventListener('submit', function (e) { if (!check()) { e.preventDefault(); note.scrollIntoView({ block: 'center' }); } });
	});
})();
