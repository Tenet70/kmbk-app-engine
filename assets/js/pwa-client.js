/**
 * KMBK App Engine — Lightweight PWA Runtime (SW registration, Android + iOS Install Prompt, Toasts).
 */
(function () {
	'use strict';

	var cfg = window.kmbkAppEngineConfig;
	if (!cfg || !cfg.swUrl) return;

	var DISMISS_KEY = 'kmbkae_prompt_dismissed_until';
	var deferredPrompt = null;
	var isStandalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
	var ua = window.navigator.userAgent || '';
	var isIos = /iphone|ipad|ipod/i.test(ua) && !window.MSStream;
	var isSafari = /^((?!chrome|android|crios|fxios).)*safari/i.test(ua);

	function emitEvent(name, detail) {
		window.dispatchEvent(new CustomEvent('kmbk-app-engine:' + name, { detail: detail || {} }));
		if (window.kmbkMetricEngine && typeof window.kmbkMetricEngine.track === 'function') {
			window.kmbkMetricEngine.track('pwa_' + name, { label: cfg.appName || 'PWA' });
		}
	}

	if (isStandalone) {
		document.documentElement.classList.add('kmbkae-standalone');
		emitEvent('standalone_launch', { ios: isIos });
	}

	function isDismissed() {
		try {
			var until = parseInt(localStorage.getItem(DISMISS_KEY) || '0', 10);
			return until > Date.now();
		} catch (e) {
			return false;
		}
	}

	function setDismissed() {
		try {
			var days = parseInt(cfg.cooldownDays, 10);
			if (isNaN(days)) days = 14;
			localStorage.setItem(DISMISS_KEY, String(Date.now() + days * 86400000));
		} catch (e) {}
	}

	function showToast(text, actionLabel, onAction) {
		var existing = document.getElementById('kmbkae-toast');
		if (existing) existing.remove();

		var el = document.createElement('div');
		el.id = 'kmbkae-toast';
		el.className = 'kmbkae-toast';
		el.setAttribute('role', 'status');
		el.style.setProperty('--kmbkae-accent', cfg.themeColor || '#0f172a');

		var span = document.createElement('span');
		span.textContent = text;
		el.appendChild(span);

		if (actionLabel && typeof onAction === 'function') {
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'kmbkae-toast-btn';
			btn.textContent = actionLabel;
			btn.addEventListener('click', onAction);
			el.appendChild(btn);
		}

		document.body.appendChild(el);
		if (!actionLabel) {
			setTimeout(function () {
				if (el && el.parentNode) el.remove();
			}, 4000);
		}
	}

	// 1. Register Root-Scoped Service Worker & Detect Updates
	if ('serviceWorker' in navigator) {
		window.addEventListener('load', function () {
			navigator.serviceWorker.register(cfg.swUrl, { scope: cfg.swScope || '/' }).then(function (reg) {
				if (reg.waiting && cfg.toastUpdate) {
					promptSwReload(reg.waiting);
				}
				reg.addEventListener('updatefound', function () {
					var nw = reg.installing;
					if (!nw) return;
					nw.addEventListener('statechange', function () {
						if (nw.state === 'installed' && navigator.serviceWorker.controller && cfg.toastUpdate) {
							promptSwReload(nw);
						}
					});
				});
			}).catch(function () {});
		});
	}

	function promptSwReload(worker) {
		showToast((cfg.i18n && cfg.i18n.updateToast) || 'New version available', (cfg.i18n && cfg.i18n.reloadLabel) || 'Refresh', function () {
			worker.postMessage({ type: 'KMBKAE_SKIP_WAITING' });
			window.location.reload();
		});
	}

	// 2. Online / Offline Toasts
	if (cfg.toastOffline) {
		window.addEventListener('offline', function () {
			showToast((cfg.i18n && cfg.i18n.offlineToast) || 'You are offline.');
		});
		window.addEventListener('online', function () {
			showToast((cfg.i18n && cfg.i18n.onlineToast) || 'Back online!');
		});
	}

	// 3. Branded Install Banner (Chrome / Edge / Android)
	function renderInstallBanner(mode) {
		if (isStandalone || document.getElementById('kmbkae-install-banner')) return;

		var wrap = document.createElement('div');
		wrap.id = 'kmbkae-install-banner';
		wrap.className = 'kmbkae-banner kmbkae-banner--' + (cfg.promptPosition === 'top' ? 'top' : 'bottom');
		wrap.style.setProperty('--kmbkae-accent', cfg.themeColor || '#0f172a');

		var inner = document.createElement('div');
		inner.className = 'kmbkae-banner-inner';

		if (cfg.iconUrl) {
			var img = document.createElement('img');
			img.className = 'kmbkae-banner-icon';
			img.src = cfg.iconUrl;
			img.alt = cfg.appName || '';
			inner.appendChild(img);
		}

		var copy = document.createElement('div');
		copy.className = 'kmbkae-banner-copy';
		var title = document.createElement('strong');
		title.textContent = cfg.promptTitle || ('Install ' + (cfg.appName || 'App'));
		copy.appendChild(title);
		if (cfg.promptSubtitle) {
			var sub = document.createElement('span');
			sub.textContent = cfg.promptSubtitle;
			copy.appendChild(sub);
		}
		inner.appendChild(copy);

		var actions = document.createElement('div');
		actions.className = 'kmbkae-banner-actions';

		var installBtn = document.createElement('button');
		installBtn.type = 'button';
		installBtn.className = 'kmbkae-btn-primary';
		installBtn.textContent = cfg.promptButton || 'Install';
		installBtn.addEventListener('click', function () {
			if (mode === 'ios') {
				wrap.remove();
				openIosSheet();
			} else {
				triggerNativeInstall(wrap);
			}
		});

		var closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'kmbkae-btn-ghost';
		closeBtn.setAttribute('aria-label', (cfg.i18n && cfg.i18n.dismiss) || 'Dismiss');
		closeBtn.textContent = '×';
		closeBtn.addEventListener('click', function () {
			setDismissed();
			emitEvent('prompt_dismissed', { mode: mode });
			wrap.remove();
		});

		actions.appendChild(installBtn);
		actions.appendChild(closeBtn);
		inner.appendChild(actions);
		wrap.appendChild(inner);
		document.body.appendChild(wrap);
		emitEvent('prompt_shown', { mode: mode });
	}

	function triggerNativeInstall(bannerEl) {
		if (!deferredPrompt) return;
		deferredPrompt.prompt();
		deferredPrompt.userChoice.then(function (choice) {
			if (choice && choice.outcome === 'accepted') {
				emitEvent('installed', { mode: 'native' });
			} else {
				setDismissed();
				emitEvent('prompt_dismissed', { mode: 'native' });
			}
			deferredPrompt = null;
			if (bannerEl && bannerEl.parentNode) bannerEl.remove();
		});
	}

	// 4. Guided iOS Safari "Add to Home Screen" Sheet
	function openIosSheet() {
		if (document.getElementById('kmbkae-ios-sheet')) return;

		var backdrop = document.createElement('div');
		backdrop.id = 'kmbkae-ios-sheet';
		backdrop.className = 'kmbkae-ios-backdrop';
		backdrop.style.setProperty('--kmbkae-accent', cfg.themeColor || '#0f172a');

		var card = document.createElement('div');
		card.className = 'kmbkae-ios-card';

		var h = document.createElement('h3');
		h.textContent = cfg.promptTitle || ('Install ' + (cfg.appName || 'App'));
		card.appendChild(h);

		var ol = document.createElement('ol');
		ol.className = 'kmbkae-ios-steps';
		var steps = [
			(cfg.i18n && cfg.i18n.iosStep1) || 'Tap the Share button in Safari',
			(cfg.i18n && cfg.i18n.iosStep2) || 'Tap "Add to Home Screen"',
			(cfg.i18n && cfg.i18n.iosStep3) || 'Tap "Add" in the top-right corner'
		];
		steps.forEach(function (s) {
			var li = document.createElement('li');
			li.textContent = s;
			ol.appendChild(li);
		});
		card.appendChild(ol);

		var done = document.createElement('button');
		done.type = 'button';
		done.className = 'kmbkae-btn-primary kmbkae-btn-block';
		done.textContent = (cfg.i18n && cfg.i18n.gotIt) || 'Got it';
		done.addEventListener('click', function () {
			setDismissed();
			backdrop.remove();
		});
		card.appendChild(done);

		backdrop.addEventListener('click', function (e) {
			if (e.target === backdrop) {
				setDismissed();
				backdrop.remove();
			}
		});
		backdrop.appendChild(card);
		document.body.appendChild(backdrop);
		emitEvent('ios_guide_opened');
	}

	window.addEventListener('beforeinstallprompt', function (e) {
		e.preventDefault();
		deferredPrompt = e;
		updateShortcodeButtons();
		if (cfg.promptEnabled && !isStandalone && !isDismissed()) {
			setTimeout(function () {
				renderInstallBanner('native');
			}, parseInt(cfg.promptDelayMs, 10) || 2500);
		}
	});

	window.addEventListener('appinstalled', function () {
		deferredPrompt = null;
		var b = document.getElementById('kmbkae-install-banner');
		if (b) b.remove();
		emitEvent('installed', { mode: 'browser' });
	});

	if (isIos && isSafari && !isStandalone && cfg.promptIosEnabled && !isDismissed()) {
		setTimeout(function () {
			renderInstallBanner('ios');
		}, parseInt(cfg.promptDelayMs, 10) || 2500);
	}

	// 5. Wire up [kmbk_app_engine_install] shortcode buttons
	function updateShortcodeButtons() {
		var btns = document.querySelectorAll('[data-kmbkae-install-trigger]');
		btns.forEach(function (btn) {
			if (isStandalone) {
				btn.disabled = true;
				btn.textContent = (cfg.i18n && cfg.i18n.alreadyInstalled) || 'App Installed';
			}
		});
	}

	document.addEventListener('click', function (e) {
		var trigger = e.target && e.target.closest ? e.target.closest('[data-kmbkae-install-trigger]') : null;
		if (!trigger || isStandalone) return;
		if (deferredPrompt) {
			triggerNativeInstall(document.getElementById('kmbkae-install-banner'));
		} else if (isIos) {
			openIosSheet();
		} else {
			showToast('Use your browser menu to install ' + (cfg.appName || 'this app') + '.');
		}
	});

	document.addEventListener('DOMContentLoaded', updateShortcodeButtons);

	window.kmbkAppEngine = {
		isStandalone: isStandalone,
		openInstall: function () {
			if (deferredPrompt) {
				triggerNativeInstall(document.getElementById('kmbkae-install-banner'));
			} else if (isIos) {
				openIosSheet();
			}
		}
	};
})();
