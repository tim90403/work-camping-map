(function ($) {
	'use strict';

	var instances = {};
	var geocoder = null;
	var geocodeQueue = Promise.resolve();

	function cfg() {
		return window.wcmMap || {};
	}

	function dbg() {
		if (window.WCMDebug && typeof window.WCMDebug.log === 'function') {
			window.WCMDebug.log.apply(window.WCMDebug, arguments);
			return;
		}
		var conf = cfg();
		if (!conf.debug) {
			return;
		}
		var args = Array.prototype.slice.call(arguments);
		args.unshift('[Work Camping Map]');
		if (window.console && console.log) {
			console.log.apply(console, args);
		}
	}

	function dbgWarn() {
		if (window.WCMDebug && typeof window.WCMDebug.warn === 'function') {
			window.WCMDebug.warn.apply(window.WCMDebug, arguments);
			return;
		}
		dbg.apply(null, arguments);
	}

	function dbgOk() {
		if (window.WCMDebug && typeof window.WCMDebug.ok === 'function') {
			window.WCMDebug.ok.apply(window.WCMDebug, arguments);
			return;
		}
		dbg.apply(null, arguments);
	}

	function dbgErr() {
		if (window.WCMDebug && typeof window.WCMDebug.error === 'function') {
			window.WCMDebug.error.apply(window.WCMDebug, arguments);
			return;
		}
		dbg.apply(null, arguments);
	}

	function escapeHtml(text) {
		return $('<div>').text(text == null ? '' : String(text)).html();
	}

	function getInstance(id) {
		if (!instances[id]) {
			instances[id] = {
				id: id,
				map: null,
				markers: {},
				clustersByKey: {},
				postToCluster: {},
				popup: null,
				$loop: null,
				$map: null,
				clusterData: [],
				booting: false,
				fitted: false,
				boundsListener: null,
				mapClickListener: null,
				markerColorFew: '#A280F1',
				markerColorMany: '#6B33EC',
				popupTemplateId: 0,
				loopFocusZoomMode: 'click',
				loopFocusZoomLevel: 14,
				markerDisplayMode: null
			};
			dbg('create instance', id);
		}
		return instances[id];
	}

	function whenGoogleReady(callback) {
		if (window.google && google.maps) {
			dbgOk('google.maps ready immediately');
			callback();
			return;
		}
		dbgWarn('waiting for google.maps...');
		var tries = 0;
		var timer = setInterval(function () {
			tries += 1;
			if (window.google && google.maps) {
				clearInterval(timer);
				dbgOk('google.maps ready after tries=', tries);
				callback();
			} else if (tries > 50) {
				clearInterval(timer);
				dbgErr('google.maps NOT ready after timeout');
			}
		}, 200);
	}

	function parseJsonText(text) {
		try {
			var data = JSON.parse($.trim(text || ''));
			return Array.isArray(data) ? data : [];
		} catch (e) {
			dbgErr('JSON parse failed', String(e), String(text).slice(0, 200));
			return [];
		}
	}

	function hasCoords(item) {
		return item && item.lat != null && item.lng != null &&
			!Number.isNaN(Number(item.lat)) && !Number.isNaN(Number(item.lng));
	}

	function indexClusters(instance, clusters) {
		instance.clustersByKey = {};
		instance.postToCluster = {};
		(clusters || []).forEach(function (cluster) {
			if (!cluster || !cluster.key) {
				return;
			}
			instance.clustersByKey[cluster.key] = cluster;
			(cluster.items || []).forEach(function (item) {
				if (item && item.id) {
					instance.postToCluster[String(item.id)] = cluster.key;
				}
			});
		});
	}

	function markerScale(count) {
		var n = Number(count) || 1;
		if (n >= 100) {
			return 22;
		}
		if (n >= 40) {
			return 18;
		}
		if (n >= 15) {
			return 15;
		}
		if (n >= 5) {
			return 13;
		}
		return 11;
	}

	function markerFill(count, instance) {
		var n = Number(count) || 1;
		if (n >= 10) {
			return (instance && instance.markerColorMany) || '#6B33EC';
		}
		return (instance && instance.markerColorFew) || '#A280F1';
	}

	/** Zoom above this shows listing name labels instead of counts. */
	var NAME_ZOOM_THRESHOLD = 15;

	function escapeXml(text) {
		return String(text == null ? '' : text)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&apos;');
	}

	function clusterDisplayName(cluster) {
		if (cluster && cluster.label) {
			return String(cluster.label);
		}
		if (cluster && cluster.items && cluster.items[0] && cluster.items[0].title) {
			return String(cluster.items[0].title);
		}
		return (cluster && cluster.address) ? String(cluster.address) : '';
	}

	function isNameMarkerMode(instance) {
		if (!instance.map || typeof instance.map.getZoom !== 'function') {
			return false;
		}
		return instance.map.getZoom() > NAME_ZOOM_THRESHOLD;
	}

	/**
	 * Text bubble icon for zoom > 15 (SVG data URI).
	 *
	 * @param {string} text
	 * @param {string} color
	 * @return {object}
	 */
	function nameBubbleIcon(text, color) {
		var label = String(text || '');
		var fontSize = 13;
		var padX = 14;
		var height = 32;
		var approx = 0;
		for (var i = 0; i < label.length; i += 1) {
			approx += label.charCodeAt(i) > 255 ? fontSize : fontSize * 0.62;
		}
		var width = Math.min(280, Math.max(56, Math.ceil(approx) + padX * 2));
		var fill = color || '#0f766e';
		var tip = 7;
		var svgHeight = height + tip;
		var midX = width / 2;
		var svg =
			'<svg xmlns="http://www.w3.org/2000/svg" width="' + width + '" height="' + svgHeight + '">' +
			'<path d="M8 1 H' + (width - 8) + ' A7 7 0 0 1 ' + (width - 1) + ' 8 V' + (height - 8) +
			' A7 7 0 0 1 ' + (width - 8) + ' ' + (height - 1) +
			' H' + (midX + 7) + ' L' + midX + ' ' + (svgHeight - 1) + ' L' + (midX - 7) + ' ' + (height - 1) +
			' H8 A7 7 0 0 1 1 ' + (height - 8) + ' V8 A7 7 0 0 1 8 1 Z" fill="' + fill + '" stroke="#ffffff" stroke-width="1.5"/>' +
			'<text x="' + midX + '" y="' + (height / 2 + 1) + '" text-anchor="middle" dominant-baseline="middle" ' +
			'font-family="-apple-system,BlinkMacSystemFont,Segoe UI,sans-serif" font-size="' + fontSize +
			'" font-weight="700" fill="#ffffff">' + escapeXml(label) + '</text>' +
			'</svg>';

		return {
			url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg),
			scaledSize: new google.maps.Size(width, svgHeight),
			anchor: new google.maps.Point(midX, svgHeight)
		};
	}

	/**
	 * Custom map overlay — shows Loop Item HTML without Google InfoWindow chrome.
	 *
	 * @return {google.maps.OverlayView}
	 */
	function createMapPopup() {
		function WcmMapPopup() {
			google.maps.OverlayView.call(this);
			this.position = null;
			this.contentHtml = '';
			this.containerDiv = null;
			this.onContentReady = null;
		}

		WcmMapPopup.prototype = Object.create(google.maps.OverlayView.prototype);
		WcmMapPopup.prototype.constructor = WcmMapPopup;

		WcmMapPopup.prototype.onAdd = function () {
			var div = document.createElement('div');
			div.className = 'wcm-map-popup';
			div.setAttribute('role', 'dialog');
			div.innerHTML = this.contentHtml || '';
			// Keep map click-to-close from firing when interacting with the popup.
			div.addEventListener('mousedown', function (event) {
				event.stopPropagation();
			});
			div.addEventListener('click', function (event) {
				event.stopPropagation();
			});
			div.addEventListener('dblclick', function (event) {
				event.stopPropagation();
			});
			this.containerDiv = div;

			var panes = this.getPanes();
			if (panes && panes.floatPane) {
				panes.floatPane.appendChild(div);
			}

			if (typeof this.onContentReady === 'function') {
				this.onContentReady(div);
			}
		};

		WcmMapPopup.prototype.draw = function () {
			if (!this.containerDiv || !this.position) {
				return;
			}
			var projection = this.getProjection();
			if (!projection) {
				return;
			}
			var point = projection.fromLatLngToDivPixel(this.position);
			if (!point) {
				return;
			}
			// Anchor bottom-center above the marker tip.
			this.containerDiv.style.left = point.x + 'px';
			this.containerDiv.style.top = (point.y - 12) + 'px';
		};

		WcmMapPopup.prototype.onRemove = function () {
			if (this.containerDiv && this.containerDiv.parentNode) {
				this.containerDiv.parentNode.removeChild(this.containerDiv);
			}
			this.containerDiv = null;
		};

		WcmMapPopup.prototype.setContent = function (html) {
			this.contentHtml = html || '';
			if (this.containerDiv) {
				this.containerDiv.innerHTML = this.contentHtml;
				if (typeof this.onContentReady === 'function') {
					this.onContentReady(this.containerDiv);
				}
			}
		};

		WcmMapPopup.prototype.open = function (map, latLng) {
			this.position = latLng;
			this.setMap(map);
			this.draw();
		};

		WcmMapPopup.prototype.close = function () {
			this.setMap(null);
		};

		WcmMapPopup.prototype.isOpen = function () {
			return !!this.getMap();
		};

		return new WcmMapPopup();
	}

	function buildClusterPopup(cluster, loading) {
		var conf = cfg();
		var loadingText = (conf.i18n && conf.i18n.loading) ? conf.i18n.loading : '載入中…';
		var html = '';

		if (loading) {
			html += '<div class="wcm-popup__loading">' + escapeHtml(loadingText) + '</div>';
			return html;
		}

		(cluster.items || []).forEach(function (item) {
			html += '<div class="wcm-popup__item" data-wcm-post-id="' + escapeHtml(item.id) + '" data-wcm-permalink="' + escapeHtml(item.permalink || '') + '">';
			if (item.html) {
				html += item.html;
			} else {
				html += '<div class="wcm-popup__fallback">';
				html += '<strong>' + escapeHtml(item.title || '') + '</strong>';
				if (item.permalink) {
					html += '<div><a href="' + escapeHtml(item.permalink) + '">查看詳情</a></div>';
				}
				html += '</div>';
			}
			html += '</div>';
		});

		return html;
	}

	function bindPopupInteractions(instance, root) {
		var $root = $(root);
		$root.off('click.wcmPopup')
			.on('click.wcmPopup', '.wcm-popup__item', function (event) {
				var $item = $(this);
				var postId = $item.attr('data-wcm-post-id');
				var permalink = $item.attr('data-wcm-permalink');

				// Allow native link clicks inside Loop Item HTML.
				if ($(event.target).closest('a[href]').length) {
					highlightLoopItem(instance, postId);
					return;
				}

				event.preventDefault();
				highlightLoopItem(instance, postId);
				if (permalink) {
					window.location.href = permalink;
				}
			});
	}

	function hydrateClusterFromDom(instance, cluster) {
		var listTpl = $('.wcm-map-loop-widget[data-wcm-instance="' + instance.id + '"]').attr('data-wcm-template-id') ||
			$('.wcm-map-loop-widget').first().attr('data-wcm-template-id');
		var popupTpl = String(instance.popupTemplateId || '');
		if (popupTpl && listTpl && popupTpl !== String(listTpl)) {
			return false;
		}

		var missing = false;
		(cluster.items || []).forEach(function (item) {
			if (item.html) {
				return;
			}
			var $src = $('.wcm-map-loop-item[data-wcm-post-id="' + item.id + '"]').first();
			if ($src.length) {
				item.html = $src.html();
			} else {
				missing = true;
			}
		});
		return !missing && (cluster.items || []).length > 0;
	}

	function fetchClusterHtml(instance, cluster) {
		var conf = cfg();
		var templateId = instance.popupTemplateId;
		if (!templateId || !conf.ajaxUrl || !conf.nonce) {
			return Promise.resolve(cluster);
		}

		var needIds = (cluster.items || []).filter(function (item) {
			return item && item.id && !item.html;
		}).map(function (item) {
			return item.id;
		});

		if (!needIds.length) {
			return Promise.resolve(cluster);
		}

		return $.post(conf.ajaxUrl, {
			action: 'wcm_render_popup_items',
			nonce: conf.nonce,
			template_id: templateId,
			post_ids: needIds
		}).then(function (resp) {
			if (!resp || !resp.success || !resp.data || !resp.data.items) {
				dbgWarn('popup html ajax failed', resp);
				return cluster;
			}
			var map = {};
			resp.data.items.forEach(function (row) {
				if (row && row.id) {
					map[String(row.id)] = row.html || '';
				}
			});
			(cluster.items || []).forEach(function (item) {
				if (map[String(item.id)]) {
					item.html = map[String(item.id)];
				}
			});
			cluster.htmlLoaded = true;
			return cluster;
		}, function (xhr) {
			dbgErr('popup html ajax http fail', xhr && xhr.status);
			return cluster;
		});
	}

	function openClusterPopup(instance, clusterKey) {
		var cluster = instance.clustersByKey[clusterKey];
		var marker = instance.markers[clusterKey];
		if (!cluster || !marker || !instance.map || !instance.popup) {
			dbgWarn('openClusterPopup miss', clusterKey);
			return;
		}

		var position = marker.getPosition();

		if (cluster.htmlLoaded || hydrateClusterFromDom(instance, cluster)) {
			cluster.htmlLoaded = true;
			instance.popup.setContent(buildClusterPopup(cluster, false));
			instance.popup.open(instance.map, position);
			dbg('openClusterPopup ready', clusterKey, cluster.count);
			return;
		}

		instance.popup.setContent(buildClusterPopup(cluster, true));
		instance.popup.open(instance.map, position);
		dbg('openClusterPopup loading', clusterKey);

		fetchClusterHtml(instance, cluster).then(function (resolved) {
			if (!resolved || instance.clustersByKey[clusterKey] !== cluster) {
				return;
			}
			instance.popup.setContent(buildClusterPopup(resolved, false));
			if (!instance.popup.isOpen()) {
				instance.popup.open(instance.map, position);
			} else {
				instance.popup.draw();
			}
			dbgOk('openClusterPopup hydrated', clusterKey);
		});
	}

	function highlightLoopItem(instance, postId) {
		var $items = $('.wcm-map-loop-item');
		$items.removeClass('is-active');
		var $target = $items.filter('[data-wcm-post-id="' + postId + '"]');
		if (!$target.length) {
			dbgWarn('highlight miss post', postId);
			return;
		}
		$target.addClass('is-active');
		var el = $target.get(0);
		if (el && typeof el.scrollIntoView === 'function') {
			el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
		}
	}

	function focusCluster(instance, clusterKey, options) {
		options = options || {};
		var marker = instance.markers[clusterKey];
		if (!marker || !instance.map) {
			dbgWarn('focusCluster miss', clusterKey);
			return;
		}
		instance.map.panTo(marker.getPosition());

		var zoomLevel = typeof options.zoom === 'number' ? options.zoom : 0;
		if (zoomLevel > 0) {
			instance.map.setZoom(zoomLevel);
		}

		if (options.openPopup !== false) {
			openClusterPopup(instance, clusterKey);
		}
		dbg('focusCluster', clusterKey, 'zoom', zoomLevel || 'none');
	}

	function getLoopFocusZoom(instance, source) {
		var mode = instance.loopFocusZoomMode || 'click';
		var level = instance.loopFocusZoomLevel || 14;
		var shouldZoom = false;

		if (mode === 'both') {
			shouldZoom = true;
		} else if (mode === 'hover' && source === 'hover') {
			shouldZoom = true;
		} else if (mode === 'click' && (source === 'click' || source === 'link')) {
			shouldZoom = true;
		}

		return shouldZoom ? level : 0;
	}

	function focusPostCluster(instance, postId, source) {
		var key = instance.postToCluster[String(postId)];
		if (!key) {
			dbgWarn('focusPostCluster no key', postId);
			return;
		}
		focusCluster(instance, key, {
			zoom: getLoopFocusZoom(instance, source),
			openPopup: true
		});
	}

	function saveCoordinates(item) {
		var conf = cfg();
		var postId = item && (item.geocode_id || item.id);
		if (!conf.ajaxUrl || !conf.nonce || !postId) {
			dbgWarn('skip saveCoordinates', { hasAjax: !!conf.ajaxUrl, hasNonce: !!conf.nonce, id: postId });
			return;
		}
		dbg('saveCoordinates request', postId, item.lat, item.lng);
		$.post(conf.ajaxUrl, {
			action: 'wcm_save_coordinates',
			nonce: conf.nonce,
			post_id: postId,
			lat: item.lat,
			lng: item.lng
		}).done(function (resp) {
			dbgOk('saveCoordinates ok', postId, resp);
		}).fail(function (xhr) {
			dbgErr('saveCoordinates fail', postId, xhr && xhr.status, xhr && xhr.responseText);
		});
	}

	function geocodeItemQueued(item) {
		if (hasCoords(item)) {
			item.lat = Number(item.lat);
			item.lng = Number(item.lng);
			dbg('geocode skip, has coords', item.key || item.id, item.lat, item.lng);
			return Promise.resolve(item);
		}
		if (!item.address) {
			dbgWarn('geocode skip, empty address', item.key || item.id);
			return Promise.resolve(null);
		}

		geocodeQueue = geocodeQueue.then(function () {
			return geocodeViaBrowser(item).then(function (resolved) {
				if (resolved) {
					return resolved;
				}
				dbgWarn('browser geocode failed, trying server fallback', item.key || item.id);
				return geocodeViaServer(item);
			});
		});

		return geocodeQueue;
	}

	function geocodeViaBrowser(item) {
		if (!window.google || !google.maps || !google.maps.Geocoder) {
			dbgErr('Geocoder unavailable in browser');
			return Promise.resolve(null);
		}
		if (!geocoder) {
			geocoder = new google.maps.Geocoder();
			dbg('created Geocoder');
		}

		var queries = [item.address, item.address + ', 台灣', item.address + ', Taiwan'];

		return new Promise(function (resolve) {
			var attempt = 0;

			function tryNext() {
				if (attempt >= queries.length) {
					dbgErr('browser geocode failed all queries', item.key || item.id, item.address);
					resolve(null);
					return;
				}
				var address = queries[attempt];
				attempt += 1;
				dbg('browser geocode try', item.key || item.id, attempt, address);
				geocoder.geocode({ address: address, region: 'HK' }, function (results, status) {
					dbg('browser geocode status', item.key || item.id, status, address);
					if (status === 'OK' && results && results[0] && results[0].geometry) {
						item.lat = results[0].geometry.location.lat();
						item.lng = results[0].geometry.location.lng();
						dbgOk('browser geocode ok', item.key || item.id, item.lat, item.lng);
						saveCoordinates(item);
						resolve(item);
						return;
					}
					if (status === 'REQUEST_DENIED') {
						dbgErr('browser REQUEST_DENIED — Geocoding API/Billing 可能未正確啟用', item.key || item.id);
						resolve(null);
						return;
					}
					if (status === 'OVER_QUERY_LIMIT') {
						dbgWarn('OVER_QUERY_LIMIT, retry');
						setTimeout(tryNext, 1000);
						return;
					}
					setTimeout(tryNext, 120);
				});
			}

			tryNext();
		});
	}

	function geocodeViaServer(item) {
		var conf = cfg();
		if (!conf.ajaxUrl || !conf.nonce) {
			dbgErr('server geocode unavailable: missing ajax config');
			return Promise.resolve(null);
		}

		var postId = item.geocode_id || item.id || 0;
		dbg('server geocode request', postId, item.address);
		return $.post(conf.ajaxUrl, {
			action: 'wcm_geocode_address',
			nonce: conf.nonce,
			post_id: postId,
			address: item.address
		}).then(function (resp) {
			if (resp && resp.success && resp.data && resp.data.lat != null && resp.data.lng != null) {
				item.lat = Number(resp.data.lat);
				item.lng = Number(resp.data.lng);
				dbgOk('server geocode ok', postId, item.lat, item.lng, resp.data);
				return item;
			}
			dbgErr('server geocode denied/failed', postId, resp);
			return null;
		}, function (xhr) {
			var payload = null;
			try {
				payload = JSON.parse(xhr.responseText);
			} catch (e) {
				payload = xhr.responseText;
			}
			dbgErr('server geocode HTTP fail', postId, xhr.status, payload);
			return null;
		});
	}

	function syncLoopItemCoords(cluster) {
		(cluster.items || []).forEach(function (item) {
			if (!item || !item.id) {
				return;
			}
			$('.wcm-map-loop-item[data-wcm-post-id="' + item.id + '"]')
				.attr('data-wcm-lat', String(cluster.lat))
				.attr('data-wcm-lng', String(cluster.lng))
				.attr('data-wcm-cluster-key', cluster.key)
				.attr('data-wcm-address', cluster.address || '');
		});
	}

	function placeClusterMarker(instance, cluster) {
		if (!hasCoords(cluster) || !instance.map) {
			dbgWarn('placeClusterMarker skipped', cluster && cluster.key);
			return;
		}
		var position = { lat: Number(cluster.lat), lng: Number(cluster.lng) };
		var count = cluster.count || (cluster.items ? cluster.items.length : 1);
		var existing = instance.markers[cluster.key];
		var color = markerFill(count, instance);
		var nameMode = isNameMarkerMode(instance);
		var displayName = clusterDisplayName(cluster);
		var icon;
		var label;

		if (nameMode) {
			icon = nameBubbleIcon(displayName, color);
			label = null;
		} else {
			var scale = markerScale(count);
			icon = {
				path: google.maps.SymbolPath.CIRCLE,
				scale: scale,
				fillColor: color,
				fillOpacity: 1,
				strokeWeight: 2,
				strokeColor: '#ffffff'
			};
			label = {
				text: String(count),
				color: '#ffffff',
				fontSize: count >= 100 ? '12px' : '13px',
				fontWeight: '700'
			};
		}

		var title = displayName
			? displayName + ' (' + count + ')'
			: ((cluster.address || '') + ' (' + count + ')');

		if (existing) {
			existing.setPosition(position);
			existing.setIcon(icon);
			existing.setLabel(label);
			existing.setTitle(title);
			dbg('placeClusterMarker update', cluster.key, nameMode ? 'name' : 'count', position, count);
		} else {
			var marker = new google.maps.Marker({
				map: instance.map,
				position: position,
				icon: icon,
				label: label,
				title: title
			});
			marker.addListener('click', function () {
				openClusterPopup(instance, cluster.key);
			});
			instance.markers[cluster.key] = marker;
			dbgOk('placeClusterMarker new', cluster.key, nameMode ? 'name' : 'count', position, count);
		}

		instance.clustersByKey[cluster.key] = cluster;
		syncLoopItemCoords(cluster);
	}

	function refreshMarkersForZoom(instance) {
		if (!instance.map) {
			return;
		}
		var mode = isNameMarkerMode(instance) ? 'name' : 'count';
		if (instance.markerDisplayMode === mode) {
			return;
		}
		instance.markerDisplayMode = mode;
		dbg('marker display mode', mode, 'zoom', instance.map.getZoom());
		Object.keys(instance.clustersByKey).forEach(function (key) {
			placeClusterMarker(instance, instance.clustersByKey[key]);
		});
	}

	function fitToMarkers(instance, zoom, fit) {
		var keys = Object.keys(instance.markers);
		dbg('fitToMarkers', { count: keys.length, fit: fit, zoom: zoom });
		if (!keys.length || !fit || !instance.map) {
			return;
		}
		var bounds = new google.maps.LatLngBounds();
		keys.forEach(function (key) {
			bounds.extend(instance.markers[key].getPosition());
		});
		instance.map.fitBounds(bounds);
		if (keys.length === 1) {
			instance.map.setZoom(zoom);
		}
		instance.fitted = true;
	}

	function filterLoopByBounds(instance) {
		if (!instance.map) {
			return;
		}
		var bounds = instance.map.getBounds();
		if (!bounds) {
			return;
		}

		var $loops = instance.$loop && instance.$loop.length
			? instance.$loop
			: $('.wcm-map-loop-widget[data-wcm-instance="' + instance.id + '"]');

		if (!$loops.length) {
			$loops = $('.wcm-map-loop-widget');
		}

		$loops.each(function () {
			var $loop = $(this);
			var $items = $loop.find('.wcm-map-loop-item');
			var visible = 0;

			$items.each(function () {
				var $item = $(this);
				var lat = parseFloat($item.attr('data-wcm-lat'));
				var lng = parseFloat($item.attr('data-wcm-lng'));
				var inView = !Number.isNaN(lat) && !Number.isNaN(lng) &&
					bounds.contains(new google.maps.LatLng(lat, lng));

				if (inView) {
					$item.removeClass('is-out-of-view').removeAttr('hidden');
					visible += 1;
				} else {
					$item.addClass('is-out-of-view').attr('hidden', 'hidden');
				}
			});

			var $empty = $loop.find('.wcm-map-loop-empty');
			if ($empty.length) {
				if (visible === 0 && $items.length) {
					$empty.removeClass('is-hidden').prop('hidden', false);
				} else {
					$empty.addClass('is-hidden').prop('hidden', true);
				}
			}
		});
	}

	function bindMapEvents(instance) {
		if (!instance.map || instance.boundsListener) {
			return;
		}
		instance.boundsListener = instance.map.addListener('idle', function () {
			filterLoopByBounds(instance);
			refreshMarkersForZoom(instance);
		});

		if (!instance.mapClickListener) {
			instance.mapClickListener = instance.map.addListener('click', function () {
				if (instance.popup && instance.popup.isOpen()) {
					instance.popup.close();
				}
			});
		}
	}

	function getFirstMapInstance() {
		var key = Object.keys(instances).find(function (id) {
			return instances[id].$map && instances[id].$map.length;
		});
		return key ? instances[key] : null;
	}

	function initMap(instance) {
		if (!instance.$map || !instance.$map.length) {
			dbgWarn('initMap abort: no $map', instance.id);
			return;
		}
		if (instance.map && instance.fitted && Object.keys(instance.markers).length) {
			dbg('initMap skip: already fitted', instance.id);
			filterLoopByBounds(instance);
			return;
		}
		if (instance.booting) {
			dbgWarn('initMap abort: already booting', instance.id);
			return;
		}
		var $canvas = instance.$map.find('.wcm-map-canvas');
		if (!$canvas.length) {
			dbgErr('initMap abort: no canvas', instance.id);
			return;
		}

		instance.booting = true;
		instance.markerColorFew = instance.$map.attr('data-wcm-marker-color-few') || '#A280F1';
		instance.markerColorMany = instance.$map.attr('data-wcm-marker-color-many') || '#6B33EC';
		instance.popupTemplateId = parseInt(instance.$map.attr('data-wcm-popup-template'), 10) || 0;
		instance.loopFocusZoomMode = instance.$map.attr('data-wcm-loop-zoom-mode') || 'click';
		instance.loopFocusZoomLevel = parseInt(instance.$map.attr('data-wcm-loop-zoom-level'), 10) || 14;
		dbg('initMap start', instance.id, 'popupTemplate', instance.popupTemplateId);

		whenGoogleReady(function () {
			var zoom = parseInt(instance.$map.attr('data-wcm-zoom'), 10) || 12;
			var fit = instance.$map.attr('data-wcm-fit') !== '0';
			var clusters = parseJsonText(instance.$map.find('script.wcm-map-clusters').first().text());

			// Backward compat: old wcm-map-markers script.
			if (!clusters.length) {
				var legacy = parseJsonText(instance.$map.find('script.wcm-map-markers').first().text());
				clusters = legacy.map(function (item) {
					return {
						key: 'post:' + item.id,
						
						geocode_id: item.id,
						address: item.address,
						label: item.title || item.address || '',
						lat: item.lat,
						lng: item.lng,
						count: 1,
						items: [item]
					};
				});
			}

			dbg('clusters from map script', clusters.length);
			instance.clusterData = clusters;
			indexClusters(instance, clusters);

			if (!instance.popup) {
				instance.popup = createMapPopup();
				instance.popup.onContentReady = function (root) {
					bindPopupInteractions(instance, root);
				};
			}

			if (!instance.map) {
				var mapOptions = {
					center: { lat: 23.6978, lng: 120.9605 },
					zoom: zoom,
					gestureHandling: 'greedy',
					mapTypeControl: false,
					streetViewControl: false,
					fullscreenControl: true
				};
				var styles = parseJsonText(instance.$map.find('script.wcm-map-styles').first().text());
				if (styles.length) {
					mapOptions.styles = styles;
					dbg('apply map styles', styles.length);
				}
				instance.map = new google.maps.Map($canvas.get(0), mapOptions);
				dbgOk('google.maps.Map created', instance.id);
			} else {
				instance.map.setOptions({ gestureHandling: 'greedy' });
				var refreshStyles = parseJsonText(instance.$map.find('script.wcm-map-styles').first().text());
				if (refreshStyles.length) {
					instance.map.setOptions({ styles: refreshStyles });
					dbg('refresh map styles', refreshStyles.length);
				}
			}

			bindMapEvents(instance);

			if (!clusters.length) {
				dbgErr('no clusters to place', instance.id);
				instance.booting = false;
				return;
			}

			var pending = clusters.map(function (cluster) {
				return geocodeItemQueued(cluster).then(function (resolved) {
					if (!resolved) {
						dbgWarn('cluster unresolved', cluster && cluster.key, cluster && cluster.address);
						return;
					}
					placeClusterMarker(instance, resolved);
				});
			});

			Promise.all(pending).then(function () {
				fitToMarkers(instance, zoom, fit);
				filterLoopByBounds(instance);
				refreshMarkersForZoom(instance);
				instance.booting = false;
				dbgOk('initMap complete', instance.id, 'placed', Object.keys(instance.markers).length);
			}).catch(function (err) {
				instance.booting = false;
				dbgErr('initMap promise failed', instance.id, err);
			});
		});
	}

	function activateLoopItem(instance, postId, source) {
		if (!postId) {
			return;
		}
		dbg('loop item ' + (source || 'activate'), postId);
		highlightLoopItem(instance, postId);

		var target = instance.map ? instance : getFirstMapInstance();
		if (target) {
			focusPostCluster(target, postId, source || 'click');
		} else {
			dbgWarn('no map instance for focus');
		}
	}

	function bindLoop(instance) {
		var $loops = $('.wcm-map-loop-widget');
		var hoverTimer = null;
		dbg('bindLoop', instance.id, 'loops', $loops.length);
		$loops.off('click.sms keydown.sms mouseenter.sms mouseleave.sms');
		$loops.on('click.sms', '.wcm-map-loop-item', function (event) {
			// Let internal links work without blocking navigation after highlight+focus.
			if ($(event.target).closest('a[href]').length) {
				activateLoopItem(instance, $(this).attr('data-wcm-post-id'), 'link');
				return;
			}
			activateLoopItem(instance, $(this).attr('data-wcm-post-id'), 'click');
		});
		$loops.on('mouseenter.sms', '.wcm-map-loop-item', function () {
			var postId = $(this).attr('data-wcm-post-id');
			if (hoverTimer) {
				clearTimeout(hoverTimer);
			}
			hoverTimer = setTimeout(function () {
				activateLoopItem(instance, postId, 'hover');
			}, 80);
		});
		$loops.on('mouseleave.sms', '.wcm-map-loop-item', function () {
			if (hoverTimer) {
				clearTimeout(hoverTimer);
				hoverTimer = null;
			}
		});
		$loops.on('keydown.sms', '.wcm-map-loop-item', function (event) {
			if (event.key === 'Enter' || event.key === ' ') {
				event.preventDefault();
				$(this).trigger('click');
			}
		});
	}

	function bootScope($scope) {
		dbg('bootScope', $scope && $scope.length);
		var $map = $scope.find('.wcm-map-widget').addBack('.wcm-map-widget');
		var $loop = $scope.find('.wcm-map-loop-widget').addBack('.wcm-map-loop-widget');
		dbg('bootScope found', { maps: $map.length, loops: $loop.length, cfg: cfg() });

		$map.each(function () {
			var $el = $(this);
			var id = $el.attr('data-wcm-instance') || 'default';
			var instance = getInstance(id);
			instance.$map = $el;
			dbg('bind map widget', id, 'version', $el.attr('data-wcm-version'));
			initMap(instance);
			bindLoop(instance);
		});

		$loop.each(function () {
			var $el = $(this);
			var id = $el.attr('data-wcm-instance') || 'default';
			var instance = getInstance(id);
			instance.$loop = $el;
			dbg('bind loop widget', id, 'version', $el.attr('data-wcm-version'), 'items', $el.find('.wcm-map-loop-item').length);
			bindLoop(instance);

			var mapInstance = (instance.$map && instance.$map.length) ? instance : getFirstMapInstance();
			if (mapInstance) {
				initMap(mapInstance);
			} else {
				dbgWarn('loop ready but no map instance yet', id);
			}
		});
	}

	dbg('frontend.js loaded', cfg());

	$(function () {
		dbg('jquery ready');
		bootScope($(document));
	});

	$(window).on('elementor/frontend/init', function () {
		dbg('elementor/frontend/init');
		if (!window.elementorFrontend || !elementorFrontend.hooks) {
			dbgWarn('elementorFrontend.hooks missing');
			return;
		}
		elementorFrontend.hooks.addAction('frontend/element_ready/wcm-map.default', function ($scope) {
			dbg('element_ready wcm-map');
			bootScope($scope);
		});
		elementorFrontend.hooks.addAction('frontend/element_ready/wcm-map-loop.default', function ($scope) {
			dbg('element_ready wcm-map-loop');
			bootScope($scope);
		});
	});
})(jQuery);
