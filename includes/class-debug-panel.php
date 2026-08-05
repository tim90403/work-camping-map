<?php
/**
 * Frontend debug panel (enabled with ?wcm_debug=1).
 *
 * @package Work_Camping_Map
 */

namespace Work_Camping_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Debug_Panel
 */
class Debug_Panel {

	/**
	 * Singleton.
	 *
	 * @var Debug_Panel|null
	 */
	private static $instance = null;

	/**
	 * @return Debug_Panel
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		if ( ! self::is_enabled() ) {
			return;
		}

		add_action( 'wp_footer', array( $this, 'render_panel' ), 9999 );
		add_action( 'wp_ajax_wcm_debug_diagnostics', array( $this, 'ajax_diagnostics' ) );
		add_action( 'wp_ajax_nopriv_wcm_debug_diagnostics', array( $this, 'ajax_diagnostics' ) );
	}

	/**
	 * Whether debug mode is on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['wcm_debug'] );
	}

	/**
	 * Lightweight diagnostics only — no extra WP_Query / Geocoding.
	 * Heavy samples are loaded via AJAX after first paint.
	 *
	 * @param bool $with_samples Include sample posts (AJAX only).
	 * @return array
	 */
	public function collect_php_diagnostics( $with_samples = false ) {
		try {
			$settings = Admin_Settings::get_settings();
			$api_key  = isset( $settings['google_maps_api_key'] ) ? (string) $settings['google_maps_api_key'] : '';
			$key_hint = $api_key ? ( substr( $api_key, 0, 8 ) . '…' . substr( $api_key, -4 ) ) : '';

			$data = array(
				'plugin_version'     => WCM_VERSION,
				'plugin_file'        => WCM_FILE,
				'plugin_url'         => WCM_URL,
				'time'               => gmdate( 'c' ),
				'site_url'           => site_url(),
				'request_uri'        => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '',
				'settings'           => array(
					'post_types'     => isset( $settings['post_types'] ) ? array_values( (array) $settings['post_types'] ) : array(),
					'address_field'  => isset( $settings['address_field'] ) ? $settings['address_field'] : '',
					
					'has_api_key'    => (bool) $api_key,
					'api_key_hint'   => $key_hint,
				),
				'dependencies'       => array(
					'elementor'     => did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' ),
					'elementor_pro' => defined( 'ELEMENTOR_PRO_VERSION' ) || class_exists( '\ElementorPro\Plugin' ),
					'scf_get_field' => function_exists( 'get_field' ),
					'acf_class'     => class_exists( 'ACF' ),
				),
				'perf'               => Perf::summary(),
				'scripts'            => array(
					'pluginRegistered' => wp_script_is( 'work-camping-map', 'registered' ),
					'mapsRegistered'   => wp_script_is( 'wcm-google-maps', 'registered' ),
					'pluginEnqueued'   => wp_script_is( 'work-camping-map', 'enqueued' ),
					'mapsEnqueued'     => wp_script_is( 'wcm-google-maps', 'enqueued' ),
				),
				'sample_posts'       => array(),
				'query_found_posts'  => 0,
				'server_geocode_probe' => null,
				'hint'               => 'PHP 耗時看 perf.marks（loop.items_render / map.render_total）。樣本文章改為頁面載入後 AJAX 取得，避免拖慢首次輸出。',
			);

			if ( $with_samples ) {
				$t_query = microtime( true );
				$query   = Locations::query_locations(
					array(
						'posts_per_page' => 10,
					)
				);
				Perf::mark( 'debug.sample_query', $t_query, array( 'posts' => (int) $query->post_count ) );

				$samples = array();
				if ( ! empty( $query->posts ) && is_array( $query->posts ) ) {
					foreach ( $query->posts as $post ) {
						if ( ! $post instanceof \WP_Post ) {
							continue;
						}
						$placement = Locations::get_placement( $post->ID, false );
						$samples[] = array(
							'id'          => (int) $post->ID,
							'title'       => get_the_title( $post->ID ),
							'post_type'   => $post->post_type,
							
							'address'     => $placement ? $placement['address'] : '',
							'cluster_key' => $placement ? $placement['key'] : '',
							'cached_lat'  => $placement ? $placement['lat'] : null,
							'cached_lng'  => $placement ? $placement['lng'] : null,
							'geocode_id'  => $placement ? $placement['geocode_id'] : 0,
						);
					}
				}
				wp_reset_postdata();

				$data['sample_posts']      = $samples;
				$data['query_found_posts'] = (int) $query->post_count;
				$data['perf']              = Perf::summary();

				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$debug_mode = isset( $_REQUEST['wcm_debug'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['wcm_debug'] ) ) : '';
				if ( 'geocode' === $debug_mode && ! empty( $samples[0]['address'] ) ) {
					$t_geo                       = microtime( true );
					$data['server_geocode_probe'] = Geocoder::instance()->geocode_address_detailed( $samples[0]['address'] );
					Perf::mark( 'debug.server_geocode_probe', $t_geo );
					$data['perf'] = Perf::summary();
				}
			}

			return $data;
		} catch ( \Throwable $e ) {
			return array(
				'plugin_version' => WCM_VERSION,
				'error'          => $e->getMessage(),
				'error_file'     => $e->getFile(),
				'error_line'     => $e->getLine(),
				'perf'           => Perf::summary(),
			);
		}
	}

