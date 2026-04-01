/**
 * Image Smartly — Gutenberg Editor Integration
 *
 * Registers a PluginDocumentSettingPanel with:
 * - External URL as Featured Image input.
 * - Self-Host Featured Image button.
 * - Clipboard paste handler.
 * - Content images scan + self-host.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

(function () {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var registerPlugin = wp.plugins.registerPlugin;
	var PluginDocumentSettingPanel = wp.editor.PluginDocumentSettingPanel
		|| (wp.editPost && wp.editPost.PluginDocumentSettingPanel);
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var TextControl = wp.components.TextControl;
	var Button = wp.components.Button;
	var Spinner = wp.components.Spinner;
	var Notice = wp.components.Notice;
	var PanelRow = wp.components.PanelRow;
	var __ = wp.i18n.__;
	var apiFetch = wp.apiFetch;

	var config = window.ismEditor || {};

	/**
	 * Image Smartly — Featured Image panel.
	 */
	function ImageSmartlyPanel() {
		var postId = useSelect(function (select) {
			return select('core/editor').getCurrentPostId();
		});

		var postType = useSelect(function (select) {
			return select('core/editor').getCurrentPostType();
		});

		var meta = useSelect(function (select) {
			return select('core/editor').getEditedPostAttribute('meta') || {};
		});

		var editPost = useDispatch('core/editor').editPost;

		var externalUrl = meta._ism_external_thumbnail || '';

		var _scanState = useState(null);
		var scanResult = _scanState[0];
		var setScanResult = _scanState[1];

		var _busyState = useState('');
		var busy = _busyState[0];
		var setBusy = _busyState[1];

		var _msgState = useState(null);
		var message = _msgState[0];
		var setMessage = _msgState[1];

		var _urlState = useState(externalUrl);
		var urlInput = _urlState[0];
		var setUrlInput = _urlState[1];

		var _featuredUrlState = useState('');
		var featuredLocalUrl = _featuredUrlState[0];
		var setFeaturedLocalUrl = _featuredUrlState[1];

		var _replacedState = useState({});
		var replacedUrls = _replacedState[0];
		var setReplacedUrls = _replacedState[1];

		// Sync meta → local input.
		useEffect(function () {
			setUrlInput(externalUrl);
		}, [externalUrl]);

		/**
		 * Refresh the featured image in the editor sidebar.
		 *
		 * @param {number} attachmentId The new attachment ID.
		 */
		function refreshFeaturedImage(attachmentId) {
			if (attachmentId && postId) {
				wp.data.dispatch('core/editor').editPost({ featured_media: attachmentId });
			}
		}

		/**
		 * Shallow-clone the replacedUrls state object.
		 *
		 * @param {Object} [extra] Optional key-value pairs to merge.
		 * @return {Object} Cloned object with extra merged in.
		 */
		function cloneReplaced(extra) {
			var copy = Object.assign({}, replacedUrls);
			if (extra) {
				Object.assign(copy, extra);
			}
			return copy;
		}

		/**
		 * Self-host an external URL and set it as featured image.
		 *
		 * @param {string} url      The image URL to self-host.
		 * @param {string} busyKey  Busy-state identifier.
		 */
		function selfHostAsFeatured(url, busyKey) {
			if (!url || !postId) {
				return;
			}

			setBusy(busyKey);
			setMessage(null);

			apiFetch({
				path: '/image-smartly/v1/set-external-thumbnail',
				method: 'POST',
				data: {
					post_id: postId,
					url: url,
					self_host: true
				}
			}).then(function (res) {
				setBusy('');
				setFeaturedLocalUrl(res.url || '');
				if (res.attachment_id) {
					refreshFeaturedImage(res.attachment_id);
				}
				setMessage({ type: 'success', text: res.message || __('Image downloaded and set as featured.', 'image-smartly') });
				editPost({
					meta: { _ism_external_thumbnail: '' }
				});
				setUrlInput('');
			}).catch(function (err) {
				setBusy('');
				setMessage({ type: 'error', text: err.message || __('Upload failed.', 'image-smartly') });
			});
		}

		/**
		 * Download external URL, self-host, and set as featured image.
		 */
		function handleSetExternal() {
			selfHostAsFeatured(urlInput, 'set-external');
		}

		/**
		 * Clear external thumbnail.
		 */
		function handleClearExternal() {
			editPost({
				meta: { _ism_external_thumbnail: '' }
			});
			setUrlInput('');
			setMessage({ type: 'success', text: __('External URL cleared.', 'image-smartly') });
		}

		/**
		 * Self-host the featured image.
		 */
		function handleSelfHostFeatured() {
			selfHostAsFeatured(externalUrl, 'self-host-featured');
		}

		/**
		 * Scan content for external images.
		 */
		function handleScanContent() {
			if (!postId) {
				return;
			}

			setBusy('scan');
			setScanResult(null);

			apiFetch({
				path: '/image-smartly/v1/scan/' + postId,
				method: 'GET'
			}).then(function (res) {
				setBusy('');
				setScanResult(res);
			}).catch(function (err) {
				setBusy('');
				setMessage({ type: 'error', text: err.message || __('Scan failed.', 'image-smartly') });
			});
		}

		/**
		 * Replace URLs in the Gutenberg editor blocks.
		 *
		 * @param {Object} replacements Map of oldUrl → newUrl.
		 */
		function replaceUrlsInEditor(replacements) {
			var blocks = wp.data.select('core/block-editor').getBlocks();
			var serialized = wp.blocks.serialize(blocks);
			var oldUrl, encodedUrl;
			for (oldUrl in replacements) {
				if (replacements.hasOwnProperty(oldUrl)) {
					// Replace both decoded (&) and HTML-encoded (&amp;) versions.
					encodedUrl = oldUrl.replace(/&/g, '&amp;');
					serialized = serialized.split(encodedUrl).join(replacements[oldUrl]);
					serialized = serialized.split(oldUrl).join(replacements[oldUrl]);
				}
			}
			var newBlocks = wp.blocks.parse(serialized);
			wp.data.dispatch('core/block-editor').resetBlocks(newBlocks);
		}

		/**
		 * Self-host a single external image via the REST API.
		 *
		 * Downloads the image, replaces it in the editor blocks,
		 * and returns a Promise resolving with the result.
		 *
		 * @param {string} url The external image URL.
		 * @return {Promise<{url: string, attachmentId: number}>} Hosted image info.
		 */
		function selfHostImage(url) {
			return apiFetch({
				path: '/image-smartly/v1/self-host',
				method: 'POST',
				data: {
					url: url,
					post_id: postId,
					index: 0
				}
			}).then(function (res) {
				var newUrl = res.url || '';
				if (newUrl) {
					var map = {};
					map[url] = newUrl;
					replaceUrlsInEditor(map);
				}
				return {
					url: newUrl,
					attachmentId: res.attachment_id || 0
				};
			});
		}

		/**
		 * Replace a single external image in content.
		 *
		 * @param {string} url The external image URL to replace.
		 */
		function handleReplaceSingle(url) {
			if (!postId || !url) {
				return;
			}

			var entry = {};
			entry[url] = { status: 'busy' };
			setReplacedUrls(cloneReplaced(entry));
			setBusy('replace-' + url);
			setMessage(null);

			selfHostImage(url).then(function (result) {
				var done = {};
				done[url] = {
					status: 'done',
					newUrl: result.url,
					attachmentId: result.attachmentId
				};
				setReplacedUrls(cloneReplaced(done));
				setBusy('');
				setMessage({ type: 'success', text: __('Image replaced.', 'image-smartly') });
			}).catch(function (err) {
				var cleaned = cloneReplaced();
				delete cleaned[url];
				setReplacedUrls(cleaned);
				setBusy('');
				setMessage({ type: 'error', text: err.message || __('Replace failed.', 'image-smartly') });
			});
		}

		/**
		 * Replace all external images in content sequentially.
		 */
		function handleReplaceAll() {
			if (!scanResult || !scanResult.images || !scanResult.images.length || !postId) {
				return;
			}

			// Filter to only unreplaced images.
			var pending = scanResult.images.filter(function (img) {
				return !replacedUrls[img.url] || replacedUrls[img.url].status !== 'done';
			});

			if (!pending.length) {
				setMessage({ type: 'success', text: __('All images already replaced.', 'image-smartly') });
				return;
			}

			setBusy('replace-all');
			setMessage(null);

			var queue = pending.slice();
			var succeeded = 0;
			var failed = 0;
			var allDone = cloneReplaced();

			function processNext() {
				if (!queue.length) {
					setReplacedUrls(allDone);
					setBusy('');
					setMessage({
						type: failed > 0 ? 'warning' : 'success',
						text: succeeded + ' ' + __('replaced', 'image-smartly') + (failed > 0 ? ', ' + failed + ' ' + __('failed', 'image-smartly') : '')
					});
					return;
				}

				var imgUrl = queue.shift().url;

				allDone[imgUrl] = { status: 'busy' };
				setReplacedUrls(Object.assign({}, allDone));

				selfHostImage(imgUrl).then(function (result) {
					allDone[imgUrl] = {
						status: 'done',
						newUrl: result.url,
						attachmentId: result.attachmentId
					};
					++succeeded;
					processNext();
				}).catch(function () {
					delete allDone[imgUrl];
					++failed;
					processNext();
				});
			}

			processNext();
		}

		/**
		 * Revert a replaced image: delete attachment, restore original URL.
		 *
		 * @param {string} originalUrl The original external URL.
		 * @param {string} hostedUrl   The self-hosted URL to revert.
		 * @param {number} attachmentId The attachment ID to delete.
		 */
		function handleRevert(originalUrl, hostedUrl, attachmentId) {
			if (!postId || !originalUrl || !attachmentId) {
				return;
			}

			setBusy('revert-' + originalUrl);
			setMessage(null);

			apiFetch({
				path: '/image-smartly/v1/revert',
				method: 'POST',
				data: {
					attachment_id: attachmentId,
					original_url: originalUrl,
					post_id: postId
				}
			}).then(function () {
				// Restore the original URL in editor blocks.
				if (hostedUrl) {
					var map = {};
					map[hostedUrl] = originalUrl;
					replaceUrlsInEditor(map);
				}

				// Remove from replacedUrls.
				var updated = cloneReplaced();
				delete updated[originalUrl];
				setReplacedUrls(updated);

				setBusy('');
				setMessage({ type: 'success', text: __('Image reverted to external URL.', 'image-smartly') });
			}).catch(function (err) {
				setBusy('');
				setMessage({ type: 'error', text: err.message || __('Revert failed.', 'image-smartly') });
			});
		}

		/**
		 * Handle clipboard paste in the panel.
		 */
		function handlePaste(e) {
			var items = e.clipboardData && e.clipboardData.items;
			if (!items) {
				return;
			}

			var i, item;
			for (i = 0; i < items.length; i++) {
				item = items[i];
				if (0 === item.type.indexOf('image/')) {
					e.preventDefault();
					uploadClipboardImage(item);
					return;
				}
			}
		}

		/**
		 * Upload a clipboard image as featured image.
		 *
		 * @param {DataTransferItem} item The clipboard item.
		 */
		function uploadClipboardImage(item) {
			var blob = item.getAsFile();
			if (!blob) {
				return;
			}

			var reader = new FileReader();
			reader.onload = function (e) {
				var base64 = e.target.result.split(',')[1];

				setBusy('clipboard');
				setMessage(null);

				apiFetch({
					path: '/image-smartly/v1/upload-clipboard',
					method: 'POST',
					data: {
						data: base64,
						mime: item.type,
						post_id: postId,
						set_featured: true
					}
			}).then(function (res) {
				setBusy('');
				setFeaturedLocalUrl(res.url || '');
				if (res.attachment_id) {
					refreshFeaturedImage(res.attachment_id);
				}
				setMessage({ type: 'success', text: res.message || __('Pasted image saved and set as featured.', 'image-smartly') });
				}).catch(function (err) {
					setBusy('');
					setMessage({ type: 'error', text: err.message || __('Upload failed.', 'image-smartly') });
				});
			};
			reader.readAsDataURL(blob);
		}

		if (!PluginDocumentSettingPanel) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				name: 'image-smartly-panel',
				title: __('Image Smartly', 'image-smartly'),
				icon: 'format-image',
				className: 'ism-editor-panel'
			},

			// Status message.
			message && el(
				Notice,
				{
					status: message.type,
					isDismissible: true,
					onRemove: function () { setMessage(null); },
					className: 'ism-notice'
				},
				message.text
			),

			// External URL section.
			el(PanelRow, {},
				el(
					'div',
					{ className: 'ism-external-url-section', style: { width: '100%' } },
					el(
						'label',
						{ style: { display: 'block', marginBottom: '4px', fontSize: '11px', fontWeight: '500', textTransform: 'uppercase' } },
						__('External Image URL', 'image-smartly')
					),
					el(
						'div',
						{ className: 'ism-url-row', style: { display: 'flex', gap: '4px', alignItems: 'center' } },
						el('input', {
							type: 'text',
							value: urlInput,
							onChange: function (e) { setUrlInput(e.target.value); },
							placeholder: 'https://example.com/image.jpg',
							className: 'ism-url-input',
							style: { flex: 1, minWidth: 0, padding: '4px 6px', fontSize: '12px', height: '30px', boxSizing: 'border-box' }
						}),
						el(Button, {
							variant: 'secondary',
							onClick: handleSetExternal,
							isBusy: 'set-external' === busy,
							disabled: !urlInput || !!busy,
							style: { flexShrink: 0, height: '30px' }
						}, __('Set Featured', 'image-smartly'))
					),
					externalUrl && el(
						'div',
						{ className: 'ism-button-row', style: { display: 'flex', gap: '8px', marginTop: '4px' } },
						el(Button, {
							variant: 'secondary',
							isSmall: true,
							onClick: handleSelfHostFeatured,
							isBusy: 'self-host-featured' === busy,
							disabled: !!busy
						}, __('Self-Host', 'image-smartly')),
						el(Button, {
							variant: 'link',
							isSmall: true,
							isDestructive: true,
							onClick: handleClearExternal
						}, __('Clear', 'image-smartly'))
					)
				)
			),

			// External preview.
			externalUrl && el(PanelRow, {},
				el('img', {
					src: externalUrl,
					alt: __('External featured image preview', 'image-smartly'),
					style: { maxWidth: '100%', height: 'auto', borderRadius: '4px' }
				})
			),

			// Paste zone / Featured image preview.
			el(PanelRow, {},
				featuredLocalUrl
					? el(
						'div',
						{
							className: 'ism-featured-preview',
							onPaste: handlePaste,
							tabIndex: 0,
							style: { width: '100%', position: 'relative' }
						},
						el('img', {
							src: featuredLocalUrl,
							alt: __('Featured image preview', 'image-smartly'),
							style: { width: '100%', height: 'auto', borderRadius: '4px', display: 'block' }
						}),
						el('span', {
							style: {
								display: 'block',
								textAlign: 'center',
								fontSize: '11px',
								color: '#666',
								marginTop: '4px'
							}
						}, __('Paste a new image to replace (Ctrl+V)', 'image-smartly'))
					)
					: el(
						'div',
						{
							className: 'ism-paste-zone-block',
							onPaste: handlePaste,
							tabIndex: 0,
							style: {
								width: '100%',
								padding: '12px',
								border: '2px dashed #ccc',
								borderRadius: '4px',
								textAlign: 'center',
								cursor: 'pointer',
								fontSize: '12px',
								color: '#666'
							}
						},
						'clipboard' === busy
							? el(Spinner, {})
							: __('Paste an image here (Ctrl+V)', 'image-smartly')
					)
			),

			// Featured local URL display.
			featuredLocalUrl && el(PanelRow, {},
				el(
					'div',
					{ className: 'ism-hosted-url-section', style: { width: '100%' } },
					el('strong', { style: { display: 'block', marginBottom: '4px', fontSize: '11px' } },
						__('Hosted Featured Image URL:', 'image-smartly')
					),
					el('input', {
						type: 'text',
						readOnly: true,
						value: featuredLocalUrl,
						onClick: function (e) { e.target.select(); },
						style: {
							width: '100%',
							fontSize: '11px',
							padding: '4px 6px',
							background: '#f0f0f0',
							border: '1px solid #ddd',
							borderRadius: '3px',
							cursor: 'text'
						}
					})
				)
			),

			// Content images section.
			el('hr', { style: { margin: '12px 0' } }),

			el(PanelRow, {},
				el(
					'div',
					{ className: 'ism-content-section', style: { width: '100%' } },
					el(
						'div',
						{ style: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: '8px' } },
						el(
							'strong',
							null,
							__('Content External Images', 'image-smartly')
						),
						el(Button, {
							variant: 'secondary',
							onClick: handleScanContent,
							isBusy: 'scan' === busy,
							disabled: !!busy,
							style: { height: '30px' }
						}, __('Scan', 'image-smartly'))
					),

					// Scan results.
					scanResult && el(
						'div',
						{ className: 'ism-scan-results', style: { marginTop: '8px' } },
						(function () {
							var allReplaced = scanResult.images && scanResult.images.length > 0 && scanResult.images.every(function (img) {
								return replacedUrls[img.url] && replacedUrls[img.url].status === 'done';
							});
							return el(
								'div',
								{ style: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: '4px' } },
								el('span', {}, scanResult.count + ' ' + __('external image(s) found.', 'image-smartly')),
								scanResult.images && scanResult.images.length > 0 && el(Button, {
									variant: 'primary',
									onClick: handleReplaceAll,
									isBusy: 'replace-all' === busy,
									disabled: !!busy || allReplaced,
									style: { height: '30px' }
								}, allReplaced ? __('All Replaced', 'image-smartly') : __('Replace All', 'image-smartly'))
							);
						})(),
						scanResult.images && scanResult.images.length > 0 && el(
							'ul',
							{ style: { fontSize: '11px', margin: '4px 0', paddingLeft: '0', listStyle: 'none' } },
							scanResult.images.map(function (img, idx) {
								var imgUrl = img.url;
								var replaceInfo = replacedUrls[imgUrl];
								var isReplaced = replaceInfo && replaceInfo.status === 'done';
								var isBusyItem = replaceInfo && replaceInfo.status === 'busy';
								var displayUrl = isReplaced ? replaceInfo.newUrl : imgUrl;

							return el('li', { key: idx, style: { marginBottom: '6px', display: 'flex', alignItems: 'center', gap: '4px' } },
								el('input', {
									type: 'text',
									readOnly: true,
									value: displayUrl,
									onClick: function (e) { e.target.select(); },
									style: {
										flex: 1,
										minWidth: 0,
										fontSize: '11px',
										padding: '3px 5px',
										background: isReplaced ? '#e8f5e9' : '#f0f0f0',
										border: '1px solid ' + (isReplaced ? '#a5d6a7' : '#ddd'),
										borderRadius: '3px',
										height: '30px',
										boxSizing: 'border-box'
									}
								}),
								isReplaced
									? el(Button, {
										variant: 'secondary',
										isDestructive: true,
										isBusy: busy === 'revert-' + imgUrl,
										disabled: !!busy,
										onClick: function () { handleRevert(imgUrl, replaceInfo.newUrl, replaceInfo.attachmentId); },
										style: { flexShrink: 0, height: '30px' }
									}, __('Revert', 'image-smartly'))
									: el(Button, {
										variant: 'secondary',
										isBusy: isBusyItem || busy === 'replace-' + imgUrl,
										disabled: !!busy,
										onClick: function () { handleReplaceSingle(imgUrl); },
										style: { flexShrink: 0, height: '30px' }
									}, __('Replace', 'image-smartly'))
								);
							})
						)
					)
				)
			)
		);
	}

	registerPlugin('image-smartly', {
		render: ImageSmartlyPanel,
		icon: 'format-image'
	});
})();
