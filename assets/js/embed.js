/*
 * Sasipea Akadeemia: broneerimine ja modelliks registreerumine pop-up aknas teise kodulehe sees.
 * Lisa oma lehele üks rida:
 *   <script src="https://aeg.sasipea.ee/wp-content/plugins/sasipea-broneering/assets/js/embed.js" async></script>
 * Akna avab:
 *   - link, mille aadress lõpeb #broneeri või #modelliks;
 *   - link broneerimislehele (…/broneeri/) või modelliks registreerumise lehele (…/modelliks/);
 *   - element atribuudiga data-sasipea="broneeri" või data-sasipea="modell".
 * Kui JavaScript ei tööta, viib tavaline link lihtsalt broneerimislehele.
 */
(function () {
	'use strict';
	if (window.SasipeaEmbed) return;

	var script = document.currentScript || document.querySelector('script[src*="sasipea-broneering/assets/js/embed.js"]');
	if (!script || !script.src) return;
	var src = new URL(script.src, window.location.href);
	// Plugina lehe aadress: kõik enne /wp-content/.
	var home = src.origin + src.pathname.split('/wp-content/')[0];
	var KINDS = {
		broneeri: { title: 'Aja broneerimine', path: /\/broneeri\/?$/, hash: '#broneeri' },
		modell: { title: 'Tule modelliks', path: /\/modelliks\/?$/, hash: '#modelliks' }
	};

	var dialog, frame, titleEl, loadingEl, opened = '', finished = false;

	window.addEventListener('message', function (e) {
		if (e.origin === src.origin && e.data && e.data.sasipea === 'done') finished = true;
	});

	function css() {
		var s = document.createElement('style');
		s.textContent =
			'dialog.sasipea-pop{box-sizing:border-box;width:min(760px,calc(100vw - 24px));height:min(860px,calc(100vh - 32px));height:min(860px,calc(100dvh - 32px));max-width:none;max-height:none;margin:auto;padding:0;border:0;border-radius:12px;background:#fff;color:#2b2622;box-shadow:0 24px 70px rgba(0,0,0,.28);overflow:hidden;font:16px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}' +
			'dialog.sasipea-pop[open]{display:flex;flex-direction:column}' +
			'dialog.sasipea-pop::backdrop{background:rgba(35,30,25,.55)}' +
			'.sasipea-pop-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px 12px 20px;border-bottom:1px solid #ece6dc;flex:none}' +
			'.sasipea-pop-head small{display:block;font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#8a7f72;margin:0 0 2px}' +
			'.sasipea-pop-head strong{display:block;font:600 24px/1.15 "Cormorant Garamond",Georgia,"Times New Roman",serif;color:#2b2622}' +
			'dialog.sasipea-pop button.sasipea-pop-close{all:unset;box-sizing:border-box;flex:none;display:flex;align-items:center;justify-content:center;width:40px;height:40px;border-radius:50%;background:transparent;color:#2b2622;font:400 28px/1 system-ui,sans-serif;cursor:pointer}' +
			'dialog.sasipea-pop button.sasipea-pop-close:hover,dialog.sasipea-pop button.sasipea-pop-close:focus-visible{background:#f4efe6;color:#2b2622;outline:2px solid #c9a45c;outline-offset:1px}' +
			'dialog.sasipea-pop .sasipea-pop-head small,dialog.sasipea-pop .sasipea-pop-head strong{margin-top:0;padding:0}' +
			'.sasipea-pop-body{position:relative;flex:1 1 auto;min-height:0}' +
			'.sasipea-pop-body iframe{display:block;width:100%;height:100%;border:0;background:#fff}' +
			'.sasipea-pop-loading{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#8a7f72;background:#fff;margin:0}' +
			'.sasipea-pop-loading[hidden]{display:none}' +
			'html.sasipea-pop-open{overflow:hidden}' +
			'@media(max-width:600px){dialog.sasipea-pop{width:100vw;height:100vh;height:100dvh;border-radius:0}}';
		document.head.appendChild(s);
	}

	function build() {
		css();
		dialog = document.createElement('dialog');
		dialog.className = 'sasipea-pop';
		dialog.setAttribute('aria-labelledby', 'sasipea-pop-title');
		var head = document.createElement('div');
		head.className = 'sasipea-pop-head';
		var names = document.createElement('div');
		var eyebrow = document.createElement('small');
		eyebrow.textContent = 'Sasipea Akadeemia · õppesalong';
		titleEl = document.createElement('strong');
		titleEl.id = 'sasipea-pop-title';
		names.appendChild(eyebrow);
		names.appendChild(titleEl);
		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'sasipea-pop-close';
		close.setAttribute('aria-label', 'Sulge');
		close.textContent = '×';
		close.addEventListener('click', function () { dialog.close(); });
		head.appendChild(names);
		head.appendChild(close);
		var body = document.createElement('div');
		body.className = 'sasipea-pop-body';
		loadingEl = document.createElement('p');
		loadingEl.className = 'sasipea-pop-loading';
		loadingEl.textContent = 'Laen…';
		frame = document.createElement('iframe');
		frame.addEventListener('load', function () { loadingEl.hidden = true; });
		body.appendChild(frame);
		body.appendChild(loadingEl);
		dialog.appendChild(head);
		dialog.appendChild(body);
		// Klõps tumedal taustal sulgeb akna.
		dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
		dialog.addEventListener('close', function () {
			document.documentElement.classList.remove('sasipea-pop-open');
			// Pärast õnnestunud saatmist algab järgmine avamine puhtalt lehelt.
			if (finished) { finished = false; opened = ''; frame.src = 'about:blank'; }
		});
		document.body.appendChild(dialog);
	}

	function open(kind) {
		var k = KINDS[kind];
		if (!k) return false;
		if (!dialog) build();
		if (typeof dialog.showModal !== 'function') return false; // väga vana brauser: link viib lehele
		titleEl.textContent = k.title;
		frame.title = k.title;
		// Sama vorm jääb pooleli olles alles; teise vormi valimisel laetakse raam uuesti.
		if (opened !== kind) {
			loadingEl.hidden = false;
			frame.src = home + '/?sb_embed=' + kind;
			opened = kind;
		}
		if (!dialog.open) dialog.showModal();
		document.documentElement.classList.add('sasipea-pop-open');
		return true;
	}

	function kindOf(el) {
		var d = el.getAttribute('data-sasipea');
		if (d && KINDS[d]) return d;
		if (el.tagName !== 'A' || !el.href) return '';
		var u;
		try { u = new URL(el.href, window.location.href); } catch (e) { return ''; }
		for (var key in KINDS) {
			if (u.hash === KINDS[key].hash) return key;
			// Link plugina lehele; broneeringu halduse link (?halda=…) avaneb tavalisel viisil.
			if (u.origin === src.origin && !u.search && KINDS[key].path.test(u.pathname)) return key;
		}
		return '';
	}

	document.addEventListener('click', function (e) {
		if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
		var el = e.target.closest && e.target.closest('a[href], [data-sasipea]');
		if (!el) return;
		var kind = kindOf(el);
		if (kind && open(kind)) e.preventDefault();
	});

	window.SasipeaEmbed = { open: open };

	// Aadress lõpuga #broneeri või #modelliks avab akna kohe.
	function fromHash() {
		for (var key in KINDS) {
			if (window.location.hash === KINDS[key].hash) open(key);
		}
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fromHash);
	else fromHash();
})();