	/**
	 * AJAX: optional sample posts / geocode probe after page load.
	 */
	public function ajax_diagnostics() {
		check_ajax_referer( 'wcm_geocode', 'nonce' );
		wp_send_json_success( $this->collect_php_diagnostics( true ) );
	}

	/**
	 * Render floating debug panel + inline logger (cache-proof).
	 */
	public function render_panel() {
		// Only embed lightweight data so footer never blocks on extra queries.
		$php = $this->collect_php_diagnostics( false );

		$php_json = wp_json_encode( $php );
		if ( false === $php_json ) {
			$php_json = wp_json_encode(
				array(
					'plugin_version' => WCM_VERSION,
					'error'          => 'wp_json_encode failed',
				)
			);
		}
		?>
		<style id="wcm-debug-style">
			#wcm-debug-panel{position:fixed;right:16px;bottom:16px;z-index:2147483646;width:min(520px,calc(100vw - 24px));max-height:min(70vh,640px);display:flex;flex-direction:column;background:#111827;color:#f9fafb;border:2px solid #f59e0b;border-radius:10px;box-shadow:0 12px 40px rgba(0,0,0,.45);font:12px/1.45 ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace}
			#wcm-debug-panel *{box-sizing:border-box}
			#wcm-debug-panel .wcm-debug-hd{display:flex;align-items:center;gap:8px;padding:10px 12px;background:#92400e;color:#fff;font-weight:700;border-radius:8px 8px 0 0}
			#wcm-debug-panel .wcm-debug-hd span{flex:1}
			#wcm-debug-panel .wcm-debug-hd button{appearance:none;border:0;border-radius:6px;padding:4px 8px;font:inherit;cursor:pointer;background:#fde68a;color:#111827}
			#wcm-debug-panel .wcm-debug-meta{padding:8px 12px;background:#1f2937;border-bottom:1px solid #374151;white-space:pre-wrap;word-break:break-word}
			#wcm-debug-panel .wcm-debug-log{flex:1;overflow:auto;padding:8px 12px;margin:0;white-space:pre-wrap;word-break:break-word}
			#wcm-debug-panel .wcm-debug-line{margin:0 0 6px;padding-bottom:6px;border-bottom:1px solid #374151}
			#wcm-debug-panel .wcm-debug-line.err{color:#fca5a5}
			#wcm-debug-panel .wcm-debug-line.warn{color:#fcd34d}
			#wcm-debug-panel .wcm-debug-line.ok{color:#86efac}
			#wcm-debug-panel.wcm-debug-collapsed .wcm-debug-meta,
			#wcm-debug-panel.wcm-debug-collapsed .wcm-debug-log{display:none}
		</style>
		<div id="wcm-debug-panel" data-wcm-debug="1">
			<div class="wcm-debug-hd">
				<span>Work Camping Map 除錯視窗 v<?php echo esc_html( WCM_VERSION ); ?></span>
				<button type="button" id="wcm-debug-copy">複製全部</button>
				<button type="button" id="wcm-debug-toggle">收合</button>
				<button type="button" id="wcm-debug-close">關閉</button>
			</div>
			<div class="wcm-debug-meta" id="wcm-debug-meta">初始化中…</div>
			<pre class="wcm-debug-log" id="wcm-debug-log"></pre>
		</div>
		<script id="wcm-debug-boot">
		(function () {
			var phpData = <?php echo $php_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;
			var lines = [];
			var t0 = (window.performance && performance.now) ? performance.now() : Date.now();
			var panel = document.getElementById('wcm-debug-panel');
			var logEl = document.getElementById('wcm-debug-log');
			var metaEl = document.getElementById('wcm-debug-meta');

			function elapsed() {
				var now = (window.performance && performance.now) ? performance.now() : Date.now();
				return Math.round((now - t0) * 100) / 100;
			}

			function stamp() {
				var abs = new Date().toISOString().split('T')[1].replace('Z', '');
				return abs + ' +' + elapsed() + 'ms';
			}

			function stringify(value) {
				if (typeof value === 'string') return value;
				try { return JSON.stringify(value, null, 2); } catch (e) { return String(value); }
			}

			function render() {
				if (!logEl) return;
				logEl.innerHTML = lines.map(function (row) {
					return '<div class="wcm-debug-line ' + row.level + '">[' + row.time + '][' + row.level.toUpperCase() + '] ' +
						row.text.replace(/</g, '&lt;') + '</div>';
				}).join('');
				logEl.scrollTop = logEl.scrollHeight;
			}

			function push(level, args) {
				var text = Array.prototype.slice.call(args).map(stringify).join(' ');
				lines.push({ time: stamp(), level: level || 'info', text: text, elapsed_ms: elapsed() });
				render();
				if (window.console && console.log) {
					console.log.apply(console, ['[WCM Debug +' + elapsed() + 'ms]'].concat(Array.prototype.slice.call(args)));
				}
			}

			function resourceTimings() {
				if (!window.performance || !performance.getEntriesByType) return [];
				return performance.getEntriesByType('resource').filter(function (r) {
					var n = r.name || '';
					return n.indexOf('wcm-map') !== -1 ||
						n.indexOf('frontend.js') !== -1 ||
						n.indexOf('maps.googleapis.com') !== -1 ||
						n.indexOf('admin-ajax.php') !== -1;
				}).map(function (r) {
					return {
						name: r.name,
						duration_ms: Math.round(r.duration * 100) / 100,
						transferSize: r.transferSize || null,
						initiatorType: r.initiatorType
					};
				});
			}

			function navTiming() {
				if (!window.performance || !performance.timing) return null;
				var t = performance.timing;
				if (!t.navigationStart) return null;
				return {
					dns_ms: t.domainLookupEnd - t.domainLookupStart,
					connect_ms: t.connectEnd - t.connectStart,
					ttfb_ms: t.responseStart - t.requestStart,
					response_ms: t.responseEnd - t.responseStart,
					dom_ms: t.domContentLoadedEventEnd - t.navigationStart,
					load_ms: t.loadEventEnd ? (t.loadEventEnd - t.navigationStart) : null
				};
			}

			function updateMeta(data) {
				if (!metaEl) return;
				try {
					var perf = (data && data.perf) || {};
					var marks = perf.marks || [];
					var perfLines = marks.map(function (m) {
						return m.label + '=' + m.ms + 'ms';
					}).join(' | ');
					var settings = (data && data.settings) || {};
					var scripts = (data && data.scripts) || {};
					var postTypes = Array.isArray(settings.post_types) ? settings.post_types.join(', ') : '';
					metaEl.textContent = [
						'PHP ' + (data.plugin_version || '?') +
							' | request≈' + (perf.request_ms != null ? perf.request_ms : '?') + 'ms' +
							' | peakRAM=' + (perf.memory_peak_mb != null ? perf.memory_peak_mb : '?') + 'MB',
						'API: ' + (settings.has_api_key ? settings.api_key_hint : 'MISSING') +
							' | types: ' + postTypes,
						'Address field: ' + (settings.address_field || ''),
						'Scripts: plugin=' + !!scripts.pluginEnqueued + ', maps=' + !!scripts.mapsEnqueued,
						'PHP marks: ' + (perfLines || '(none)'),
						(data && data.hint) ? data.hint : ''
					].join('\n');
				} catch (err) {
					metaEl.textContent = 'meta update error: ' + String(err);
					push('err', ['meta update failed', String(err)]);
				}
			}

			window.WCMDebug = {
				enabled: true,
				php: phpData,
				lines: lines,
				log: function () { push('info', arguments); },
				ok: function () { push('ok', arguments); },
				warn: function () { push('warn', arguments); },
				error: function () { push('err', arguments); },
				mark: function (label) { push('ok', ['⏱ ' + label, { elapsed_ms: elapsed() }]); },
				dump: function () {
					return {
						php: phpData,
						nav: navTiming(),
						resources: resourceTimings(),
						dom: window.WCMDebug.snapshotDom(),
						js_elapsed_ms: elapsed(),
						logs: lines
					};
				},
				snapshotDom: function () {
					function attrs(sel) {
						return Array.prototype.map.call(document.querySelectorAll(sel), function (el) {
							return {
								tag: el.tagName,
								className: el.className,
								instance: el.getAttribute('data-wcm-instance'),
								version: el.getAttribute('data-wcm-version'),
								popupTemplate: el.getAttribute('data-wcm-popup-template'),
								listTemplate: el.getAttribute('data-wcm-template-id'),
								postId: el.getAttribute('data-wcm-post-id'),
								clusterKey: el.getAttribute('data-wcm-cluster-key'),
								lat: el.getAttribute('data-wcm-lat'),
								lng: el.getAttribute('data-wcm-lng'),
								address: el.getAttribute('data-wcm-address')
							};
						});
					}
					function scripts(sel) {
						return Array.prototype.map.call(document.querySelectorAll(sel), function (el) {
							var text = (el.textContent || '').trim();
							var parsed = null;
							var parseError = null;
							try { parsed = JSON.parse(text); } catch (e) { parseError = String(e); }
							var itemCount = 0;
							if (Array.isArray(parsed)) {
								parsed.forEach(function (c) {
									if (c && c.items && c.items.length) itemCount += c.items.length;
								});
							}
							return {
								instance: el.getAttribute('data-wcm-instance'),
								length: text.length,
								parseError: parseError,
								count: Array.isArray(parsed) ? parsed.length : null,
								itemCount: itemCount || null,
								preview: Array.isArray(parsed) ? parsed.slice(0, 2) : text.slice(0, 200)
							};
						});
					}
					return {
						mapWidgets: attrs('.wcm-map-widget'),
						loopWidgets: attrs('.wcm-map-loop-widget'),
						loopItems: attrs('.wcm-map-loop-item').slice(0, 20),
						loopItemCount: document.querySelectorAll('.wcm-map-loop-item').length,
						loopVisibleCount: document.querySelectorAll('.wcm-map-loop-item:not(.is-out-of-view)').length,
						mapClusterScripts: scripts('script.wcm-map-clusters'),
						mapMarkerScripts: scripts('script.wcm-map-markers'),
						loopMarkerScripts: scripts('script.wcm-loop-markers'),
						hasGoogle: !!(window.google && google.maps),
						hasGeocoder: !!(window.google && google.maps && google.maps.Geocoder),
						wcmMap: window.wcmMap || null,
						scriptTags: Array.prototype.map.call(document.querySelectorAll('script[src*="frontend.js"], script[src*="wcm-map"], script[src*="maps.googleapis.com"]'), function (el) {
							return el.src;
						})
					};
				},
				getText: function () {
					return JSON.stringify(window.WCMDebug.dump(), null, 2);
				}
			};

			updateMeta(phpData);
			window.WCMDebug.log('PHP lightweight diagnostics', {
				version: phpData.plugin_version,
				perf: phpData.perf,
				scripts: phpData.scripts,
				error: phpData.error || null
			});

			if (phpData.perf && phpData.perf.marks && phpData.perf.marks.length) {
				window.WCMDebug.ok('PHP perf marks', phpData.perf.marks);
			} else {
				window.WCMDebug.warn('沒有 PHP perf marks（可能 Widget 未渲染或快取頁面）');
			}

			// Fetch sample posts AFTER first paint (does not block page HTML).
			function fetchSamples() {
				var conf = window.wcmMap || {};
				if (!conf.ajaxUrl || !conf.nonce) {
					window.WCMDebug.warn('無法 AJAX 取樣：缺少 wcmMap');
					return;
				}
				window.WCMDebug.log('AJAX 取得 sample posts…');
				var body = new FormData();
				body.append('action', 'wcm_debug_diagnostics');
				body.append('nonce', conf.nonce);
				body.append('wcm_debug', '1');
				fetch(conf.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
					.then(function (r) { return r.json(); })
					.then(function (resp) {
						if (!resp || !resp.success || !resp.data) {
							window.WCMDebug.error('sample AJAX failed', resp);
							return;
						}
						phpData.sample_posts = resp.data.sample_posts || [];
						phpData.query_found_posts = resp.data.query_found_posts || 0;
						if (resp.data.server_geocode_probe) {
							phpData.server_geocode_probe = resp.data.server_geocode_probe;
						}
						window.WCMDebug.php = phpData;
						window.WCMDebug.ok('sample posts loaded', {
							count: phpData.query_found_posts,
							samples: phpData.sample_posts
						});
					})
					.catch(function (err) {
						window.WCMDebug.error('sample AJAX error', String(err));
					});
			}

			function scanDom(reason) {
				var snap = window.WCMDebug.snapshotDom();
				window.WCMDebug.log('DOM snapshot (' + reason + ')', snap);
				window.WCMDebug.log('Resource timings', resourceTimings());
				var nav = navTiming();
				if (nav) {
					window.WCMDebug.log('Navigation timing', nav);
					if (nav.ttfb_ms != null && nav.ttfb_ms > 2000) {
						window.WCMDebug.warn('TTFB 過高（伺服器產生 HTML 慢）', nav.ttfb_ms + 'ms — 多半是左側 Loop Item 渲染');
					}
				}
				if (!snap.mapWidgets.length) window.WCMDebug.warn('找不到 .wcm-map-widget');
				if (!snap.loopWidgets.length) window.WCMDebug.warn('找不到 .wcm-map-loop-widget');
				if (snap.hasGoogle) window.WCMDebug.ok('google.maps ready');
			}

			function onReady(fn) {
				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', fn);
				} else {
					fn();
				}
			}

			onReady(function () {
				window.WCMDebug.mark('DOMContentLoaded');
				scanDom('domcontentloaded');
				setTimeout(fetchSamples, 50);
				setTimeout(function () { scanDom('t+1s'); }, 1000);
				setTimeout(function () { scanDom('t+3s'); }, 3000);
				setTimeout(function () { scanDom('t+8s'); }, 8000);
			});

			window.addEventListener('load', function () {
				window.WCMDebug.mark('window.load');
				scanDom('window.load');
			});

			window.addEventListener('error', function (event) {
				window.WCMDebug.error('window.error', event.message, event.filename, event.lineno);
			});
			window.addEventListener('unhandledrejection', function (event) {
				window.WCMDebug.error('unhandledrejection', event.reason);
			});

			var copyBtn = document.getElementById('wcm-debug-copy');
			var toggleBtn = document.getElementById('wcm-debug-toggle');
			var closeBtn = document.getElementById('wcm-debug-close');
			if (copyBtn) {
				copyBtn.addEventListener('click', function () {
					var text = window.WCMDebug.getText();
					if (navigator.clipboard && navigator.clipboard.writeText) {
						navigator.clipboard.writeText(text).then(function () {
							copyBtn.textContent = '已複製';
							setTimeout(function () { copyBtn.textContent = '複製全部'; }, 1500);
						}).catch(function () {
							window.prompt('複製以下內容', text);
						});
					} else {
						window.prompt('複製以下內容', text);
					}
				});
			}
			if (toggleBtn) {
				toggleBtn.addEventListener('click', function () {
					panel.classList.toggle('wcm-debug-collapsed');
					toggleBtn.textContent = panel.classList.contains('wcm-debug-collapsed') ? '展開' : '收合';
				});
			}
			if (closeBtn) {
				closeBtn.addEventListener('click', function () {
					panel.style.display = 'none';
				});
			}
		})();
		</script>
		<?php
	}
}
