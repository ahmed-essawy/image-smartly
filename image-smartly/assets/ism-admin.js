/**
 * Image Smartly — Classic Editor & Admin JS
 *
 * Handles featured image panel (external URL, self-host, paste, drag-and-drop),
 * content images toolbar, media library replace/filter, and settings page.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

(function () {
	'use strict';

	/**
	 * Escape HTML to prevent XSS when inserting dynamic text.
	 *
	 * @param {string} str Raw string.
	 * @return {string} Escaped string.
	 */
	function esc(str) {
		var div = document.createElement('div');
		div.appendChild(document.createTextNode(str));
		return div.innerHTML;
	}

	/**
	 * Send an AJAX POST request.
	 *
	 * @param {string}   action   The AJAX action name.
	 * @param {Object}   data     Additional data.
	 * @param {Function} callback Success callback (data).
	 * @param {Function} onError  Error callback (message).
	 * @param {Object}   config   The localized config object.
	 */
	function ajaxPost(action, data, callback, onError, config) {
		var formData = new FormData();
		formData.append('action', action);
		formData.append('nonce', config.nonce);

		var key;
		for (key in data) {
			if (data.hasOwnProperty(key)) {
				formData.append(key, data[key]);
			}
		}

		var xhr = new XMLHttpRequest();
		xhr.open('POST', config.ajax_url, true);
		xhr.onreadystatechange = function () {
			if (4 !== xhr.readyState) {
				return;
			}

			var response;
			try {
				response = JSON.parse(xhr.responseText);
			} catch (e) {
				if (onError) {
					onError('Invalid server response.');
				}
				return;
			}

			if (response.success) {
				callback(response.data);
			} else {
				var msg = response.data && response.data.message ? response.data.message : 'Unknown error.';
				if (onError) {
					onError(msg);
				}
			}
		};
		xhr.send(formData);
	}

	/* ==============================================
	 * FEATURED IMAGE PANEL (Classic Editor)
	 * ============================================== */

	function initFeaturedImagePanel() {
		var config = window.ismClassic;
		if (!config) {
			return;
		}

		// Self-Host Featured button.
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.ism-self-host-featured-btn');
			if (!btn) {
				return;
			}

			e.preventDefault();
			var postId = btn.getAttribute('data-post-id');
			var status = btn.closest('.ism-featured-panel').querySelector('.ism-featured-status');

			btn.disabled = true;
			if (status) {
				status.textContent = config.strings.uploading;
			}

			ajaxPost('ism_self_host_featured', { post_id: postId }, function (data) {
				if (status) {
					status.textContent = config.strings.success + ' ' + data.message;
					status.className = 'ism-featured-status ism-status-success';
				}
				// Reload to update the featured image display.
				window.location.reload();
			}, function (msg) {
				btn.disabled = false;
				if (status) {
					status.textContent = config.strings.error + ': ' + msg;
					status.className = 'ism-featured-status ism-status-error';
				}
			}, config);
		});

		// Set External URL button.
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.ism-set-external-btn');
			if (!btn) {
				return;
			}

			e.preventDefault();
			var postId = btn.getAttribute('data-post-id');
			var input = document.getElementById('ism-external-url-input');
			var url = input ? input.value.trim() : '';
			var status = btn.closest('.ism-featured-panel').querySelector('.ism-featured-status');

			if (!url) {
				if (status) {
					status.textContent = config.strings.enterUrl;
				}
				return;
			}

			ajaxPost('ism_set_external_url', { post_id: postId, url: url }, function () {
				window.location.reload();
			}, function (msg) {
				if (status) {
					status.textContent = config.strings.error + ': ' + msg;
					status.className = 'ism-featured-status ism-status-error';
				}
			}, config);
		});

		// Replace Featured button.
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.ism-replace-featured-btn');
			if (!btn) {
				return;
			}

			e.preventDefault();
			var url = window.prompt(config.strings.enterUrl);
			if (!url) {
				return;
			}

			var postId = btn.getAttribute('data-post-id');

			ajaxPost('ism_set_external_url', { post_id: postId, url: url }, function () {
				window.location.reload();
			}, function (msg) {
				window.alert(msg);
			}, config);
		});

		// Paste zone — clipboard paste.
		var pasteZone = document.getElementById('ism-paste-zone');
		if (pasteZone) {
			pasteZone.addEventListener('paste', function (e) {
				var items = e.clipboardData && e.clipboardData.items;
				if (!items) {
					return;
				}

				var i, item;
				for (i = 0; i < items.length; i++) {
					item = items[i];
					if (0 === item.type.indexOf('image/')) {
						e.preventDefault();
						handleClipboardImage(item, config);
						return;
					}
				}
			});

			// Drag and drop URL.
			pasteZone.addEventListener('dragover', function (e) {
				e.preventDefault();
				pasteZone.classList.add('ism-drag-over');
			});

			pasteZone.addEventListener('dragleave', function () {
				pasteZone.classList.remove('ism-drag-over');
			});

			pasteZone.addEventListener('drop', function (e) {
				e.preventDefault();
				pasteZone.classList.remove('ism-drag-over');

				var url = e.dataTransfer.getData('text/plain') || e.dataTransfer.getData('text/uri-list');
				if (url && (0 === url.indexOf('http://') || 0 === url.indexOf('https://'))) {
					var input = document.getElementById('ism-external-url-input');
					if (input) {
						input.value = url;
					}
					// Auto-set the external URL.
					var postId = pasteZone.closest('.ism-featured-panel').getAttribute('data-post-id');
					ajaxPost('ism_set_external_url', { post_id: postId, url: url }, function () {
						window.location.reload();
					}, function (msg) {
						window.alert(msg);
					}, config);
				}
			});
		}
	}

	/**
	 * Handle a clipboard image paste event.
	 *
	 * @param {DataTransferItem} item   The clipboard item.
	 * @param {Object}           config Localized config.
	 */
	function handleClipboardImage(item, config) {
		var blob = item.getAsFile();
		if (!blob) {
			return;
		}

		var reader = new FileReader();
		reader.onload = function (e) {
			var base64 = e.target.result.split(',')[1];
			var mime = item.type;
			var postId = config.post_id || 0;
			var status = document.querySelector('.ism-featured-status');

			if (status) {
				status.textContent = config.strings.uploading;
			}

			ajaxPost('ism_upload_clipboard', {
				data: base64,
				mime: mime,
				post_id: postId,
				index: 0,
				set_featured: 1
			}, function () {
				window.location.reload();
			}, function (msg) {
				if (status) {
					status.textContent = config.strings.error + ': ' + msg;
					status.className = 'ism-featured-status ism-status-error';
				}
			}, config);
		};
		reader.readAsDataURL(blob);
	}

	/* ==============================================
	 * CONTENT IMAGES TOOLBAR (Classic Editor)
	 * ============================================== */

	function initContentToolbar() {
		var config = window.ismClassic;
		if (!config) {
			return;
		}

		// Self-Host Content Images button.
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.ism-self-host-content-btn');
			if (!btn) {
				return;
			}

			e.preventDefault();
			var postId = btn.getAttribute('data-post-id');
			var status = btn.closest('.ism-content-toolbar').querySelector('.ism-toolbar-status');

			btn.disabled = true;
			if (status) {
				status.textContent = config.strings.uploading;
			}

			ajaxPost('ism_self_host_content', { post_id: postId }, function (data) {
				if (status) {
					status.textContent = data.message;
					status.className = 'ism-toolbar-status ism-status-success';
				}
				btn.disabled = false;
				// Reload to show updated content.
				window.location.reload();
			}, function (msg) {
				btn.disabled = false;
				if (status) {
					status.textContent = config.strings.error + ': ' + msg;
					status.className = 'ism-toolbar-status ism-status-error';
				}
			}, config);
		});

		// Dry Run / Scan Only button.
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.ism-dry-run-btn');
			if (!btn) {
				return;
			}

			e.preventDefault();
			var postId = btn.getAttribute('data-post-id');
			var status = btn.closest('.ism-content-toolbar').querySelector('.ism-toolbar-status');

			ajaxPost('ism_dry_run', { post_id: postId }, function (data) {
				if (data.count === 0) {
					if (status) {
						status.textContent = config.strings.noExternal;
					}
					return;
				}

				var msg = data.count + ' ' + config.strings.externalFound + ':\n';
				var i;
				for (i = 0; i < data.preview.length; i++) {
					msg += '\n' + data.preview[i].url + ' → ' + data.preview[i].would_save_as;
				}
				window.alert(msg);
			}, function (msg) {
				if (status) {
					status.textContent = config.strings.error + ': ' + msg;
				}
			}, config);
		});

		// Self-Host All link in admin notice.
		document.addEventListener('click', function (e) {
			var link = e.target.closest('.ism-self-host-all');
			if (!link) {
				return;
			}

			e.preventDefault();
			var postId = link.getAttribute('data-post-id');

			ajaxPost('ism_self_host_content', { post_id: postId }, function () {
				window.location.reload();
			}, function (msg) {
				window.alert(msg);
			}, config);
		});
	}

	/* ==============================================
	 * MEDIA LIBRARY ENHANCEMENTS
	 * ============================================== */

	function initMediaLibrary() {
		var config = window.ismMediaLib;
		if (!config) {
			return;
		}

		// Replace button in attachment details.
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.ism-replace-btn');
			if (!btn) {
				return;
			}

			e.preventDefault();
			var attachmentId = btn.getAttribute('data-attachment-id');
			var input = document.getElementById('ism-replace-url-' + attachmentId);
			var status = document.getElementById('ism-replace-status-' + attachmentId);
			var url = input ? input.value.trim() : '';

			if (!url) {
				return;
			}

			btn.disabled = true;
			if (status) {
				status.textContent = config.strings.replacing;
			}

			ajaxPost('ism_replace_media', { attachment_id: attachmentId, url: url }, function (data) {
				if (status) {
					status.textContent = config.strings.replaced;
					status.className = 'ism-replace-status ism-status-success';
				}
				btn.disabled = false;
			}, function (msg) {
				if (status) {
					status.textContent = config.strings.error + ': ' + msg;
					status.className = 'ism-replace-status ism-status-error';
				}
				btn.disabled = false;
			}, config);
		});

		// Merge duplicate images — see initMergeHandler() below.
	}

	/* ==============================================
	 * MERGE DUPLICATE HANDLER (shared: media library + settings page)
	 * ============================================== */

	function initMergeHandler() {
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.ism-merge-btn');
			if (!btn) {
				return;
			}

			e.preventDefault();
			var keepId = btn.getAttribute('data-keep-id');
			var deleteId = btn.getAttribute('data-delete-id');
			var item = btn.closest('.ism-duplicate-item');
			var status = item ? item.querySelector('.ism-merge-status') : null;
			var activeConfig = window.ismMediaLib || window.ismAdmin;

			if (!activeConfig) {
				return;
			}

			if (!window.confirm(activeConfig.strings.confirm_merge || 'Merge and delete this duplicate? This cannot be undone.')) {
				return;
			}

			btn.disabled = true;
			if (status) {
				status.textContent = activeConfig.strings.merging || 'Merging...';
				status.className = status.className.replace(/ism-status-\w+/g, '');
			}

			ajaxPost('ism_merge_duplicates', { keep_id: keepId, delete_id: deleteId }, function (data) {
				if (status) {
					status.textContent = data.message || (activeConfig.strings.merged || 'Merged!');
					status.className += ' ism-status-success';
				}
				btn.style.display = 'none';
				if (item) {
					item.style.opacity = '0.5';
				}
			}, function (msg) {
				if (status) {
					status.textContent = activeConfig.strings.error + ': ' + msg;
					status.className += ' ism-status-error';
				}
				btn.disabled = false;
			}, activeConfig);
		});
	}

	/* ==============================================
	 * SETTINGS PAGE — Bulk
	 * ============================================== */

	function initSettingsPage() {
		var config = window.ismAdmin;
		if (!config) {
			return;
		}

		// Sub-tab switching.
		var bulkTabs = document.querySelectorAll('.ism-bulk-tab');
		if (bulkTabs.length) {
			var i;
			for (i = 0; i < bulkTabs.length; i++) {
				bulkTabs[i].addEventListener('click', function (e) {
					e.preventDefault();
					var panelId = this.getAttribute('data-panel');
					var j;

					// Deactivate all tabs and panels.
					for (j = 0; j < bulkTabs.length; j++) {
						bulkTabs[j].classList.remove('ism-bulk-tab-active');
					}
					var panels = document.querySelectorAll('.ism-bulk-panel');
					for (j = 0; j < panels.length; j++) {
						panels[j].classList.remove('ism-bulk-panel-active');
					}

					// Activate selected.
					this.classList.add('ism-bulk-tab-active');
					var target = document.getElementById('ism-panel-' + panelId);
					if (target) {
						target.classList.add('ism-bulk-panel-active');
					}
				});
			}
		}

		var reportBtn = document.getElementById('ism-generate-report');
		if (!reportBtn) {
			return;
		}

		reportBtn.addEventListener('click', function () {
			reportBtn.disabled = true;
			reportBtn.textContent = config.strings.scanning;

			var xhr = new XMLHttpRequest();
			xhr.open('GET', config.rest_url + '/report', true);
			xhr.setRequestHeader('X-WP-Nonce', config.rest_nonce);
			xhr.onreadystatechange = function () {
				if (4 !== xhr.readyState) {
					return;
				}

				reportBtn.disabled = false;
				reportBtn.textContent = config.strings.scan_complete;

				var data;
				try {
					data = JSON.parse(xhr.responseText);
				} catch (e) {
					return;
				}

				var results = document.getElementById('ism-report-results');
				if (results) {
					results.style.display = 'block';
				}

				var postsEl = document.getElementById('ism-report-posts');
				var imagesEl = document.getElementById('ism-report-images');
				if (postsEl) {
					postsEl.textContent = data.total_posts || 0;
				}
				if (imagesEl) {
					imagesEl.textContent = data.total_images || 0;
				}

				// Render domains table.
				var tbody = document.querySelector('#ism-report-domains tbody');
				if (tbody && data.by_domain) {
					tbody.innerHTML = '';
					var domainItems = data.domain_items || {};
					var domain;
					for (domain in data.by_domain) {
						if (data.by_domain.hasOwnProperty(domain)) {
							var tr = document.createElement('tr');
							tr.innerHTML = '<td>' + esc(domain) + '</td>'
								+ '<td><a href="#" class="ism-toggle-domain-images" data-domain="' + esc(domain) + '">'
								+ esc(String(data.by_domain[domain]))
								+ ' <span class="dashicons dashicons-arrow-down-alt2 ism-toggle-arrow"></span></a></td>'
								+ '<td><div class="ism-domain-action" data-domain="' + esc(domain) + '" data-total="' + esc(String(data.by_domain[domain])) + '">'
								+ '<button type="button" class="button button-small ism-self-host-domain-btn">'
								+ esc(config.strings.self_host || 'Self-Host') + '</button></div></td>'
								+ '<td><div class="ism-domain-errors" data-domain="' + esc(domain) + '"></div></td>';
							tbody.appendChild(tr);
						}
					}

					// Toggle expand/collapse for domain image details.
					tbody.addEventListener('click', function (ev) {
						var toggle = ev.target.closest('.ism-toggle-domain-images');
						if (!toggle) {
							return;
						}
						ev.preventDefault();

						var domainKey = toggle.getAttribute('data-domain');
						var parentRow = toggle.closest('tr');
						var nextRow = parentRow.nextElementSibling;

						// Collapse if already expanded.
						if (nextRow && nextRow.classList.contains('ism-domain-detail-row')) {
							nextRow.remove();
							toggle.querySelector('.ism-toggle-arrow').className = 'dashicons dashicons-arrow-down-alt2 ism-toggle-arrow';
							return;
						}

						// Build detail row.
						var items = domainItems[domainKey] || {};
						var html = '<td colspan="4"><table class="ism-domain-detail-table"><thead><tr>'
							+ '<th>' + esc(config.strings.image_url || 'Image URL') + '</th>'
							+ '<th>' + esc(config.strings.posts || 'Posts') + '</th>'
							+ '</tr></thead><tbody>';
						var url;
						for (url in items) {
							if (items.hasOwnProperty(url)) {
								var postIds = items[url];
								var postLinks = [];
								var p;
								for (p = 0; p < postIds.length; p++) {
									var editHref = config.edit_url.replace('%d', postIds[p]);
									postLinks.push('<a href="' + esc(editHref) + '" target="_blank">#' + esc(String(postIds[p])) + '</a>');
								}
								html += '<tr>'
									+ '<td class="ism-detail-url"><a href="' + esc(url) + '" target="_blank" rel="noopener">' + esc(url) + '</a></td>'
									+ '<td class="ism-detail-posts">[' + postLinks.join(', ') + ']</td>'
									+ '</tr>';
							}
						}
						html += '</tbody></table></td>';

						var detailRow = document.createElement('tr');
						detailRow.className = 'ism-domain-detail-row';
						detailRow.innerHTML = html;
						parentRow.parentNode.insertBefore(detailRow, parentRow.nextSibling);
						toggle.querySelector('.ism-toggle-arrow').className = 'dashicons dashicons-arrow-up-alt2 ism-toggle-arrow';
					});
				}
			};
			xhr.send();
		});

		// Self-host by domain — sequential with progress and URL dedup.
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.ism-self-host-domain-btn');
			if (!btn) {
				return;
			}

			e.preventDefault();
			var wrapper = btn.closest('.ism-domain-action');
			if (!wrapper) {
				return;
			}

			var domain = wrapper.getAttribute('data-domain');

			if (!window.confirm(config.strings.confirm_delete)) {
				return;
			}

			btn.disabled = true;
			btn.textContent = config.strings.scanning || 'Scanning...';

			// Step 1: Scan for all images from this domain.
			ajaxPost('ism_scan_domain', { domain: domain }, function (scanData) {
				var items = scanData.items || [];
				var totalImages = items.length;

				if (0 === totalImages) {
					wrapper.innerHTML = '<span class="ism-status-success">' + esc(config.strings.complete || 'No images found.') + '</span>';
					return;
				}

				// Deduplicate: group items by URL so each is downloaded only once.
				var urlMap = {};
				var uniqueUrls = [];
				var u;
				for (u = 0; u < items.length; u++) {
					var itemUrl = items[u].url;
					if (!urlMap[itemUrl]) {
						urlMap[itemUrl] = { url: itemUrl, post_id: items[u].post_id, count: 0 };
						uniqueUrls.push(urlMap[itemUrl]);
					}
					urlMap[itemUrl].count++;
				}

				// Build progress UI.
				wrapper.innerHTML = '<div class="ism-progress-wrap">'
					+ '<div class="ism-progress-bar"><div class="ism-progress-fill" style="width:0%"></div></div>'
					+ '<span class="ism-progress-text">0 / ' + esc(String(totalImages)) + '</span>'
					+ '</div>';

				var fill = wrapper.querySelector('.ism-progress-fill');
				var text = wrapper.querySelector('.ism-progress-text');
				var succeeded = 0;
				var failed = 0;
				var errors = [];
				var idx = 0;

				function processNext() {
					if (idx >= uniqueUrls.length) {
						// Done — show summary.
						var pct = 100;
						if (fill) {
							fill.style.width = pct + '%';
							fill.className = 'ism-progress-fill' + (failed > 0 ? ' ism-progress-warn' : ' ism-progress-done');
						}
						if (text) {
							text.textContent = succeeded + ' ' + (config.strings.replaced || 'replaced')
								+ (failed > 0 ? ', ' + failed + ' ' + (config.strings.failed || 'failed') : '');
						}

						// Show errors in the Errors column.
						if (errors.length > 0) {
							var errCol = wrapper.closest('tr').querySelector('.ism-domain-errors');
							if (errCol) {
								var box = document.createElement('div');
								box.className = 'ism-progress-errors';
								var i;
								for (i = 0; i < errors.length; i++) {
									var row = document.createElement('div');
									row.className = 'ism-progress-error-row';
									var postLink = '';
									if (errors[i].post_id && config.edit_url) {
										var editHref = config.edit_url.replace('%d', errors[i].post_id);
										postLink = ' <a href="' + esc(editHref) + '" target="_blank" class="ism-progress-error-post">' + esc('Post #' + errors[i].post_id) + '</a>';
									}
									row.innerHTML = '<span class="ism-progress-error-url">' + esc(errors[i].url) + '</span>'
										+ '<span class="ism-progress-error-msg">' + esc(errors[i].msg) + postLink + '</span>';
									box.appendChild(row);
								}
								errCol.appendChild(box);
							}
						}
						return;
					}

					var item = uniqueUrls[idx];
					++idx;

					ajaxPost('ism_self_host_url', { url: item.url, post_id: item.post_id }, function () {
						succeeded += item.count;
						updateProgress();
						processNext();
					}, function (msg) {
						failed += item.count;
						errors.push({ url: item.url, msg: msg || 'Unknown error', post_id: item.post_id });
						updateProgress();
						processNext();
					}, config);
				}

				function updateProgress() {
					var done = succeeded + failed;
					var pct = Math.round((done / totalImages) * 100);
					if (fill) {
						fill.style.width = pct + '%';
					}
					if (text) {
						text.textContent = done + ' / ' + totalImages;
					}
				}

				processNext();

			}, function (msg) {
				btn.disabled = false;
				btn.textContent = config.strings.error + ': ' + msg;
			}, config);
		});

		// Find Duplicates button.
		var dupBtn = document.getElementById('ism-find-duplicates');
		if (dupBtn) {
			dupBtn.addEventListener('click', function () {
				dupBtn.disabled = true;
				dupBtn.textContent = config.strings.scanning || 'Scanning...';

				ajaxPost('ism_find_all_duplicates', {}, function (data) {
					dupBtn.disabled = false;
					dupBtn.textContent = config.strings.scan_complete || 'Scan complete.';

					var resultsWrap = document.getElementById('ism-duplicates-results');
					var countEl = document.getElementById('ism-duplicates-count');
					var listEl = document.getElementById('ism-duplicates-list');

					if (!resultsWrap || !listEl) {
						return;
					}

					var groups = data.groups || [];
					resultsWrap.style.display = 'block';

					if (countEl) {
						countEl.textContent = groups.length;
					}

					if (0 === groups.length) {
						listEl.innerHTML = '<p class="ism-status-success">' + esc(config.strings.no_duplicates || 'No duplicate images found.') + '</p>';
						return;
					}

					listEl.innerHTML = '';

					var g, i;
					for (g = 0; g < groups.length; g++) {
						var group = groups[g];
						var card = document.createElement('div');
						card.className = 'ism-dup-group';
						card.setAttribute('data-group-index', g);

						// Group header: checkbox + title + Merge & Fix button.
						var header = document.createElement('div');
						header.className = 'ism-dup-group-title';
						header.innerHTML = '<label class="ism-dup-group-check-label">'
							+ '<input type="checkbox" class="ism-dup-group-check" data-group="' + g + '" />'
							+ '</label>'
							+ '<span class="ism-dup-group-name">' + esc(group.base)
							+ ' <span class="ism-dup-group-count">(' + group.items.length + ')</span></span>'
							+ '<span class="ism-dup-group-header-actions">'
							+ '<span class="ism-dup-group-status"></span>'
							+ '<button type="button" class="button button-small ism-merge-group-btn" data-group="' + g + '">'
							+ esc(config.strings.merge_fix || 'Merge & Fix')
							+ '</button>'
							+ '</span>';
						card.appendChild(header);

						// Items: each has a Keep radio.
						for (i = 0; i < group.items.length; i++) {
							var item = group.items[i];
							var isFirst = (0 === i);
							var row = document.createElement('div');
							row.className = 'ism-dup-item' + (isFirst ? ' ism-dup-keep' : '');
							row.setAttribute('data-id', item.id);

							var keepRadio = '<label class="ism-dup-keep-label">'
								+ '<input type="radio" name="ism-dup-keep-' + g + '" class="ism-dup-keep-radio" '
								+ 'data-group="' + g + '" data-id="' + esc(String(item.id)) + '"'
								+ (isFirst ? ' checked' : '') + ' />'
								+ ' <span class="ism-dup-keep-text">' + esc(config.strings.keep || 'Keep') + '</span>'
								+ '</label>';
							var thumb = item.thumbnail ? '<img src="' + esc(item.thumbnail) + '" width="48" height="48" class="ism-dup-thumb" />' : '';
							var info = '<span class="ism-dup-info">#' + esc(String(item.id)) + ' — ' + esc(item.title) + '</span>';

							// Post references — clickable links.
							var postRefs = '';
							if (item.post_ids && item.post_ids.length > 0) {
								var links = [];
								var p;
								for (p = 0; p < item.post_ids.length; p++) {
									var editHref = config.edit_url.replace('%d', item.post_ids[p]);
									links.push('<a href="' + esc(editHref) + '" target="_blank" class="ism-dup-post-link">' + esc(String(item.post_ids[p])) + '</a>');
								}
								postRefs = '<span class="ism-dup-post-refs">[' + links.join(', ') + ']</span>';
							}

							row.innerHTML = keepRadio + thumb + info + postRefs;
							card.appendChild(row);
						}

						listEl.appendChild(card);
					}

					// Store groups data for merge operations.
					listEl._ismDupGroups = groups;

					updateFixButton();
				}, function (msg) {
					dupBtn.disabled = false;
					dupBtn.textContent = config.strings.error + ': ' + msg;
				}, config);
			});
		}

		// Update "Keep" highlight when radio changes.
		document.addEventListener('change', function (e) {
			if (!e.target.classList.contains('ism-dup-keep-radio')) {
				return;
			}
			var groupEl = e.target.closest('.ism-dup-group');
			if (!groupEl) {
				return;
			}
			var items = groupEl.querySelectorAll('.ism-dup-item');
			var k;
			for (k = 0; k < items.length; k++) {
				var radio = items[k].querySelector('.ism-dup-keep-radio');
				if (radio && radio.checked) {
					items[k].classList.add('ism-dup-keep');
				} else {
					items[k].classList.remove('ism-dup-keep');
				}
			}
		});

		// Group checkbox + Select All — update Fix button.
		document.addEventListener('change', function (e) {
			if (e.target.classList.contains('ism-dup-group-check') || e.target.id === 'ism-dup-select-all') {
				if (e.target.id === 'ism-dup-select-all') {
					var allChecks = document.querySelectorAll('.ism-dup-group-check');
					var j;
					for (j = 0; j < allChecks.length; j++) {
						allChecks[j].checked = e.target.checked;
					}
				}
				updateFixButton();
			}
		});

		/**
		 * Update the Fix All / Fix Selected button state.
		 */
		function updateFixButton() {
			var fixBtn = document.getElementById('ism-fix-selected');
			if (!fixBtn) {
				return;
			}
			var allChecks = document.querySelectorAll('.ism-dup-group-check');
			var checkedCount = 0;
			var totalCount = allChecks.length;
			var k;
			for (k = 0; k < allChecks.length; k++) {
				if (allChecks[k].checked) {
					++checkedCount;
				}
			}

			if (0 === checkedCount) {
				fixBtn.disabled = true;
				fixBtn.textContent = config.strings.fix_all || 'Fix All';
			} else if (checkedCount === totalCount) {
				fixBtn.disabled = false;
				fixBtn.textContent = config.strings.fix_all || 'Fix All';
			} else {
				fixBtn.disabled = false;
				fixBtn.textContent = (config.strings.fix_selected || 'Fix Selected') + ' (' + checkedCount + ')';
			}

			// Update Select All state.
			var selectAll = document.getElementById('ism-dup-select-all');
			if (selectAll) {
				selectAll.checked = (checkedCount === totalCount && totalCount > 0);
				selectAll.indeterminate = (checkedCount > 0 && checkedCount < totalCount);
			}
		}

		/**
		 * Merge a single duplicate group: keep the selected item, delete all others sequentially.
		 *
		 * @param {Element}  groupEl  The .ism-dup-group element.
		 * @param {Object}   grpData  The group data from _ismDupGroups.
		 * @param {Function} done     Callback when finished (success: bool).
		 */
		function mergeGroup(groupEl, grpData, done) {
			var keepRadio = groupEl.querySelector('.ism-dup-keep-radio:checked');
			if (!keepRadio) {
				done(false);
				return;
			}

			var keepId = keepRadio.getAttribute('data-id');
			var statusEl = groupEl.querySelector('.ism-dup-group-status');
			var mergeBtn = groupEl.querySelector('.ism-merge-group-btn');

			// Collect all IDs to delete.
			var deleteIds = [];
			var items = grpData.items;
			var d;
			for (d = 0; d < items.length; d++) {
				if (String(items[d].id) !== String(keepId)) {
					deleteIds.push(items[d].id);
				}
			}

			if (0 === deleteIds.length) {
				done(true);
				return;
			}

			if (mergeBtn) {
				mergeBtn.disabled = true;
			}
			if (statusEl) {
				statusEl.textContent = config.strings.fixing || 'Fixing...';
				statusEl.className = 'ism-dup-group-status';
			}

			var idx = 0;
			var mergedCount = 0;

			function nextMerge() {
				if (idx >= deleteIds.length) {
					// All done.
					if (statusEl) {
						statusEl.textContent = config.strings.fixed || 'Fixed!';
						statusEl.className = 'ism-dup-group-status ism-status-success';
					}
					if (mergeBtn) {
						mergeBtn.style.display = 'none';
					}
					groupEl.classList.add('ism-dup-group-done');
					done(true);
					return;
				}

				var deleteId = deleteIds[idx];
				++idx;

				// Fade the item being merged.
				var itemRow = groupEl.querySelector('.ism-dup-item[data-id="' + deleteId + '"]');

				ajaxPost('ism_merge_duplicates', { keep_id: keepId, delete_id: deleteId }, function () {
					++mergedCount;
					if (itemRow) {
						itemRow.style.opacity = '0.3';
						itemRow.classList.remove('ism-dup-keep');
					}
					if (statusEl) {
						statusEl.textContent = mergedCount + ' / ' + deleteIds.length;
					}
					nextMerge();
				}, function (msg) {
					if (itemRow) {
						var errSpan = document.createElement('span');
						errSpan.className = 'ism-dup-item-error ism-status-error';
						errSpan.textContent = msg;
						itemRow.appendChild(errSpan);
					}
					nextMerge();
				}, config);
			}

			nextMerge();
		}

		// Merge & Fix button per group.
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.ism-merge-group-btn');
			if (!btn) {
				return;
			}

			e.preventDefault();
			var groupEl = btn.closest('.ism-dup-group');
			var groupIdx = parseInt(btn.getAttribute('data-group'), 10);
			var listEl = document.getElementById('ism-duplicates-list');
			var grpData = listEl && listEl._ismDupGroups ? listEl._ismDupGroups[groupIdx] : null;

			if (!grpData) {
				return;
			}

			if (!window.confirm(config.strings.confirm_merge || 'Merge and delete duplicates? This cannot be undone.')) {
				return;
			}

			mergeGroup(groupEl, grpData, function () {
				updateFixButton();
			});
		});

		// Fix All / Fix Selected button.
		document.addEventListener('click', function (e) {
			if (!e.target.closest('#ism-fix-selected')) {
				return;
			}

			e.preventDefault();
			var fixBtn = document.getElementById('ism-fix-selected');
			if (!fixBtn || fixBtn.disabled) {
				return;
			}

			if (!window.confirm(config.strings.confirm_fix_all || 'Merge all selected duplicate groups? This cannot be undone.')) {
				return;
			}

			fixBtn.disabled = true;
			fixBtn.textContent = config.strings.fixing || 'Fixing...';

			var checked = document.querySelectorAll('.ism-dup-group-check:checked');
			var listEl = document.getElementById('ism-duplicates-list');
			var allGroups = listEl ? listEl._ismDupGroups : [];
			var queue = [];
			var c;
			for (c = 0; c < checked.length; c++) {
				var gi = parseInt(checked[c].getAttribute('data-group'), 10);
				var ge = checked[c].closest('.ism-dup-group');
				if (allGroups[gi] && ge && !ge.classList.contains('ism-dup-group-done')) {
					queue.push({ el: ge, data: allGroups[gi] });
				}
			}

			var qi = 0;

			function processQueue() {
				if (qi >= queue.length) {
					fixBtn.textContent = config.strings.fixed || 'Fixed!';
					updateFixButton();
					return;
				}

				var entry = queue[qi];
				++qi;

				mergeGroup(entry.el, entry.data, function () {
					processQueue();
				});
			}

			processQueue();
		});

	}

	/* ==============================================
	 * INIT
	 * ============================================== */

	document.addEventListener('DOMContentLoaded', function () {
		initFeaturedImagePanel();
		initContentToolbar();
		initMediaLibrary();
		initMergeHandler();
		initSettingsPage();
	});
})();
