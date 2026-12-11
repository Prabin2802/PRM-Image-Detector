/* PRM Image Detector admin screen. Vanilla JS, no dependencies. */
(function () {
	'use strict';

	var cfg = window.PRMImgDet;
	var root = document.getElementById('prm-imgdet');
	if (!root || !cfg) { return; }

	var PAGE_SIZE = 50;
	var CHECK_CHUNK = 5;
	var DOMAIN_IMAGE_CAP = 200;
	var THEME_KEY = 'prmImgdetTheme';

	function $(id) { return document.getElementById(id); }

	var els = {
		form: $('prm-form'),
		fields: $('prm-fields'),
		keywordGroup: $('prm-keyword-group'),
		externalGroup: $('prm-external-group'),
		keywords: $('prm-keywords'),
		whitelist: $('prm-whitelist'),
		chips: $('prm-chips'),
		cdnChips: $('prm-cdn-chips'),
		start: $('prm-start'),
		stop: $('prm-stop'),
		results: $('prm-results'),
		progress: $('prm-progress'),
		bar: $('prm-bar'),
		status: $('prm-status'),
		summary: $('prm-summary'),
		errors: $('prm-errors'),
		errorsTitle: $('prm-errors-title'),
		errorsList: $('prm-errors-list'),
		toolbar: $('prm-toolbar'),
		filter: $('prm-filter'),
		check: $('prm-check'),
		copy: $('prm-copy'),
		csv: $('prm-csv'),
		pills: $('prm-pills'),
		list: $('prm-list'),
		more: $('prm-more'),
		theme: $('prm-theme')
	};

	var state = {
		running: false,
		stopRequested: false,
		scanned: 0,
		total: 0,
		view: 'image',
		filter: '',
		pill: 'all',
		limit: PAGE_SIZE,
		byImage: new Map(),
		byPage: new Map(),
		errors: []
	};

	var PILLS = [
		{ key: 'all', i18n: 'pillAll', label: 'All', needsCheck: false },
		{ key: 'builder', i18n: 'pillBuilder', label: 'Page builder / meta', needsCheck: false },
		{ key: 'ok', i18n: 'pillActive', label: 'Active external (200)', needsCheck: true },
		{ key: 'broken', i18n: 'pillBroken', label: 'Broken (404)', needsCheck: true },
		{ key: 'error', i18n: 'pillError', label: 'Other errors', needsCheck: true },
		{ key: 'local', i18n: 'pillLocal', label: 'Has local copy', needsCheck: true }
	];

	/* ---------- helpers ---------- */

	function t(key, fallback) {
		return (cfg.i18n && cfg.i18n[key]) || fallback;
	}

	function fmt(template) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(template).replace(/%(\d+\$)?s/g, function (m, pos) {
			var idx = pos ? parseInt(pos, 10) - 1 : i++;
			return args[idx] !== undefined ? String(args[idx]) : '';
		});
	}

	function h(tag, props, kids) {
		var node = document.createElement(tag);
		if (props) {
			Object.keys(props).forEach(function (k) {
				if (k === 'class') { node.className = props[k]; }
				else if (k === 'text') { node.textContent = props[k]; }
				else { node.setAttribute(k, props[k]); }
			});
		}
		(kids || []).forEach(function (child) {
			if (child) { node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child); }
		});
		return node;
	}

	function safeHref(url) {
		return /^https?:\/\//i.test(url || '') ? url : '';
	}

	function link(url, text, cls) {
		var href = safeHref(url);
		if (!href) { return h('span', { text: text, 'class': cls || '' }); }
		return h('a', { href: href, target: '_blank', rel: 'noopener noreferrer', 'class': cls || '', text: text });
	}

	function hostOf(url) {
		try { return new URL(url).hostname.toLowerCase(); } catch (e) { return ''; }
	}

	function stripWww(host) { return host.replace(/^www\./, ''); }

	function isExternal(host) {
		return (cfg.siteHosts || []).indexOf(stripWww(host)) === -1;
	}

	function delay(ms) {
		return new Promise(function (resolve) { setTimeout(resolve, ms); });
	}

	function setStatus(message, kind) {
		els.status.textContent = message;
		els.status.className = 'prm-status' + (kind ? ' is-' + kind : '');
	}

	function badge(text, tone) {
		return h('span', { 'class': 'prm-badge' + (tone ? ' is-' + tone : ''), text: text });
	}

	/* ---------- theme switch ---------- */

	function systemDark() {
		return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
	}

	function currentTheme() {
		var set = root.getAttribute('data-theme');
		if (set === 'light' || set === 'dark') { return set; }
		return systemDark() ? 'dark' : 'light';
	}

	function syncThemeSwitch() {
		els.theme.setAttribute('aria-checked', String(currentTheme() === 'dark'));
	}

	try {
		var savedTheme = window.localStorage.getItem(THEME_KEY);
		if (savedTheme === 'light' || savedTheme === 'dark') { root.setAttribute('data-theme', savedTheme); }
	} catch (e) { /* storage unavailable */ }

	els.theme.addEventListener('click', function () {
		var next = currentTheme() === 'dark' ? 'light' : 'dark';
		root.setAttribute('data-theme', next);
		try { window.localStorage.setItem(THEME_KEY, next); } catch (e) { /* ignore */ }
		syncThemeSwitch();
	});
	syncThemeSwitch();

	/* ---------- form behaviour ---------- */

	function selectedMode() {
		var checked = root.querySelector('input[name="prm_mode"]:checked');
		return checked ? checked.value : 'external';
	}

	function syncMode() {
		var mode = selectedMode();
		els.keywordGroup.hidden = mode !== 'keyword';
		els.externalGroup.hidden = mode !== 'external';
	}

	Array.prototype.forEach.call(root.querySelectorAll('input[name="prm_mode"]'), function (radio) {
		radio.addEventListener('change', syncMode);
	});
	syncMode();

	function wireChips(container, input) {
		container.addEventListener('click', function (event) {
			var btn = event.target.closest('.prm-chip');
			if (!btn) { return; }
			var kw = btn.getAttribute('data-kw');
			var current = input.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
			if (current.map(function (s) { return s.toLowerCase(); }).indexOf(kw.toLowerCase()) === -1) {
				current.push(kw);
			}
			input.value = current.join(', ');
			input.focus();
		});
	}
	wireChips(els.chips, els.keywords);
	wireChips(els.cdnChips, els.whitelist);

	/* ---------- AJAX ---------- */

	function collectOptions() {
		var types = Array.prototype.map.call(root.querySelectorAll('.prm-type:checked'), function (el) { return el.value; });
		var match = root.querySelector('input[name="prm_match"]:checked');
		return {
			mode: selectedMode(),
			keywords: els.keywords.value,
			whitelist: els.whitelist.value,
			match_mode: match ? match.value : 'host',
			post_types: types,
			include_all: $('prm-drafts').checked ? '1' : '0',
			include_meta: $('prm-meta').checked ? '1' : '0',
			deep: $('prm-deep').checked ? '1' : '0'
		};
	}

	function buildBody(action, opts, extra) {
		var fd = new FormData();
		fd.append('action', action);
		fd.append('nonce', cfg.nonce);
		fd.append('mode', opts.mode);
		fd.append('keywords', opts.keywords);
		fd.append('whitelist', opts.whitelist);
		fd.append('match_mode', opts.match_mode);
		opts.post_types.forEach(function (type) { fd.append('post_types[]', type); });
		fd.append('include_all', opts.include_all);
		fd.append('include_meta', opts.include_meta);
		fd.append('deep', opts.deep);
		Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
		return fd;
	}

	async function post(body) {
		var response = await fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body });
		var json;
		try { json = await response.json(); } catch (e) { throw new Error(t('badResponse', 'Unexpected server response.')); }
		if (!json || !json.success) {
			throw new Error((json && json.data && json.data.message) || t('requestFailed', 'The request failed.'));
		}
		return json.data;
	}

	async function postWithRetry(makeBody, tries) {
		try {
			return await post(makeBody());
		} catch (err) {
			if (tries > 0 && !state.stopRequested) {
				await delay(1500);
				return postWithRetry(makeBody, tries - 1);
			}
			throw err;
		}
	}

	/* ---------- data ---------- */

	function resetData() {
		state.byImage = new Map();
		state.byPage = new Map();
		state.errors = [];
		state.scanned = 0;
		state.total = 0;
		state.limit = PAGE_SIZE;
		state.pill = 'all';
	}

	function ingest(findings) {
		(findings || []).forEach(function (finding) {
			var key = String(finding.loc.id);
			var page = state.byPage.get(key);
			if (!page) {
				page = { loc: finding.loc, items: [] };
				state.byPage.set(key, page);
			}
			finding.items.forEach(function (item) {
				var kinds = item.kinds || [];
				page.items.push(item);
				var image = state.byImage.get(item.url);
				if (!image) {
					image = { url: item.url, host: hostOf(item.url), locs: [], kinds: [], check: null };
					state.byImage.set(item.url, image);
				}
				image.locs.push({ loc: finding.loc, source: item.source, kinds: kinds });
				kinds.forEach(function (kind) {
					if (image.kinds.indexOf(kind) === -1) { image.kinds.push(kind); }
				});
			});
		});
	}

	/* ---------- progress / status ---------- */

	function setRunning(running) {
		state.running = running;
		els.fields.disabled = running;
		els.start.hidden = running;
		els.stop.hidden = !running;
		els.check.disabled = running;
		els.copy.disabled = running;
		els.csv.disabled = running;
	}

	function setProgress(done, total) {
		var pct = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 100;
		els.bar.style.width = pct + '%';
		els.progress.setAttribute('aria-valuenow', String(pct));
	}

	function updateSummary() {
		if (state.byImage.size > 0) {
			els.summary.textContent = fmt(t('summary', '%1$s image(s) found in %2$s page/post/place(s)'), state.byImage.size, state.byPage.size);
		} else {
			els.summary.textContent = '';
		}
	}

	function renderErrors() {
		if (state.errors.length === 0) {
			els.errors.hidden = true;
			return;
		}
		els.errors.hidden = false;
		els.errorsTitle.textContent = fmt(t('errors', '%s item(s) could not be fully scanned'), state.errors.length);
		els.errorsList.replaceChildren();
		state.errors.slice(0, 100).forEach(function (err) {
			els.errorsList.appendChild(h('li', { text: err.title + ': ' + err.message }));
		});
	}

	/* ---------- scan loop ---------- */

	async function runScan(event) {
		event.preventDefault();
		if (state.running) { return; }

		var opts = collectOptions();
		els.results.hidden = false;

		if (opts.post_types.length === 0) {
			setStatus(t('noTypes', 'Select at least one type of content to scan.'), 'error');
			return;
		}

		resetData();
		state.stopRequested = false;
		setRunning(true);
		els.toolbar.hidden = true;
		els.pills.hidden = true;
		els.list.replaceChildren();
		els.more.hidden = true;
		els.summary.textContent = '';
		els.errors.hidden = true;
		setProgress(0, 1);
		setStatus(t('starting', 'Preparing scan…'));

		var failure = null;

		try {
			var startData = await postWithRetry(function () { return buildBody('prm_imgdet_start', opts); }, 1);
			state.total = startData.total;
			ingest(startData.findings);

			var batch = opts.deep === '1' ? 5 : 25;
			var offset = 0;

			while (offset < state.total && !state.stopRequested) {
				var data = await postWithRetry(function () {
					return buildBody('prm_imgdet_scan', opts, { offset: offset, batch: batch });
				}, 2);

				ingest(data.findings);
				(data.errors || []).forEach(function (e) { state.errors.push(e); });

				if (!data.processed) { break; }
				offset = data.next_offset;
				state.scanned = Math.min(offset, state.total);

				setProgress(state.scanned, state.total);
				updateSummary();
				setStatus(fmt(t('scanning', 'Scanning… %1$s of %2$s items'), state.scanned, state.total));
			}
		} catch (err) {
			failure = err;
		}

		setRunning(false);
		updateSummary();
		renderErrors();

		if (failure) {
			setProgress(state.scanned, state.total);
			setStatus(t('failed', 'The scan was interrupted: ') + failure.message, 'error');
		} else if (state.stopRequested) {
			setProgress(state.scanned, state.total);
			setStatus(fmt(t('stopped', 'Scan stopped. %1$s of %2$s items checked.'), state.scanned, state.total));
		} else {
			state.scanned = state.total;
			setProgress(1, 1);
			var message = fmt(t('done', 'Scan complete. %1$s of %2$s items checked.'), state.total, state.total);
			if (opts.mode === 'keyword' && opts.keywords.trim() === '') { message += ' ' + t('noKeyword', ''); }
			setStatus(message, 'ok');
		}

		var hasResults = state.byImage.size > 0;
		els.toolbar.hidden = !hasResults;
		els.pills.hidden = !hasResults;
		renderPills();
		render();
	}

	/* ---------- status check (HTTP + local media match) ---------- */

	async function runCheck() {
		if (state.running) { return; }

		var urls = [];
		state.byImage.forEach(function (image, url) { if (!image.check) { urls.push(url); } });

		if (urls.length === 0) {
			setStatus(t('checkNothing', 'Every image has already been checked.'), 'ok');
			return;
		}

		state.stopRequested = false;
		setRunning(true);
		setProgress(0, urls.length);

		var done = 0;
		var failure = null;

		try {
			for (var i = 0; i < urls.length && !state.stopRequested; i += CHECK_CHUNK) {
				var chunk = urls.slice(i, i + CHECK_CHUNK);
				setStatus(fmt(t('checking', 'Checking images… %1$s of %2$s'), done, urls.length));

				var data = await postWithRetry(function () {
					var fd = new FormData();
					fd.append('action', 'prm_imgdet_check');
					fd.append('nonce', cfg.nonce);
					chunk.forEach(function (u) { fd.append('urls[]', u); });
					return fd;
				}, 1);

				var results = data.results || [];
				results.forEach(function (result, index) {
					var image = state.byImage.get(result.url) || (results.length === chunk.length ? state.byImage.get(chunk[index]) : null);
					if (image) { image.check = result; }
				});

				done += chunk.length;
				setProgress(done, urls.length);
				renderPills();
			}
		} catch (err) {
			failure = err;
		}

		setRunning(false);
		renderPills();
		render();

		if (failure) {
			setStatus(t('failed', 'The scan was interrupted: ') + failure.message, 'error');
		} else if (state.stopRequested) {
			setStatus(fmt(t('checkStopped', 'Status check stopped. %1$s of %2$s images checked.'), done, urls.length));
		} else {
			setProgress(1, 1);
			setStatus(t('checkDone', 'Status check complete.'), 'ok');
		}
	}

	/* ---------- filtering ---------- */

	function passesPill(image, pill) {
		var c = image.check;
		switch (pill) {
			case 'all': return true;
			case 'builder': return image.kinds.indexOf('builder') !== -1 || image.kinds.indexOf('meta') !== -1;
			case 'ok': return !!c && c.state === 'ok' && isExternal(image.host);
			case 'broken': return !!c && c.state === 'broken';
			case 'error': return !!c && c.state === 'error';
			case 'local': return !!c && !!c.local && !c.local.same_site;
			default: return true;
		}
	}

	function imageMatchesText(image, query) {
		if (!query) { return true; }
		if (image.url.toLowerCase().indexOf(query) !== -1) { return true; }
		return image.locs.some(function (l) { return l.loc.title.toLowerCase().indexOf(query) !== -1; });
	}

	function visibleImages() {
		var query = state.filter.toLowerCase();
		return Array.from(state.byImage.values()).filter(function (image) {
			return passesPill(image, state.pill) && imageMatchesText(image, query);
		});
	}

	function visiblePages() {
		var query = state.filter.toLowerCase();
		var pages = [];
		state.byPage.forEach(function (page) {
			var titleMatch = !query || page.loc.title.toLowerCase().indexOf(query) !== -1;
			var items = page.items.filter(function (item) {
				var image = state.byImage.get(item.url);
				if (!image || !passesPill(image, state.pill)) { return false; }
				return titleMatch || item.url.toLowerCase().indexOf(query) !== -1;
			});
			if (items.length > 0) { pages.push({ loc: page.loc, items: items }); }
		});
		return pages;
	}

	/* ---------- rendering ---------- */

	function renderPills() {
		var counts = {};
		var anyChecked = false;
		PILLS.forEach(function (p) { counts[p.key] = 0; });

		state.byImage.forEach(function (image) {
			if (image.check) { anyChecked = true; }
			PILLS.forEach(function (p) { if (passesPill(image, p.key)) { counts[p.key]++; } });
		});

		els.pills.replaceChildren();
		PILLS.forEach(function (p) {
			var muted = p.needsCheck && !anyChecked;
			var active = state.pill === p.key;
			var btn = h('button', {
				type: 'button',
				'class': 'prm-pill' + (active ? ' is-active' : '') + (muted ? ' is-muted' : ''),
				'data-pill': p.key,
				'aria-pressed': String(active),
				text: t(p.i18n, p.label) + ' (' + counts[p.key] + ')'
			});
			if (muted) { btn.setAttribute('title', t('notChecked', 'Run "Check status" to enable this filter.')); }
			els.pills.appendChild(btn);
		});
	}

	els.pills.addEventListener('click', function (event) {
		var btn = event.target.closest('.prm-pill');
		if (!btn) { return; }
		state.pill = btn.getAttribute('data-pill');
		state.limit = PAGE_SIZE;
		renderPills();
		render();
	});

	function locLinks(loc) {
		var wrap = h('span', { 'class': 'prm-loc-links' });
		if (safeHref(loc.edit)) { wrap.appendChild(link(loc.edit, t('edit', 'Edit'))); }
		if (loc.builder && safeHref(loc.builder.url)) {
			wrap.appendChild(link(loc.builder.url, fmt(t('editWith', 'Edit with %s'), loc.builder.label)));
		}
		if (safeHref(loc.view)) { wrap.appendChild(link(loc.view, t('view', 'View'))); }
		return wrap;
	}

	function typeBadge(loc) {
		var text = loc.type + (loc.status && loc.status !== 'publish' ? ' · ' + loc.status : '');
		return h('span', { 'class': 'prm-badge', text: text });
	}

	function checkBadges(image) {
		var wrap = h('span', { 'class': 'prm-badges' });
		var c = image.check;
		if (!c) { return wrap; }

		if (c.state === 'ok') {
			wrap.appendChild(badge(c.code + ' ' + t('ok', 'OK'), 'ok'));
		} else if (c.state === 'broken') {
			wrap.appendChild(badge(c.code + ' ' + t('notFound', 'Not found'), 'bad'));
		} else {
			wrap.appendChild(badge(c.code ? 'HTTP ' + c.code : (c.message || 'Error'), 'warn'));
		}

		if (c.notimage) { wrap.appendChild(badge(t('notAnImage', 'Not an image'), 'warn')); }

		if (c.local && !c.local.same_site) {
			var text = c.local.file_exists ? t('localCopy', 'Local copy exists') : t('localMissing', 'In media library (file missing)');
			wrap.appendChild(link(c.local.edit, text, 'prm-badge is-info'));
		}
		return wrap;
	}

	function hostButton(host) {
		var btn = h('button', { type: 'button', 'class': 'prm-hostlink', text: host || '(unknown)' });
		btn.addEventListener('click', function () {
			els.filter.value = host;
			state.filter = host;
			state.limit = PAGE_SIZE;
			render();
		});
		return btn;
	}

	function imageRow(image) {
		var thumb = h('img', { 'class': 'prm-thumb', alt: '', loading: 'lazy', referrerpolicy: 'no-referrer', src: image.url });
		thumb.addEventListener('error', function () { thumb.style.visibility = 'hidden'; });

		var locList = h('ul', { 'class': 'prm-locs' });
		image.locs.forEach(function (entry) {
			var li = h('li');
			li.appendChild(link(entry.loc.edit || entry.loc.view, entry.loc.title));
			li.appendChild(document.createTextNode(' '));
			li.appendChild(typeBadge(entry.loc));
			li.appendChild(locLinks(entry.loc));
			li.appendChild(h('div', { 'class': 'prm-row-meta', text: entry.source }));
			locList.appendChild(li);
		});

		var details = h('details', null, [
			h('summary', { text: fmt(t('foundOn', 'Used in %s place(s)'), image.locs.length) }),
			locList
		]);
		if (image.locs.length === 1) { details.open = true; }

		var ext = isExternal(image.host);
		var meta = h('div', { 'class': 'prm-row-meta' }, [
			hostButton(image.host),
			' ',
			badge(ext ? t('external', 'External') : t('thisSite', 'This site'), ext ? 'warn' : ''),
			' ',
			checkBadges(image)
		]);

		return h('div', { 'class': 'prm-row' }, [
			thumb,
			h('div', { 'class': 'prm-row-main' }, [
				link(image.url, image.url, 'prm-row-title'),
				meta,
				details
			])
		]);
	}

	function domainRow(group, openByDefault) {
		var ext = isExternal(group.host);
		var broken = group.images.filter(function (i) { return i.check && i.check.state === 'broken'; }).length;

		var summary = h('summary', { 'class': 'prm-domain-summary' }, [
			h('span', { 'class': 'prm-domain-name', text: group.host || '(unknown)' }),
			' ',
			badge(ext ? t('external', 'External') : t('thisSite', 'This site'), ext ? 'warn' : ''),
			' ',
			h('span', { 'class': 'prm-row-meta', text: fmt(t('imagesCount', '%s image(s)'), group.images.length) }),
			broken > 0 ? ' ' : null,
			broken > 0 ? badge(broken + ' ' + t('notFound', 'Not found'), 'bad') : null
		]);

		var nested = h('div', { 'class': 'prm-nested' });
		group.images.slice(0, DOMAIN_IMAGE_CAP).forEach(function (image) { nested.appendChild(imageRow(image)); });

		var details = h('details', null, [summary, nested]);
		details.open = !!openByDefault;

		return h('div', { 'class': 'prm-row' }, [h('div', { 'class': 'prm-row-main' }, [details])]);
	}

	function pageRow(page) {
		var imgList = h('ul', { 'class': 'prm-locs' });
		page.items.forEach(function (item) {
			var li = h('li');
			li.appendChild(link(item.url, item.url));
			li.appendChild(h('div', { 'class': 'prm-row-meta', text: item.source }));
			imgList.appendChild(li);
		});

		var details = h('details', null, [
			h('summary', { text: fmt(t('imagesCount', '%s image(s)'), page.items.length) }),
			imgList
		]);
		if (page.items.length <= 2) { details.open = true; }

		var title = h('div', null, [
			link(page.loc.edit || page.loc.view, page.loc.title, 'prm-row-title'),
			typeBadge(page.loc),
			locLinks(page.loc)
		]);

		return h('div', { 'class': 'prm-row' }, [
			h('div', { 'class': 'prm-row-main' }, [title, details])
		]);
	}

	function buildEntries() {
		if (state.view === 'page') {
			return visiblePages().sort(function (a, b) {
				return b.items.length - a.items.length || a.loc.title.localeCompare(b.loc.title);
			});
		}

		var images = visibleImages();

		if (state.view === 'domain') {
			var groups = new Map();
			images.forEach(function (image) {
				var g = groups.get(image.host);
				if (!g) { g = { host: image.host, images: [] }; groups.set(image.host, g); }
				g.images.push(image);
			});
			return Array.from(groups.values()).sort(function (a, b) {
				return b.images.length - a.images.length || a.host.localeCompare(b.host);
			});
		}

		return images.sort(function (a, b) {
			return b.locs.length - a.locs.length || a.url.localeCompare(b.url);
		});
	}

	function render() {
		var entries = buildEntries();

		els.list.replaceChildren();

		if (entries.length === 0) {
			if (!state.running) {
				var filtered = state.filter || state.pill !== 'all';
				var message = filtered ? t('noFilterMatch', 'Nothing matches your filter.') : t('noResults', 'No matching images were found.');
				els.list.appendChild(h('div', { 'class': 'prm-empty', text: message }));
			}
			els.more.hidden = true;
			return;
		}

		var visible = entries.slice(0, state.limit);
		var fragment = document.createDocumentFragment();
		visible.forEach(function (entry) {
			if (state.view === 'image') { fragment.appendChild(imageRow(entry)); }
			else if (state.view === 'domain') { fragment.appendChild(domainRow(entry, entries.length <= 3)); }
			else { fragment.appendChild(pageRow(entry)); }
		});
		els.list.appendChild(fragment);

		if (entries.length > visible.length) {
			els.more.hidden = false;
			els.more.textContent = t('showMore', 'Show more') + ' (' + (entries.length - visible.length) + ')';
		} else {
			els.more.hidden = true;
		}
	}

	/* ---------- toolbar actions ---------- */

	Array.prototype.forEach.call(root.querySelectorAll('.prm-seg-btn'), function (btn) {
		btn.addEventListener('click', function () {
			state.view = btn.getAttribute('data-view');
			state.limit = PAGE_SIZE;
			Array.prototype.forEach.call(root.querySelectorAll('.prm-seg-btn'), function (other) {
				var active = other === btn;
				other.classList.toggle('is-active', active);
				other.setAttribute('aria-pressed', String(active));
			});
			render();
		});
	});

	els.filter.addEventListener('input', function () {
		state.filter = els.filter.value.trim();
		state.limit = PAGE_SIZE;
		render();
	});

	els.more.addEventListener('click', function () {
		state.limit += PAGE_SIZE;
		render();
	});

	els.check.addEventListener('click', runCheck);

	els.copy.addEventListener('click', async function () {
		var urls = visibleImages().map(function (image) { return image.url; }).join('\n');
		try {
			await navigator.clipboard.writeText(urls);
			setStatus(t('copied', 'Copied to the clipboard.'), 'ok');
		} catch (e) {
			setStatus(t('copyFailed', 'Could not copy to the clipboard.'), 'error');
		}
	});

	function csvCell(value) {
		var text = String(value === undefined || value === null ? '' : value);
		// Neutralise spreadsheet formula injection.
		if (/^[=+\-@\t\r]/.test(text)) { text = "'" + text; }
		return '"' + text.replace(/"/g, '""') + '"';
	}

	els.csv.addEventListener('click', function () {
		var rows = [[
			'Image URL', 'Image host', 'Host type', 'HTTP status', 'Local copy URL',
			'Found in', 'Type', 'Status', 'Source', 'Kinds', 'Edit link', 'Builder link', 'View link'
		]];

		visibleImages().forEach(function (image) {
			var c = image.check;
			var hostType = isExternal(image.host) ? 'External' : 'This site';
			var httpStatus = c ? (c.code ? String(c.code) : (c.message || 'error')) : '';
			var localUrl = c && c.local && !c.local.same_site ? c.local.url : '';

			image.locs.forEach(function (entry) {
				rows.push([
					image.url, image.host, hostType, httpStatus, localUrl,
					entry.loc.title, entry.loc.type, entry.loc.status, entry.source, (entry.kinds || []).join('|'),
					entry.loc.edit, entry.loc.builder ? entry.loc.builder.url : '', entry.loc.view
				]);
			});
		});

		var csv = '\uFEFF' + rows.map(function (row) { return row.map(csvCell).join(','); }).join('\r\n');
		var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
		var url = URL.createObjectURL(blob);
		var a = h('a', { href: url, download: 'prm-image-detector-results.csv' });
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
	});

	/* ---------- wiring ---------- */

	els.form.addEventListener('submit', runScan);
	els.stop.addEventListener('click', function () {
		state.stopRequested = true;
		els.stop.disabled = true;
		setTimeout(function () { els.stop.disabled = false; }, 1500);
	});
})();
