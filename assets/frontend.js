(function () {
  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        if (k === 'class') node.className = attrs[k];
        else if (k === 'text') node.textContent = attrs[k];
        else node.setAttribute(k, attrs[k]);
      });
    }
    (children || []).forEach(function (c) {
      if (c === null || c === undefined) return;
      if (typeof c === 'string') node.appendChild(document.createTextNode(c));
      else node.appendChild(c);
    });
    return node;
  }

  function fmtBytes(bytes) {
    if (!bytes || bytes <= 0) return '';
    var units = ['B', 'KB', 'MB', 'GB', 'TB'];
    var i = 0;
    var n = bytes;
    while (n >= 1024 && i < units.length - 1) {
      n /= 1024;
      i++;
    }
    return (i === 0 ? n : n.toFixed(1)) + ' ' + units[i];
  }

  function getExtension(name) {
    if (!name) return '';
    var idx = name.lastIndexOf('.');
    if (idx === -1) return '';
    return name.substring(idx + 1).toLowerCase();
  }

  function iconFileFor(item) {
    if (item && item.isFolder) return 'folder.svg';

    var mime = (item && item.mimeType) ? String(item.mimeType) : '';
    if (mime === 'application/pdf') return 'pdf.svg';

    if (mime === 'application/vnd.google-apps.document') return 'word.svg';
    if (mime === 'application/vnd.google-apps.spreadsheet') return 'excel.svg';
    if (mime === 'application/vnd.google-apps.presentation') return 'powerpoint.svg';

    var ext = getExtension(item && item.name);
    if (ext === 'pdf') return 'pdf.svg';

    if (ext === 'doc' || ext === 'docx' || ext === 'odt' || ext === 'rtf') return 'word.svg';
    if (ext === 'xls' || ext === 'xlsx' || ext === 'ods' || ext === 'csv') return 'excel.svg';
    if (ext === 'ppt' || ext === 'pptx' || ext === 'odp') return 'powerpoint.svg';

    if (ext === 'txt' || ext === 'md' || ext === 'log' || ext === 'json' || ext === 'xml' || ext === 'yaml' || ext === 'yml' || ext === 'html' || ext === 'htm') return 'text.svg';
    if (ext === 'zip' || ext === 'rar' || ext === '7z' || ext === 'tar' || ext === 'gz') return 'zip.svg';

    if (ext === 'jpg' || ext === 'jpeg' || ext === 'png' || ext === 'gif' || ext === 'webp' || ext === 'svg' || ext === 'bmp' || ext === 'tif' || ext === 'tiff') return 'image.svg';
    if (ext === 'mp3' || ext === 'wav' || ext === 'm4a' || ext === 'ogg' || ext === 'flac') return 'audio.svg';
    if (ext === 'mp4' || ext === 'mov' || ext === 'avi' || ext === 'mkv' || ext === 'webm') return 'video.svg';

    return 'file.svg';
  }

  function iconUrlFor(item) {
    var base = (window.SGDL_DATA && window.SGDL_DATA.iconBaseUrl) ? window.SGDL_DATA.iconBaseUrl : '';
    return base + iconFileFor(item);
  }

  function apiFetch(path) {
    var headers = {};
    if (window.SGDL_DATA && window.SGDL_DATA.nonce) {
      headers['X-WP-Nonce'] = window.SGDL_DATA.nonce;
    }
    return fetch(path, { headers: headers }).then(function (r) {
      return r.json().then(function (j) {
        return { ok: r.ok, status: r.status, json: j };
      });
    });
  }

  function safeJsonStringify(v) {
    try {
      return JSON.stringify(v);
    } catch (e) {
      return '';
    }
  }

  function buildAll() {
    var roots = document.querySelectorAll('.sgdl[data-library-id]');
    if (!roots || roots.length === 0 || !window.SGDL_DATA) return;

    function mount(root) {
      var libraryId = root.getAttribute('data-library-id');
      if (!libraryId) return;

      var STR = {};
      var stringsAttr = root.getAttribute('data-strings') || '';
      if (stringsAttr) {
        try {
          STR = JSON.parse(stringsAttr) || {};
        } catch (e) {
          STR = {};
        }
      }
      if ((!STR || typeof STR !== 'object') && window.SGDL_DATA && window.SGDL_DATA.strings) {
        STR = window.SGDL_DATA.strings;
      }

      function t(key, fallback) {
        if (STR && Object.prototype.hasOwnProperty.call(STR, key) && STR[key] !== null && STR[key] !== undefined && String(STR[key]) !== '') {
          return String(STR[key]);
        }
        return fallback;
      }

      var hideOpen = root.getAttribute('data-hide-open') === '1';
      var hideDownload = root.getAttribute('data-hide-download') === '1';
      var removeHeader = root.getAttribute('data-remove-header') === '1';
      var useThumbnails = root.getAttribute('data-use-thumbnails') === '1';
      var rootLabel = root.getAttribute('data-root-label') || '';

      var stack = []; // {name, ref}
      var currentItems = [];

      var crumbs = el('div', { class: 'sgdl__crumbs' });
      var searchInput = el('input', { type: 'search', placeholder: t('searchPlaceholder', 'Search…') });
      var searchBtn = el('button', { type: 'button', class: 'sgdl__btn', text: t('search', 'Search') });
      var clearBtn = el('button', { type: 'button', class: 'sgdl__btn', text: t('clear', 'Clear') });
      var table = el('table', { class: 'sgdl__table' });
      var msg = el('div', { class: 'sgdl__muted', text: '' });

      function renderCrumbs() {
        if (removeHeader) return;
        crumbs.innerHTML = '';
        var home = el('a', { href: '#', text: rootLabel || t('root', 'Root') });
        home.addEventListener('click', function (e) {
          e.preventDefault();
          stack = [];
          searchInput.value = '';
          loadChildren(null);
        });
        crumbs.appendChild(home);

        stack.forEach(function (c, idx) {
          crumbs.appendChild(el('span', { class: 'sgdl__muted', text: ' / ' }));
          var a = el('a', { href: '#', text: c.name || t('folder', 'Folder') });
          a.addEventListener('click', function (e) {
            e.preventDefault();
            stack = stack.slice(0, idx + 1);
            searchInput.value = '';
            loadChildren(c.ref);
          });
          crumbs.appendChild(a);
        });
      }

      function renderTable(items) {
        table.innerHTML = '';
        if (!removeHeader) {
          var thead = el('thead');
          thead.appendChild(
            el('tr', null, [
              el('th', { class: 'sgdl__icon-cell', text: '' }),
              el('th', { text: t('name', 'Name') }),
              el('th', { text: t('modified', 'Modified') }),
              el('th', { text: t('size', 'Size') }),
              el('th', { text: t('actions', 'Actions') })
            ])
          );
          table.appendChild(thead);
        }

        var tbody = el('tbody');
        if (!items || items.length === 0) {
          tbody.appendChild(
            el('tr', null, [
              el('td'),
              el('td', { class: 'sgdl__muted', text: t('noItemsFound', 'No items found.') }),
              el('td'),
              el('td'),
              el('td')
            ])
          );
        } else {
          items.forEach(function (it) {
            var useThumb = useThumbnails && !it.isFolder && it.thumbnailUrl;
            var iconSrc = useThumb ? String(it.thumbnailUrl) : iconUrlFor(it);
            var iconImg = el('img', { class: useThumb ? 'sgdl__icon sgdl__icon--thumb' : 'sgdl__icon', src: iconSrc, alt: '' });
            iconImg.addEventListener('error', function () {
              if (useThumb) {
                useThumb = false;
                iconImg.className = 'sgdl__icon';
                iconImg.src = iconUrlFor(it);
                return;
              }

              var base = (window.SGDL_DATA && window.SGDL_DATA.iconBaseUrl) ? window.SGDL_DATA.iconBaseUrl : '';
              if (base && iconImg.src !== base + 'file.svg') {
                iconImg.src = base + 'file.svg';
              }
            });

            var nameCell;
            if (it.isFolder) {
              var a = el('a', { href: '#', text: it.name });
              a.addEventListener('click', function (e) {
                e.preventDefault();
                stack.push({ name: it.name, ref: it.ref });
                searchInput.value = '';
                loadChildren(it.ref);
              });
              nameCell = a;
            } else {
              nameCell = el('span', { text: it.name });
            }

            var actions = el('div');
            if (!it.isFolder) {
              if (!hideOpen) {
                var openBtn = el('a', { class: 'sgdl__btn', href: '#', text: t('open', 'Open') });
                openBtn.addEventListener('click', function (e) {
                  e.preventDefault();
                  if (it.webUrl) {
                    window.open(it.webUrl, '_blank', 'noopener');
                    return;
                  }
                  apiFetch(window.SGDL_DATA.restUrl + '/library/' + libraryId + '/open?ref=' + encodeURIComponent(it.ref))
                    .then(function (res) {
                      if (res.ok && res.json && res.json.redirect) window.open(res.json.redirect, '_blank', 'noopener');
                    });
                });
                actions.appendChild(openBtn);
              }

              if (!hideDownload) {
                var dlBtn = el('a', { class: 'sgdl__btn', href: '#', text: t('download', 'Download') });
                dlBtn.addEventListener('click', function (e) {
                  e.preventDefault();
                  apiFetch(window.SGDL_DATA.restUrl + '/library/' + libraryId + '/download?ref=' + encodeURIComponent(it.ref))
                    .then(function (res) {
                      if (res.ok && res.json && res.json.redirect) window.location.href = res.json.redirect;
                    });
                });
                actions.appendChild(dlBtn);
              }
            } else {
              actions.appendChild(el('span', { class: 'sgdl__muted', text: '' }));
            }

            tbody.appendChild(
              el('tr', null, [
                el('td', { class: 'sgdl__icon-cell' }, [iconImg]),
                el('td', null, [nameCell]),
                el('td', { class: 'sgdl__muted', text: it.modified ? it.modified.substring(0, 10) : '' }),
                el('td', { class: 'sgdl__muted', text: it.isFolder ? '' : fmtBytes(it.size) }),
                el('td', null, [actions])
              ])
            );
          });
        }

        table.appendChild(tbody);
      }

      function showError(text) {
        root.innerHTML = '';
        root.appendChild(el('div', { class: 'sgdl__error', text: text }));
      }

      function loadChildren(ref) {
        renderCrumbs();
        msg.textContent = t('loading', 'Loading…');
        renderTable([]);

        var url = window.SGDL_DATA.restUrl + '/library/' + libraryId + '/children';
        if (ref) {
          url += '?ref=' + encodeURIComponent(ref);
        }

        apiFetch(url).then(function (res) {
          if (!res.ok) {
            var detail = res && res.json ? safeJsonStringify(res.json) : '';
            showError(t('failedToLoadItemsHttp', 'Failed to load items. HTTP {status}{detail}')
              .replace('{status}', String(res.status))
              .replace('{detail}', detail ? ' ' + detail : '')
            );
            return;
          }
          currentItems = (res.json && res.json.items) ? res.json.items : [];
          msg.textContent = '';
          renderCrumbs();
          renderTable(currentItems);
        }).catch(function () {
          showError(t('failedToLoadItems', 'Failed to load items.'));
        });
      }

      function doSearch() {
        var q = (searchInput.value || '').trim();
        if (!q) {
          loadChildren(stack.length ? stack[stack.length - 1].ref : null);
          return;
        }

        renderCrumbs();
        msg.textContent = t('searching', 'Searching…');
        renderTable([]);

        var url = window.SGDL_DATA.restUrl + '/library/' + libraryId + '/search?q=' + encodeURIComponent(q);
        apiFetch(url).then(function (res) {
          if (!res.ok) {
            var detail = res && res.json ? safeJsonStringify(res.json) : '';
            showError(t('searchFailedHttp', 'Search failed. HTTP {status}{detail}')
              .replace('{status}', String(res.status))
              .replace('{detail}', detail ? ' ' + detail : '')
            );
            return;
          }
          currentItems = (res.json && res.json.items) ? res.json.items : [];
          msg.textContent = '';
          renderCrumbs();
          renderTable(currentItems);
        }).catch(function () {
          showError(t('searchFailed', 'Search failed.'));
        });
      }

      var bar = el('div', { class: 'sgdl__bar' }, [
        crumbs,
        el('div', { class: 'sgdl__search' }, [
          searchInput,
          searchBtn,
          clearBtn
        ])
      ]);

      searchBtn.addEventListener('click', doSearch);
      clearBtn.addEventListener('click', function () {
        searchInput.value = '';
        loadChildren(stack.length ? stack[stack.length - 1].ref : null);
      });
      searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          doSearch();
        }
      });

      root.innerHTML = '';
      if (!removeHeader) {
        root.appendChild(bar);
      }
      root.appendChild(msg);
      root.appendChild(table);

      loadChildren(null);
    }

    Array.prototype.forEach.call(roots, function (r) {
      mount(r);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', buildAll);
  } else {
    buildAll();
  }
})();
