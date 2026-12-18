/**
 * KMBK App Engine — Lightweight PWA Runtime v1.1.0
 * Handles root-scoped SW registration & safe update reload, Android/iOS/iPadOS install prompts,
 * targeting checks, auth cache invalidation, event replay queue, and toasts.
 */
(function () {
	'use strict';

	var cfg = window.kmbkAppEngineConfig;
	if (!cfg || !cfg.swUrl) return;

	var DISMISS_KEY = 'kmbkae_prompt_dismissed_until';
	var PV_KEY = 'kmbkae_session_pageviews';
	var deferredPrompt = null;
	var installReported = false;
	var reloading = false;
	var eventLog = [];

	function matchesDisplayMode(mode) {
		return !!(window.matchMedia && window.matchMedia('(display-mode: ' + mode + ')').matches);
	}

	var ua = window.navigator.userAgent || '';
	var isKmbkApk = window.isKmbkAndroidApk === true || /KMBKAppEngineAPK/i.test(ua);

	var isStandalone = isKmbkApk ||
		matchesDisplayMode('standalone') ||
		matchesDisplayMode('fullscreen') ||
		matchesDisplayMode('minimal-ui') ||
		window.navigator.standalone === true;
	var isIpadOs = navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;
	var isIos = (/iphone|ipad|ipod/i.test(ua) || isIpadOs) && !window.MSStream;
	var isAndroid = /android/i.test(ua);
	var isMobile = isIos || isAndroid || /mobile/i.test(ua);
	var isSafari = /^((?!chrome|android|crios|fxios|edgios).)*safari/i.test(ua);
	var platform = isIos ? 'ios' : (isAndroid ? 'android' : 'desktop');

	function getPageviews() {
		try {
			var cur = parseInt(sessionStorage.getItem(PV_KEY) || '0', 10) + 1;
			sessionStorage.setItem(PV_KEY, String(cur));
			return cur;
		} catch (e) {
			return 1;
		}
	}
	var sessionPageviews = getPageviews();

	function emitEvent(name, detail) {
		var payload = Object.assign({ platform: platform, standalone: isStandalone }, detail || {});
		eventLog.push({ name: name, detail: payload });
		window.dispatchEvent(new CustomEvent('kmbk-app-engine:' + name, { detail: payload }));
		if (window.kmbkMetricEngine && typeof window.kmbkMetricEngine.track === 'function') {
			window.kmbkMetricEngine.track('pwa_' + name, { label: cfg.appName || 'PWA', platform: platform });
		}
	}

	if (isStandalone) {
		document.documentElement.classList.add('kmbkae-standalone');
		// Defer standalone_launch slightly so dependent Pro scripts receive it reliably, and also expose via eventLog.
		setTimeout(function () {
			emitEvent('standalone_launch', { ios: isIos });
		}, 0);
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

	function passesTargeting() {
		if (cfg.promptSuppressed) return false;
		var minPv = parseInt(cfg.minPageviews, 10) || 1;
		if (sessionPageviews < minPv) return false;

		var dev = cfg.deviceTarget || 'all';
		if (dev === 'mobile' && !isMobile) return false;
		if (dev === 'desktop' && isMobile) return false;

		return true;
	}

	function schedulePrompt(renderFn) {
		if (!passesTargeting()) return;
		var delay = parseInt(cfg.promptDelayMs, 10);
		if (isNaN(delay) || delay < 0) delay = 2500;
		var minScroll = parseInt(cfg.minScrollPct, 10) || 0;

		function triggerWithDelay() {
			setTimeout(renderFn, delay);
		}

		if (minScroll <= 0) {
			triggerWithDelay();
			return;
		}

		var fired = false;
		function onScroll() {
			if (fired) return;
			var docH = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
			var pct = Math.round((window.scrollY / docH) * 100);
			if (pct >= minScroll) {
				fired = true;
				window.removeEventListener('scroll', onScroll);
				triggerWithDelay();
			}
		}
		window.addEventListener('scroll', onScroll, { passive: true });
		onScroll();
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

	// 1. Register Root-Scoped Service Worker, Safe Waiting Update Flow & Auth Cache Clear
	var swRegPromise = null;
	if ('serviceWorker' in navigator) {
		swRegPromise = new Promise(function (resolve) {
			window.addEventListener('load', function () {
				navigator.serviceWorker.register(cfg.swUrl, { scope: cfg.swScope || '/' }).then(function (reg) {
					resolve(reg);

					// Clear cached HTML pages when WordPress login/logout cookie flag is present.
					if (document.cookie.indexOf('kmbkae_clear_pages=1') !== -1) {
						document.cookie = 'kmbkae_clear_pages=; Max-Age=0; path=' + (cfg.swScope || '/');
						var target = navigator.serviceWorker.controller || reg.active;
						if (target) {
							target.postMessage({ type: 'KMBKAE_CLEAR_PAGE_CACHE' });
						}
					}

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
				}).catch(function () {
					resolve(null);
				});
			});
		});

		navigator.serviceWorker.addEventListener('controllerchange', function () {
			if (reloading) return;
			if (window.__kmbkaeUserRequestedReload) {
				reloading = true;
				window.location.reload();
			}
		});
	}

	function promptSwReload(worker) {
		showToast((cfg.i18n && cfg.i18n.updateToast) || 'New version available', (cfg.i18n && cfg.i18n.reloadLabel) || 'Refresh', function () {
			window.__kmbkaeUserRequestedReload = true;
			worker.postMessage({ type: 'KMBKAE_SKIP_WAITING' });
			// Fallback reload if controllerchange doesn't fire within 1.5s.
			setTimeout(function () {
				if (!reloading) {
					reloading = true;
					window.location.reload();
				}
			}, 1500);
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

	// 3. Branded Install Banner (Chrome / Edge / Android / iOS)
	function themeClass() {
		if (cfg.promptTheme === 'dark') return ' kmbkae-theme-dark';
		if (cfg.promptTheme === 'light') return ' kmbkae-theme-light';
		return ' kmbkae-theme-auto';
	}

	function renderInstallBanner(mode) {
		if (isStandalone || document.getElementById('kmbkae-install-banner')) return;

		var wrap = document.createElement('div');
		wrap.id = 'kmbkae-install-banner';
		wrap.className = 'kmbkae-banner kmbkae-banner--' + (cfg.promptPosition === 'top' ? 'top' : 'bottom') + themeClass();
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

		if (mode === 'apk' && cfg.apkUrl) {
			var apkLink = document.createElement('a');
			apkLink.href = cfg.apkUrl;
			apkLink.setAttribute('download', cfg.apkFileName || 'app.apk');
			apkLink.className = 'kmbkae-btn-primary';
			apkLink.style.textDecoration = 'none';
			apkLink.textContent = cfg.apkButtonLabel || cfg.promptButton || 'Install APK';
			apkLink.addEventListener('click', function () {
				setDismissed();
				reportInstallOnce('apk');
				setTimeout(function () {
					if (wrap && wrap.parentNode) wrap.remove();
				}, 300);
			});
			actions.appendChild(apkLink);
		} else {
			if (mode === 'native' && isAndroid && cfg.apkUrl && cfg.apkBannerMode === 'both') {
				var apkAlt = document.createElement('a');
				apkAlt.href = cfg.apkUrl;
				apkAlt.setAttribute('download', cfg.apkFileName || 'app.apk');
				apkAlt.className = 'kmbkae-btn-apk-alt';
				apkAlt.textContent = '.APK';
				apkAlt.title = cfg.apkButtonLabel || 'Download Android .apk';
				apkAlt.addEventListener('click', function () {
					setDismissed();
					reportInstallOnce('apk');
					setTimeout(function () {
						if (wrap && wrap.parentNode) wrap.remove();
					}, 300);
				});
				actions.appendChild(apkAlt);
			}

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
			actions.appendChild(installBtn);
		}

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

		actions.appendChild(closeBtn);
		inner.appendChild(actions);
		wrap.appendChild(inner);
		document.body.appendChild(wrap);
		emitEvent('prompt_shown', { mode: mode });
	}

	function reportInstallOnce(mode) {
		if (installReported) return;
		installReported = true;
		emitEvent('installed', { mode: mode });
	}

	function triggerNativeInstall(bannerEl) {
		if (!deferredPrompt) return;
		deferredPrompt.prompt();
		deferredPrompt.userChoice.then(function (choice) {
			if (choice && choice.outcome === 'accepted') {
				reportInstallOnce('native');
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
		backdrop.className = 'kmbkae-ios-backdrop' + themeClass();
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
		if (isAndroid && cfg.apkUrl && cfg.apkBannerMode === 'prefer_apk') {
			return;
		}
		if (cfg.promptEnabled && !isStandalone && !isDismissed()) {
			schedulePrompt(function () {
				renderInstallBanner('native');
			});
		}
	});

	if (isAndroid && cfg.apkUrl && cfg.promptEnabled && !isStandalone && !isDismissed()) {
		if (cfg.apkBannerMode === 'prefer_apk') {
			schedulePrompt(function () {
				renderInstallBanner('apk');
			});
		} else if (cfg.apkBannerMode === 'fallback' || cfg.apkBannerMode === 'both') {
			setTimeout(function () {
				if (!deferredPrompt && !isStandalone && !isDismissed() && !document.getElementById('kmbkae-install-banner')) {
					schedulePrompt(function () {
						renderInstallBanner('apk');
					});
				}
			}, 3200);
		}
	}

	window.addEventListener('appinstalled', function () {
		deferredPrompt = null;
		var b = document.getElementById('kmbkae-install-banner');
		if (b) b.remove();
		reportInstallOnce('browser');
	});

	if (isIos && isSafari && !isStandalone && cfg.promptIosEnabled && !isDismissed()) {
		schedulePrompt(function () {
			renderInstallBanner('ios');
		});
	}

	// 5. Wire up [kmbk_app_engine_install] & [kmbk_app_android_apk] shortcode & Gutenberg block buttons
	function updateShortcodeButtons() {
		var btns = document.querySelectorAll('[data-kmbkae-install-trigger]');
		btns.forEach(function (btn) {
			if (isStandalone) {
				btn.disabled = true;
				btn.textContent = (cfg.i18n && cfg.i18n.alreadyInstalled) || 'App Installed';
			}
		});

		if (isStandalone) {
			var apkEls = document.querySelectorAll('[data-kmbkae-apk-card], [data-kmbkae-apk-download]');
			apkEls.forEach(function (el) {
				el.style.display = 'none';
			});
		}
	}

	document.addEventListener('click', function (e) {
		var apkBtn = e.target && e.target.closest ? e.target.closest('[data-kmbkae-apk-download]') : null;
		if (apkBtn) {
			reportInstallOnce('apk');
			return;
		}
		var trigger = e.target && e.target.closest ? e.target.closest('[data-kmbkae-install-trigger]') : null;
		if (!trigger || isStandalone) return;
		if (isAndroid && cfg.apkUrl && cfg.apkBannerMode === 'prefer_apk') {
			window.location.href = cfg.apkUrl;
			reportInstallOnce('apk');
		} else if (deferredPrompt) {
			triggerNativeInstall(document.getElementById('kmbkae-install-banner'));
		} else if (isIos) {
			openIosSheet();
		} else if (isAndroid && cfg.apkUrl) {
			window.location.href = cfg.apkUrl;
			reportInstallOnce('apk');
		} else {
			showToast('Use your browser menu to install ' + (cfg.appName || 'this app') + '.');
		}
	});

	document.addEventListener('DOMContentLoaded', updateShortcodeButtons);

	window.kmbkAppEngine = {
		isStandalone: isStandalone,
		isIos: isIos,
		isAndroid: isAndroid,
		platform: platform,
		swReady: function () {
			return swRegPromise || Promise.resolve(null);
		},
		showToast: showToast,
		emitEvent: emitEvent,
		getEmittedEvents: function () {
			return eventLog.slice();
		},
		openInstall: function () {
			if (deferredPrompt) {
				triggerNativeInstall(document.getElementById('kmbkae-install-banner'));
			} else if (isIos) {
				openIosSheet();
			}
		}
	};
})();
