/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

(function () {
    function init() {
        var form = document.getElementById('docs-nav-form');
        var rows = document.getElementById('docs-nav-rows');
        var hidden = document.getElementById('docs-nav-items');
        var flag = document.getElementById('docs-nav-js');
        var template = document.getElementById('docs-nav-row-template');
        var fallback = document.querySelector('[data-nav-fallback]');

        if (!form || !rows || !hidden || !flag || !template) {
            return;
        }
        if (form.dataset.navReady === '1') {
            return;
        }
        form.dataset.navReady = '1';

    var items = [];
    try {
        items = JSON.parse(hidden.value || '[]');
    } catch (e) {
        items = [];
    }
    if (!Array.isArray(items)) {
        items = [];
    }

    function makeRow(item) {
        var node = template.content.firstElementChild.cloneNode(true);
        node.querySelector('[data-nav-label]').value = item && item.label ? item.label : '';
        node.querySelector('[data-nav-href]').value = item && item.href ? item.href : '';
        return node;
    }

    function collect() {
        var out = [];
        rows.querySelectorAll('.docs-nav-editor__row').forEach(function (row) {
            var label = row.querySelector('[data-nav-label]').value.trim();
            var href = row.querySelector('[data-nav-href]').value.trim();
            if (label !== '' && href !== '') {
                out.push({ label: label, href: href });
            }
        });
        return out;
    }

    function sync() {
        hidden.value = JSON.stringify(collect());
    }

    function render() {
        rows.textContent = '';
        items.forEach(function (item) {
            rows.appendChild(makeRow(item));
        });
        sync();
    }

    function move(row, offset) {
        var list = Array.prototype.slice.call(rows.children);
        var index = list.indexOf(row);
        var next = index + offset;
        if (index < 0 || next < 0 || next >= list.length) {
            return;
        }
        if (offset < 0) {
            rows.insertBefore(row, list[next]);
        } else {
            rows.insertBefore(list[next], row);
        }
        sync();
        row.querySelector('[data-nav-label]').focus();
    }

    rows.addEventListener('click', function (event) {
        var button = event.target.closest('button');
        if (!button) {
            return;
        }
        var row = button.closest('.docs-nav-editor__row');
        if (!row) {
            return;
        }
        if (button.hasAttribute('data-nav-up')) {
            move(row, -1);
        } else if (button.hasAttribute('data-nav-down')) {
            move(row, 1);
        } else if (button.hasAttribute('data-nav-remove')) {
            row.remove();
            sync();
        }
    });

    rows.addEventListener('input', sync);

    var add = document.getElementById('docs-nav-add');
    if (add) {
        add.addEventListener('click', function () {
            var row = makeRow({});
            rows.appendChild(row);
            sync();
            row.querySelector('[data-nav-label]').focus();
        });
    }

    form.addEventListener('submit', function () {
        flag.value = '1';
        sync();
    });

    var find = document.getElementById('docs-nav-find');
    var findResults = document.getElementById('docs-nav-find-results');
    var lastHref = null;

    rows.addEventListener('focusin', function (event) {
        if (event.target && event.target.matches('[data-nav-href]')) {
            lastHref = event.target;
        }
    });

    function insertPage(page) {
        var href = lastHref;
        var row = href ? href.closest('.docs-nav-editor__row') : null;
        if (!row) {
            row = makeRow({});
            rows.appendChild(row);
            href = row.querySelector('[data-nav-href]');
        }

        href.value = page.slug;
        var label = row.querySelector('[data-nav-label]');
        if (label && label.value.trim() === '') {
            label.value = page.title;
        }
        href.dispatchEvent(new Event('input', { bubbles: true }));
        lastHref = href;
        find.value = '';
        findResults.hidden = true;
        href.focus();
    }

    function showResults(pages) {
        if (!findResults) {
            return;
        }
        findResults.textContent = '';
        if (!pages.length) {
            var empty = document.createElement('p');
            empty.className = 'a-hint';
            empty.textContent = 'No pages match that search.';
            findResults.appendChild(empty);
        } else {
            pages.forEach(function (page) {
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'docs-nav-find__item';
                var title = document.createElement('span');
                title.className = 'docs-nav-find__title';
                title.textContent = page.title;
                var slug = document.createElement('code');
                slug.textContent = page.slug;
                button.appendChild(title);
                button.appendChild(slug);
                button.addEventListener('click', function () {
                    insertPage(page);
                });
                findResults.appendChild(button);
            });
        }
        findResults.hidden = false;
    }

    if (find && findResults && find.dataset.searchUrl) {
        var timer = null;
        var seq = 0;

        find.addEventListener('input', function () {
            clearTimeout(timer);
            var q = find.value.trim();
            if (q === '') {
                findResults.hidden = true;
                return;
            }

            timer = setTimeout(function () {
                var current = ++seq;
                fetch(find.dataset.searchUrl + '?q=' + encodeURIComponent(q), {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' }
                })
                    .then(function (response) { return response.json(); })
                    .then(function (data) {
                        if (current !== seq) {
                            return;
                        }
                        showResults(Array.isArray(data.pages) ? data.pages : []);
                    })
                    .catch(function () {
                        findResults.hidden = true;
                    });
            }, 200);
        });
    }

    flag.value = '1';
    if (fallback) {
        fallback.hidden = true;
        var label = document.querySelector('label[for="' + fallback.id + '"]');
        if (label) {
            label.hidden = true;
        }
        var hint = fallback.parentNode ? fallback.parentNode.querySelector('.a-hint') : null;
        if (hint) {
            hint.hidden = true;
        }
    }
    render();
    }

    document.addEventListener('DOMContentLoaded', init);
    window.addEventListener('nomen:app-ready', init);

    var observer = new MutationObserver(function () {
        init();
    });
    observer.observe(document.documentElement, { childList: true, subtree: true });
})();
