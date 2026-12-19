/* Resanyar admin scripts */
(function () {
	'use strict';

	var data = window.ResanyarData || {};
	var i18n = data.i18n || {};

	function $(selector, root) {
		return (root || document).querySelector(selector);
	}

	function $all(selector, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(selector));
	}

	function ajax(action, params) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', data.nonce || '');
		Object.keys(params || {}).forEach(function (key) {
			body.append(key, params[key]);
		});

		return fetch(data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(function (response) {
			return response.json().catch(function () {
				throw new Error(i18n.networkError || 'Network error');
			});
		});
	}

	function errorMessage(result) {
		if (result && typeof result.data === 'string' && result.data) {
			return result.data;
		}
		if (result && result.data && result.data.message) {
			return result.data.message;
		}
		return i18n.networkError || 'Error';
	}

	/* ---------------------------------------------------------------
	 * Meta box
	 * ------------------------------------------------------------- */
	function initMetabox() {
		var box = $('.rsn-metabox');
		if (!box) {
			return;
		}

		var postId = data.postId || 0;
		var allBtn = $('.rsn-send-all', box);
		var resultBox = $('.rsn-metabox__result', box);

		function refreshStatus(status) {
			if (!status) {
				return;
			}
			Object.keys(status).forEach(function (platform) {
				var el = $('[data-rsn-status="' + platform + '"]', box);
				if (!el) {
					return;
				}
				el.className = 'rsn-status rsn-status--' + status[platform].state;
				var label = $('.rsn-status__label', el);
				if (label) {
					label.textContent = status[platform].label || '';
				}
				var note = $('.rsn-status__note', el);
				if (status[platform].note) {
					if (!note) {
						note = document.createElement('span');
						note.className = 'rsn-status__note';
						el.appendChild(note);
					}
					note.textContent = status[platform].note;
				} else if (note) {
					note.remove();
				}
			});
		}

		function showResults(items) {
			if (!resultBox) {
				return;
			}
			resultBox.innerHTML = '';
			(items || []).forEach(function (item) {
				var p = document.createElement('p');
				p.className = item.success ? 'is-ok' : 'is-err';
				p.textContent = item.name + ': ' + item.message;
				resultBox.appendChild(p);
			});
		}

		function setBusy(busy) {
			$all('button', box).forEach(function (btn) {
				btn.disabled = busy;
			});
		}

		$all('.rsn-send-one', box).forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (!postId) {
					return;
				}
				var platform = btn.getAttribute('data-platform');
				btn.disabled = true;
				btn.textContent = i18n.sending || '…';

				ajax('resanyar_manual_send', { post_id: postId, platform: platform })
					.then(function (result) {
						if (result && result.success) {
							showResults(result.data.results);
							refreshStatus(result.data.status);
						} else {
							showResults([{ success: false, name: platform, message: errorMessage(result) }]);
						}
					})
					.catch(function (err) {
						showResults([{ success: false, name: platform, message: err.message }]);
					})
					.then(function () {
						btn.disabled = false;
						btn.textContent = i18n.send || 'ارسال';
					});
			});
		});

		if (allBtn) {
			allBtn.addEventListener('click', function () {
				if (!postId) {
					return;
				}
				setBusy(true);
				allBtn.textContent = i18n.sending || '…';

				ajax('resanyar_manual_send', { post_id: postId, platform: 'all' })
					.then(function (result) {
						if (result && result.success) {
							showResults(result.data.results);
							refreshStatus(result.data.status);
						} else {
							showResults([{ success: false, name: '', message: errorMessage(result) }]);
						}
					})
					.catch(function (err) {
						showResults([{ success: false, name: '', message: err.message }]);
					})
					.then(function () {
						setBusy(false);
						allBtn.textContent = i18n.sendAll || 'ارسال به همه';
					});
			});
		}
	}

	/* ---------------------------------------------------------------
	 * Checkboxes & radios
	 * ------------------------------------------------------------- */
	function initChecks() {
		function sync(input) {
			var label = input.closest('.rsn-check');
			if (label) {
				label.classList.toggle('is-checked', input.checked);
			}
		}

		$all('.rsn-check input[type="checkbox"], .rsn-check input[type="radio"]').forEach(function (input) {
			sync(input);
			input.addEventListener('change', function () {
				if (input.type === 'radio' && input.name) {
					$all('input[type="radio"][name="' + input.name.replace(/"/g, '\\"') + '"]').forEach(sync);
				} else {
					sync(input);
				}
			});
		});
	}

	/* ---------------------------------------------------------------
	 * Platform settings
	 * ------------------------------------------------------------- */
	function initPlatforms() {
		$all('.rsn-platform').forEach(function (card) {
			var toggle = $('.rsn-switch input', card);
			var label = $('[data-state-label]', card);
			if (toggle && label) {
				toggle.addEventListener('change', function () {
					card.classList.toggle('is-enabled', toggle.checked);
					label.textContent = toggle.checked ? 'فعال' : 'غیرفعال';
				});
			}
		});

		$all('[data-toggle-secret]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var input = document.getElementById('rsn-' + btn.getAttribute('data-toggle-secret') + '-token');
				if (input) {
					input.type = input.type === 'password' ? 'text' : 'password';
				}
			});
		});
	}

	/* ---------------------------------------------------------------
	 * Template editor & preview
	 * ------------------------------------------------------------- */
	function initTemplate() {
		var form = $('#rsn-template-form');
		if (!form) {
			return;
		}

		var textarea = $('#rsn-template');
		var previewCaption = $('[data-preview-caption]');
		var previewImage = $('[data-preview-image]');
		var previewLength = $('#rsn-preview-length');
		var previewPostInput = $('[data-preview-post]');
		var searchInput = $('[data-preview-search]');
		var searchResults = $('[data-preview-results]');
		var previewBtn = $('[data-preview-run]');

		// Per-site-type templates.
		var stores = {};
		$all('[data-template-store]', form).forEach(function (input) {
			stores[input.getAttribute('data-template-store')] = input;
		});

		var siteTypes = data.siteTypes || {};
		var currentType = data.siteType || '';
		if (!siteTypes[currentType]) {
			var typeKeys = Object.keys(siteTypes);
			currentType = typeKeys.length ? typeKeys[0] : '';
		}

		var typeLabel = $('[data-template-type-label]', form);
		var statePill = $('[data-template-state]', form);
		var resetBtn = $('[data-template-reset]', form);

		function defaultFor(type) {
			return siteTypes[type] && siteTypes[type].default ? siteTypes[type].default : '';
		}

		function storeCurrent() {
			if (textarea && stores[currentType]) {
				stores[currentType].value = textarea.value;
			}
		}

		function syncTextareaField() {
			if (textarea) {
				textarea.name = 'resanyar[templates][' + currentType + ']';
			}
			// Keep all hidden stores enabled so edits made on another site type
			// are still submitted when switching types before saving.
			Object.keys(stores).forEach(function (type) {
				stores[type].disabled = false;
			});
		}

		function refreshTypeUi() {
			if (typeLabel) {
				typeLabel.textContent = (siteTypes[currentType] && siteTypes[currentType].label) || '';
			}
			if (statePill && textarea) {
				var isDefault = textarea.value.trim() === defaultFor(currentType).trim();
				statePill.textContent = isDefault
					? (i18n.defaultTemplate || 'قالب پیش‌فرض')
					: (i18n.customTemplate || 'قالب سفارشی');
				statePill.classList.toggle('rsn-pill--off', isDefault);
				statePill.classList.toggle('rsn-pill--ok', !isDefault);
			}
		}

		function selectType(type) {
			if (!type || type === currentType || !siteTypes[type]) {
				return;
			}
			storeCurrent();
			currentType = type;
			var next = stores[type] ? stores[type].value : '';
			if (!next || !next.trim()) {
				next = defaultFor(type);
			}
			if (textarea) {
				textarea.value = next;
			}
			syncTextareaField();
			refreshTypeUi();
			if (previewPostInput && previewPostInput.value) {
				runPreview();
			}
		}

		$all('[data-site-type-input]', form).forEach(function (radio) {
			radio.addEventListener('change', function () {
				if (radio.checked) {
					selectType(radio.value);
				}
			});
		});

		if (textarea) {
			textarea.addEventListener('input', function () {
				storeCurrent();
				refreshTypeUi();
			});
		}

		if (resetBtn && textarea) {
			resetBtn.addEventListener('click', function () {
				textarea.value = defaultFor(currentType);
				storeCurrent();
				refreshTypeUi();
				textarea.focus();
			});
		}

		if (form) {
			form.addEventListener('submit', function () {
				storeCurrent();
				if (textarea) {
					// The synced hidden input is the single source submitted for the active type.
					textarea.removeAttribute('name');
				}
			});
		}
		syncTextareaField();
		refreshTypeUi();

		// Show / hide meta key input based on selected source.
		function syncMetaRows() {
			$all('[data-source-select]').forEach(function (select) {
				var field = select.getAttribute('data-source-select');
				var row = $('[data-meta-row="' + field + '"]', form);
				if (row) {
					row.classList.toggle('is-hidden', select.value !== 'meta');
				}
			});
		}

		$all('[data-source-select]', form).forEach(function (select) {
			select.addEventListener('change', syncMetaRows);
		});
		syncMetaRows();

		// Insert placeholder at cursor.
		$all('[data-insert-placeholder]', form).forEach(function (chip) {
			chip.addEventListener('click', function () {
				if (!textarea) {
					return;
				}
				var token = chip.getAttribute('data-insert-placeholder');
				var start = textarea.selectionStart;
				var end = textarea.selectionEnd;
				var value = textarea.value;
				textarea.value = value.slice(0, start) + token + value.slice(end);
				textarea.selectionStart = textarea.selectionEnd = start + token.length;
				textarea.focus();
				textarea.dispatchEvent(new Event('input', { bubbles: true }));
			});
		});

		function collectEmoji() {
			var map = {};
			$all('[data-emoji-input]', form).forEach(function (input) {
				map[input.getAttribute('data-emoji-input')] = input.value.trim();
			});
			return map;
		}

		$all('.rsn-emoji-btn', form).forEach(function (btn) {
			btn.addEventListener('click', function () {
				var target = btn.getAttribute('data-emoji-target');
				var value = btn.getAttribute('data-emoji-value') || '';
				var input = $('[data-emoji-input="' + target + '"]', form);
				if (!input) {
					return;
				}
				input.value = value;
				input.classList.add('is-flash');
				setTimeout(function () {
					input.classList.remove('is-flash');
				}, 300);
				if (previewPostInput && previewPostInput.value) {
					runPreview();
				}
			});
		});

		$all('[data-emoji-input]', form).forEach(function (input) {
			input.addEventListener('change', function () {
				if (previewPostInput && previewPostInput.value) {
					runPreview();
				}
			});
		});

		// Post search helper.
		function bindSearch(input, resultsEl, onSelect) {
			if (!input || !resultsEl) {
				return;
			}
			var timer = null;

			function render(items) {
				resultsEl.innerHTML = '';
				if (!items.length) {
					var empty = document.createElement('li');
					empty.className = 'rsn-search__empty';
					empty.textContent = i18n.noResults || '';
					resultsEl.appendChild(empty);
					resultsEl.hidden = false;
					return;
				}
				items.forEach(function (item) {
					var li = document.createElement('li');
					var strong = document.createElement('strong');
					strong.textContent = item.title || '#' + item.id;
					var small = document.createElement('small');
					small.textContent = item.date || '';
					li.appendChild(strong);
					li.appendChild(small);
					li.addEventListener('click', function () {
						onSelect(item);
						resultsEl.hidden = true;
						input.value = item.title || '#' + item.id;
					});
					resultsEl.appendChild(li);
				});
				resultsEl.hidden = false;
			}

			input.addEventListener('input', function () {
				clearTimeout(timer);
				var term = input.value.trim();
				if (term.length < 2) {
					resultsEl.hidden = true;
					return;
				}
				timer = setTimeout(function () {
					ajax('resanyar_search_posts', { s: term })
						.then(function (result) {
							if (result && result.success) {
								render(result.data.items || []);
							}
						})
						.catch(function () {});
				}, 300);
			});

			document.addEventListener('click', function (event) {
				if (!resultsEl.contains(event.target) && event.target !== input) {
					resultsEl.hidden = true;
				}
			});
		}

		function runPreview() {
			if (!previewPostInput || !previewPostInput.value) {
				return;
			}
			previewBtn.disabled = true;
			ajax('resanyar_preview', {
				post_id: previewPostInput.value,
				template: textarea ? textarea.value : '',
				site_type: currentType,
				emoji: JSON.stringify(collectEmoji())
			})
				.then(function (result) {
					if (!result || !result.success) {
						return;
					}
					var d = result.data;
					if (previewCaption) {
						previewCaption.textContent = d.caption || '';
					}
					if (previewLength) {
						previewLength.textContent = 'طول پیام: ' + Number(d.length || 0).toLocaleString('fa-IR') + ' نویسه';
					}
					if (previewImage) {
						if (d.image_url) {
							previewImage.style.backgroundImage = 'url("' + String(d.image_url).replace(/"/g, '\\"') + '")';
							previewImage.hidden = false;
						} else {
							previewImage.hidden = true;
							previewImage.style.backgroundImage = '';
						}
					}
				})
				.catch(function () {})
				.then(function () {
					previewBtn.disabled = false;
				});
		}

		bindSearch(searchInput, searchResults, function (item) {
			if (previewPostInput) {
				previewPostInput.value = item.id;
			}
			runPreview();
		});

		if (previewBtn) {
			previewBtn.addEventListener('click', function () {
				if (previewPostInput && previewPostInput.value) {
					runPreview();
				}
			});
		}
	}

	/* ---------------------------------------------------------------
	 * Test send
	 * ------------------------------------------------------------- */
	function initTest() {
		var page = $('[data-test-search]');
		if (!page) {
			return;
		}

		var postInput = $('[data-test-post]');
		var selectedLabel = $('[data-test-selected-post]');
		var searchInput = $('[data-test-search]');
		var searchResults = $('[data-test-results]');
		var sendBtn = $('[data-test-send]');
		var spinner = $('[data-test-spinner]');
		var outputCard = $('[data-test-results-card]');
		var output = $('[data-test-output]');
		var timer = null;

		function renderResults(items) {
			searchResults.innerHTML = '';
			if (!items.length) {
				var li = document.createElement('li');
				li.className = 'rsn-search__empty';
				li.textContent = i18n.noResults || '';
				searchResults.appendChild(li);
				searchResults.hidden = false;
				return;
			}
			items.forEach(function (item) {
				var li = document.createElement('li');
				var strong = document.createElement('strong');
				strong.textContent = item.title || '#' + item.id;
				var small = document.createElement('small');
				small.textContent = item.date || '';
				li.appendChild(strong);
				li.appendChild(small);
				li.addEventListener('click', function () {
					var title = item.title || '#' + item.id;
					postInput.value = item.id;
					searchInput.value = title;
					searchResults.hidden = true;
					if (selectedLabel) {
						selectedLabel.textContent = 'مطلب انتخاب‌شده: ' + title;
						selectedLabel.hidden = false;
					}
				});
				searchResults.appendChild(li);
			});
			searchResults.hidden = false;
		}

		searchInput.addEventListener('input', function () {
			clearTimeout(timer);
			var term = searchInput.value.trim();
			if (term.length < 2) {
				searchResults.hidden = true;
				return;
			}
			timer = setTimeout(function () {
				ajax('resanyar_search_posts', { s: term })
					.then(function (result) {
						if (result && result.success) {
							renderResults(result.data.items || []);
						}
					})
					.catch(function () {});
			}, 300);
		});

		document.addEventListener('click', function (event) {
			if (!searchResults.contains(event.target) && event.target !== searchInput) {
				searchResults.hidden = true;
			}
		});

		function renderOutput(rows) {
			output.innerHTML = '';
			rows.forEach(function (row) {
				var div = document.createElement('div');
				div.className = 'rsn-result ' + (row.success ? 'rsn-result--ok' : 'rsn-result--err');
				var body = document.createElement('div');
				body.className = 'rsn-result__body';
				var strong = document.createElement('strong');
				strong.textContent = row.name || '';
				var span = document.createElement('span');
				span.textContent = row.success ? (row.message || '') : (row.error || row.message || '');
				body.appendChild(strong);
				body.appendChild(span);
				div.appendChild(body);
				output.appendChild(div);
			});
			if (outputCard) {
				outputCard.hidden = false;
			}
		}

		if (sendBtn) {
			sendBtn.addEventListener('click', function () {
				var postId = postInput ? postInput.value : '';
				var platforms = $all('.rsn-test-platform:checked').map(function (el) {
					return el.value;
				});

				if (!postId) {
					renderOutput([{ success: false, name: 'انتخاب مطلب', error: i18n.selectPost || '' }]);
					return;
				}
				if (!platforms.length) {
					renderOutput([{ success: false, name: 'انتخاب پلتفرم', error: 'دست‌کم یک پلتفرم را انتخاب کنید.' }]);
					return;
				}

				sendBtn.disabled = true;
				sendBtn.textContent = i18n.working || '…';
				if (spinner) {
					spinner.hidden = false;
				}

				var rows = [];
				var chain = Promise.resolve();

				platforms.forEach(function (platform) {
					chain = chain.then(function () {
						return ajax('resanyar_test_send', { post_id: postId, platform: platform })
							.then(function (result) {
								if (result && result.success) {
									rows.push({
										success: true,
										name: labelFor(platform),
										message: result.data.message || ''
									});
								} else {
									rows.push({
										success: false,
										name: labelFor(platform),
										error: errorMessage(result)
									});
								}
							})
							.catch(function (err) {
								rows.push({ success: false, name: labelFor(platform), error: err.message });
							});
					});
				});

				chain.then(function () {
					renderOutput(rows);
					sendBtn.disabled = false;
					sendBtn.textContent = 'ارسال پیام آزمایشی';
					if (spinner) {
						spinner.hidden = true;
					}
				});
			});
		}

		function labelFor(platform) {
			var input = $('.rsn-test-platform[value="' + platform + '"]');
			if (!input) {
				return platform;
			}
			var card = input.closest('.rsn-check--card');
			var strong = card ? $('strong', card) : null;
			return strong ? strong.textContent : platform;
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		initMetabox();
		initChecks();
		initPlatforms();
		initTemplate();
		initTest();
	});
})();
