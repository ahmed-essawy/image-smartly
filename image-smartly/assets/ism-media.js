/**
 * Image Smartly — Media Modal Extensions
 *
 * Adds two tabs to the WordPress media modal:
 * 1. "From URL" — enter an external URL to download and insert.
 * 2. "Paste Image" — paste from clipboard to upload and insert.
 *
 * Uses Backbone.js wp.media extensions.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

(function ($, media) {
	'use strict';

	var config = window.ismMedia || {};
	var l10n = config.strings || {};

	/**
	 * Send a FormData AJAX POST to the WP AJAX endpoint.
	 *
	 * @param {FormData} formData The data to send.
	 * @param {Function} success  Callback on success (data).
	 * @param {Function} error    Callback on failure (message).
	 */
	function ismAjaxPost(formData, success, error) {
		$.ajax({
			url: config.ajax_url,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			dataType: 'json',
			success: function (resp) {
				if (resp && resp.success) {
					success(resp.data);
				} else {
					error((resp && resp.data && resp.data.message) ? resp.data.message : (l10n.error || 'Error'));
				}
			},
			error: function () {
				error(l10n.error || 'Error');
			}
		});
	}

	/**
	 * Escape HTML entities.
	 *
	 * @param {string} str Raw text.
	 * @return {string} Escaped text.
	 */
	function escHtml(str) {
		var div = document.createElement('div');
		div.appendChild(document.createTextNode(str));
		return div.innerHTML;
	}

	/**
	 * Escape for use in HTML attributes.
	 *
	 * @param {string} str Raw text.
	 * @return {string} Escaped text.
	 */
	function escAttr(str) {
		return escHtml(str).replace(/"/g, '&quot;');
	}

	/* ==============================================
	 * PASTE-TO-UPLOAD — feeds pasted images into WP uploader
	 * ============================================== */

	$(document).ready(function () {
		// Only on pages with the WordPress drag-drop uploader.
		var dragDropArea = document.getElementById('drag-drop-area');
		if (!dragDropArea) {
			return;
		}

		// Add a paste hint below the existing drop text.
		var dropInfo = dragDropArea.querySelector('.drag-drop-info');
		if (dropInfo && !dropInfo.querySelector('.ism-paste-hint')) {
			var hint = document.createElement('p');
			hint.className = 'ism-paste-hint';
			hint.innerHTML = '<span class="dashicons dashicons-clipboard"></span> '
				+ escHtml(l10n.pasteHint || 'You can also paste images (Ctrl+V)');
			dropInfo.appendChild(hint);
		}

		// Listen for paste on the entire document so it works regardless of focus.
		document.addEventListener('paste', function (e) {
			var items = e.clipboardData && e.clipboardData.items;
			if (!items) {
				return;
			}

			var i, item, blob;
			for (i = 0; i < items.length; i++) {
				item = items[i];
				if (0 === item.type.indexOf('image/')) {
					blob = item.getAsFile();
					if (blob) {
						e.preventDefault();
						e.stopPropagation();
						addFileToUploader(blob, item.type);
					}
					return;
				}
			}
		});

		/**
		 * Feed a pasted blob into the WordPress uploader as if it were drag-and-dropped.
		 *
		 * @param {File}   blob     The image blob from clipboard.
		 * @param {string} mimeType The MIME type (e.g. image/png).
		 */
		function addFileToUploader(blob, mimeType) {
			// Generate a timestamped filename.
			var ext = mimeType.split('/')[1] || 'png';
			if ('jpeg' === ext) {
				ext = 'jpg';
			}
			var filename = 'pasted-image-' + Date.now() + '.' + ext;

			// Create a proper File object from the Blob.
			var file = new File([blob], filename, { type: mimeType });

			// handlers.js (media-new.php) sets window.uploader to a raw plupload instance.
			if (window.uploader && window.uploader.addFile) {
				window.uploader.addFile(file);
				return;
			}

			// wp.Uploader wrapper (post edit screens): .uploader is the plupload runtime.
			if (window.uploader && window.uploader.uploader && window.uploader.uploader.addFile) {
				window.uploader.uploader.addFile(file);
				return;
			}

			// Last resort: custom AJAX upload.
			uploadViaAjax(blob, mimeType);
		}

		/**
		 * Last-resort fallback: upload via plugin AJAX.
		 *
		 * @param {File}   blob     The image blob.
		 * @param {string} mimeType The MIME type.
		 */
		function uploadViaAjax(blob, mimeType) {
			var hintEl = dragDropArea.querySelector('.ism-paste-hint');
			if (hintEl) {
				hintEl.textContent = l10n.uploading || 'Uploading...';
			}

			var reader = new FileReader();
			reader.onload = function (e) {
				var dataUrl = e.target.result;
				var base64 = dataUrl.split(',')[1];

				var formData = new FormData();
				formData.append('action', 'ism_upload_clipboard');
				formData.append('nonce', config.nonce);
				formData.append('data', base64);
				formData.append('mime', mimeType);
				formData.append('post_id', 0);
				formData.append('index', 0);
				formData.append('set_featured', 0);

				ismAjaxPost(formData, function (data) {
					if (hintEl) {
						hintEl.textContent = l10n.uploaded || 'Uploaded!';
					}
				}, function (msg) {
					if (hintEl) {
						hintEl.textContent = msg || (l10n.error || 'Error');
					}
				});
			};
			reader.readAsDataURL(blob);
		}
	});

	/* ==============================================
	 * MEDIA MODAL EXTENSIONS — require media.view
	 * ============================================== */

	if (!media || !media.view) {
		return;
	}

	/* ==============================================
	 * FROM URL — Controller
	 * ============================================== */

	var FromUrlController = media.controller.State.extend({
		defaults: {
			id: 'ism-from-url',
			title: l10n.fromUrlTitle || 'From URL',
			content: 'ism-from-url',
			menu: 'default',
			toolbar: false,
			priority: 200
		}
	});

	/* ==============================================
	 * FROM URL — Content View
	 * ============================================== */

	var FromUrlContent = media.View.extend({
		className: 'ism-from-url-content',

		events: {
			'click .ism-url-upload-btn': 'onUploadClick'
		},

		initialize: function () {
			this.model = new Backbone.Model({
				url: '',
				busy: false,
				message: ''
			});
			this.listenTo(this.model, 'change', this.render);
		},

		render: function () {
			var self = this;
			var isBusy = this.model.get('busy');
			var msg = this.model.get('message');

			this.$el.html(
				'<div class="ism-modal-section">'
				+ '<h3>' + (l10n.fromUrlHeading || 'Upload from URL') + '</h3>'
				+ '<p class="ism-modal-desc">' + (l10n.fromUrlDesc || 'Enter an external image URL to download and add to your media library.') + '</p>'
				+ '<input type="url" class="ism-url-input" placeholder="https://example.com/photo.jpg" value="' + escAttr(this.model.get('url')) + '" />'
				+ '<button type="button" class="button button-primary ism-url-upload-btn"' + (isBusy ? ' disabled' : '') + '>'
				+ (isBusy ? (l10n.uploading || 'Uploading…') : (l10n.upload || 'Upload'))
				+ '</button>'
				+ (msg ? '<p class="ism-modal-msg">' + escHtml(msg) + '</p>' : '')
				+ '</div>'
			);

			// Bind input to model.
			this.$('.ism-url-input').on('input', function () {
				self.model.set('url', this.value, { silent: true });
			});

			return this;
		},

		onUploadClick: function () {
			var self = this;
			var url = this.model.get('url').trim();

			if (!url) {
				this.model.set('message', l10n.enterUrl || 'Please enter a URL.');
				return;
			}

			this.model.set({ busy: true, message: '' });

			var formData = new FormData();
			formData.append('action', 'ism_download_from_url');
			formData.append('nonce', config.nonce);
			formData.append('url', url);
			formData.append('post_id', 0);

			ismAjaxPost(formData, function (data) {
				self.model.set('busy', false);

				if (data && data.attachment_id) {
					var attachment = media.model.Attachment.get(data.attachment_id);
					attachment.fetch().then(function () {
						var selection = self.controller.state().get('selection');
						if (selection) {
							selection.add(attachment);
						}
						self.controller.setState('insert');
					});
					self.model.set('message', l10n.uploaded || 'Uploaded successfully!');
				} else {
					self.model.set('message', l10n.error || 'Error');
				}
			}, function (msg) {
				self.model.set({ busy: false, message: msg });
			});
		}
	});

	/* ==============================================
	 * PASTE IMAGE — Controller
	 * ============================================== */

	var PasteController = media.controller.State.extend({
		defaults: {
			id: 'ism-paste-image',
			title: l10n.pasteTitle || 'Paste Image',
			content: 'ism-paste-image',
			menu: 'default',
			toolbar: false,
			priority: 210
		}
	});

	/* ==============================================
	 * PASTE IMAGE — Content View
	 * ============================================== */

	var PasteContent = media.View.extend({
		className: 'ism-paste-content',

		initialize: function () {
			this.model = new Backbone.Model({
				busy: false,
				message: '',
				preview: ''
			});
			this.listenTo(this.model, 'change', this.render);
		},

		render: function () {
			var isBusy = this.model.get('busy');
			var msg = this.model.get('message');
			var preview = this.model.get('preview');

			this.$el.html(
				'<div class="ism-modal-section">'
				+ '<h3>' + (l10n.pasteHeading || 'Paste from Clipboard') + '</h3>'
				+ '<p class="ism-modal-desc">' + (l10n.pasteDesc || 'Click the area below and press Ctrl+V to paste an image from your clipboard.') + '</p>'
				+ '<div class="ism-paste-area" tabindex="0">'
				+ (isBusy
					? '<span class="spinner is-active" style="float:none;"></span>'
					: (preview
						? '<img src="' + escAttr(preview) + '" style="max-width:100%;max-height:200px;" />'
						: '<span class="dashicons dashicons-clipboard" style="font-size:48px;color:#ccc;"></span><br />'
						+ '<span>' + (l10n.pasteHint || 'Ctrl+V to paste') + '</span>'
					)
				)
				+ '</div>'
				+ (msg ? '<p class="ism-modal-msg">' + escHtml(msg) + '</p>' : '')
				+ '</div>'
			);

			this.bindPaste();

			return this;
		},

		bindPaste: function () {
			var self = this;
			var zone = this.$('.ism-paste-area');

			zone.off('paste.ism').on('paste.ism', function (e) {
				var original = e.originalEvent || e;
				var items = original.clipboardData && original.clipboardData.items;
				if (!items) {
					return;
				}

				var i, item;
				for (i = 0; i < items.length; i++) {
					item = items[i];
					if (0 === item.type.indexOf('image/')) {
						e.preventDefault();
						self.uploadBlob(item);
						return;
					}
				}
			});
		},

		uploadBlob: function (item) {
			var self = this;
			var blob = item.getAsFile();
			if (!blob) {
				return;
			}

			var reader = new FileReader();
			reader.onload = function (e) {
				var dataUrl = e.target.result;
				var base64 = dataUrl.split(',')[1];

				self.model.set({ busy: true, message: '', preview: dataUrl });

				var formData = new FormData();
				formData.append('action', 'ism_upload_clipboard');
				formData.append('nonce', config.nonce);
				formData.append('data', base64);
				formData.append('mime', item.type);
				formData.append('post_id', 0);
				formData.append('index', 0);
				formData.append('set_featured', 0);

				ismAjaxPost(formData, function (data) {
					self.model.set('busy', false);

					if (data && data.attachment_id) {
						var attachment = media.model.Attachment.get(data.attachment_id);
						attachment.fetch().then(function () {
							var selection = self.controller.state().get('selection');
							if (selection) {
								selection.add(attachment);
							}
							self.controller.setState('insert');
						});
						self.model.set('message', l10n.uploaded || 'Uploaded!');
					} else {
						self.model.set('message', l10n.error || 'Error');
					}
				}, function (msg) {
					self.model.set({ busy: false, message: msg });
				});
			};
			reader.readAsDataURL(blob);
		}
	});

	/* ==============================================
	 * EXTEND MEDIA FRAME — Register custom states
	 * ============================================== */

	var originalPost = media.view.MediaFrame.Post;

	if (originalPost) {
		media.view.MediaFrame.Post = originalPost.extend({

			initialize: function () {
				originalPost.prototype.initialize.apply(this, arguments);
				this.on('ready', this.ismBindContent, this);
			},

			createStates: function () {
				originalPost.prototype.createStates.apply(this, arguments);

				this.states.add([
					new FromUrlController(),
					new PasteController()
				]);
			},

			ismBindContent: function () {
				this.on('content:render:ism-from-url', this.ismFromUrlContent, this);
				this.on('content:render:ism-paste-image', this.ismPasteContent, this);
			},

			ismFromUrlContent: function () {
				var view = new FromUrlContent({
					controller: this
				});
				this.content.set(view);
			},

			ismPasteContent: function () {
				var view = new PasteContent({
					controller: this
				});
				this.content.set(view);
			}
		});
	}

	/* ==============================================
	 * EXTEND MediaFrame.Select — used on media-new.php
	 * ============================================== */

	var originalSelect = media.view.MediaFrame.Select;

	if (originalSelect) {
		media.view.MediaFrame.Select = originalSelect.extend({

			initialize: function () {
				originalSelect.prototype.initialize.apply(this, arguments);
				this.on('ready', this.ismBindContent, this);
			},

			createStates: function () {
				originalSelect.prototype.createStates.apply(this, arguments);

				this.states.add([
					new FromUrlController(),
					new PasteController()
				]);
			},

			ismBindContent: function () {
				this.on('content:render:ism-from-url', this.ismFromUrlContent, this);
				this.on('content:render:ism-paste-image', this.ismPasteContent, this);
			},

			ismFromUrlContent: function () {
				var view = new FromUrlContent({
					controller: this
				});
				this.content.set(view);
			},

			ismPasteContent: function () {
				var view = new PasteContent({
					controller: this
				});
				this.content.set(view);
			}
		});
	}

})(jQuery, wp.media);
