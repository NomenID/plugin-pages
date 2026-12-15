/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

// 分类标题里的链接照常跳转，点箭头或标题空白处才展开收起

// 左右侧栏折叠；状态记在 cookie 里，服务端下次直接渲染成折叠态，刷新不闪
document.documentElement.classList.add('docs-js');

(function () {
    var layout = document.querySelector('.docs-layout');
    if (!layout) {
        return;
    }

    var buttons = layout.querySelectorAll('[data-pane]');
    var base = layout.getAttribute('data-docs-base') || '/';
    var prefix = 'docs-layout--';
    var suffix = '-hidden';

    function save() {
        var hidden = [];
        if (layout.classList.contains(prefix + 'nav' + suffix)) {
            hidden.push('nav');
        }
        if (layout.classList.contains(prefix + 'toc' + suffix)) {
            hidden.push('toc');
        }

        document.cookie = 'nomen_docs_panes=' + hidden.join('-')
            + ';path=' + base + ';max-age=31536000;SameSite=Lax';
    }

    buttons.forEach(function (button) {
        button.addEventListener('click', function () {
            var pane = button.getAttribute('data-pane');
            var hidden = !layout.classList.contains(prefix + pane + suffix);

            layout.classList.toggle(prefix + pane + suffix, hidden);
            buttons.forEach(function (other) {
                if (other.getAttribute('data-pane') === pane) {
                    other.setAttribute('aria-expanded', hidden ? 'false' : 'true');
                }
            });

            save();
        });
    });
})();

// 手机宽度下章节默认收起：首段留在外面，点标题展开。
(function () {
    var body = document.querySelector('.docs-body');
    if (!body) {
        return;
    }

    var query = window.matchMedia ? window.matchMedia('(max-width: 860px)') : null;

    function isMobile() {
        return query ? query.matches : window.innerWidth <= 860;
    }

    function setCollapsed(section, collapsed) {
        var panel = section.querySelector('.docs-section__body');
        var button = section.querySelector('.docs-section__toggle');
        if (!panel) {
            return;
        }

        section.classList.toggle('docs-section--collapsed', collapsed);
        panel.hidden = collapsed ? 'until-found' : false;
        if (button) {
            button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        }
    }

    function hashTarget() {
        var hash = window.location.hash;
        if (!hash || hash.length < 2) {
            return null;
        }
        try {
            return document.getElementById(decodeURIComponent(hash.slice(1)));
        } catch (e) {
            return document.getElementById(hash.slice(1));
        }
    }

    function expandTarget(target) {
        if (!target) {
            return;
        }
        body.querySelectorAll('.docs-section').forEach(function (section) {
            if (section.contains(target)) {
                setCollapsed(section, false);
            }
        });
    }

    function enhance() {
        body.querySelectorAll('.docs-section').forEach(function (section) {
            if (section.dataset.docsReady === '1') {
                return;
            }
            section.dataset.docsReady = '1';

            var panel = section.querySelector('.docs-section__body');
            if (panel && 'onbeforematch' in panel) {
                panel.addEventListener('beforematch', function () {
                    setCollapsed(section, false);
                });
            }
            var target = hashTarget();
            setCollapsed(section, isMobile() && !(target && section.contains(target)));
        });
    }

    function collapseForViewport() {
        var target = hashTarget();
        body.querySelectorAll('.docs-section').forEach(function (section) {
            setCollapsed(section, isMobile() && !(target && section.contains(target)));
        });
    }

    body.addEventListener('click', function (event) {
        if (!event.target || !event.target.closest) {
            return;
        }

        var toggle = event.target.closest('.docs-section__toggle');
        if (toggle && body.contains(toggle)) {
            var toggleSection = toggle.closest('.docs-section');
            var togglePanel = toggleSection ? toggleSection.querySelector('.docs-section__body') : null;
            if (togglePanel) {
                setCollapsed(toggleSection, !togglePanel.hidden);
            }
            return;
        }

        if (!isMobile() || event.target.closest('a')) {
            return;
        }
        var heading = event.target.closest('.docs-section__head h2');
        if (!heading) {
            return;
        }
        var section = heading.closest('.docs-section');
        var panel = section ? section.querySelector('.docs-section__body') : null;
        if (panel) {
            setCollapsed(section, !panel.hidden);
        }
    });

    enhance();
    collapseForViewport();

    window.addEventListener('hashchange', function () {
        expandTarget(hashTarget());
    });

    document.addEventListener('docs:chunks-loaded', function () {
        enhance();
        expandTarget(hashTarget());
    });

    document.addEventListener('docs:reveal', function (event) {
        var id = event.detail && event.detail.id;
        if (id) {
            expandTarget(document.getElementById(id));
        }
    });

    if (query) {
        var onChange = function () {
            collapseForViewport();
        };
        if (query.addEventListener) {
            query.addEventListener('change', onChange);
        } else if (query.addListener) {
            query.addListener(onChange);
        }
    }
})();

// 右侧目录跟随滚动高亮当前章节
(function () {
    var toc = document.querySelector('.docs-toc__list');
    var body = document.querySelector('.docs-body');
    if (!toc || !body) {
        return;
    }

    var links = Array.prototype.slice.call(toc.querySelectorAll('a[href^="#"]'));
    if (!links.length) {
        return;
    }

    var byId = {};
    links.forEach(function (link) {
        byId[link.getAttribute('href').slice(1)] = link;
    });

    var headings = Array.prototype.slice.call(body.querySelectorAll('h2[id], h3[id]'));
    var ticking = false;

    function update() {
        ticking = false;
        headings = Array.prototype.slice.call(body.querySelectorAll('h2[id], h3[id]'));
        var current = null;
        headings.forEach(function (heading) {
            if (heading.getBoundingClientRect().top <= 100) {
                current = heading;
            }
        });

        links.forEach(function (link) {
            link.classList.remove('is-active');
            link.removeAttribute('aria-current');
        });

        if (current && byId[current.id]) {
            byId[current.id].classList.add('is-active');
            byId[current.id].setAttribute('aria-current', 'location');
        }
    }

    function request() {
        if (ticking) {
            return;
        }
        ticking = true;
        window.requestAnimationFrame(update);
    }

    window.addEventListener('scroll', request, { passive: true });
    window.addEventListener('resize', request);
    document.addEventListener('docs:chunks-loaded', request);
    update();
})();

// 长文档按块加载：滚到页尾附近时取下一块；锚点指向还没加载的章节时先取到再跳
(function () {
    var body = document.querySelector('.docs-body[data-docs-chunks]');
    if (!body) {
        return;
    }

    var url = body.getAttribute('data-chunk-url') || '';
    if (!url) {
        return;
    }

    var next = parseInt(body.getAttribute('data-chunk-next') || '', 10);
    if (!next || next < 0) {
        next = 1;
    }
    var sentinel = body.querySelector('.docs-chunk-sentinel');
    var pending = null;
    var observer = null;

    function setLoading(on) {
        if (sentinel) {
            sentinel.classList.toggle('is-loading', on);
            sentinel.setAttribute('aria-hidden', on ? 'false' : 'true');
        }
    }

    function notifyLoaded() {
        var event;
        try {
            event = new CustomEvent('docs:chunks-loaded', { bubbles: true });
        } catch (e) {
            event = document.createEvent('Event');
            event.initEvent('docs:chunks-loaded', true, true);
        }
        document.dispatchEvent(event);
    }

    function notifyReveal(id) {
        var detail = { id: id };
        var event;
        try {
            event = new CustomEvent('docs:reveal', { detail: detail });
        } catch (e) {
            event = document.createEvent('CustomEvent');
            event.initCustomEvent('docs:reveal', true, false, detail);
        }
        document.dispatchEvent(event);
    }

    function appendHtml(html) {
        var template = document.createElement('template');
        template.innerHTML = html;
        Array.prototype.forEach.call(template.content.children, function (node, index) {
            node.classList.add('docs-chunk-enter');
            if (index > 0 && index < 4) {
                node.style.setProperty('--docs-chunk-delay', (index * 35) + 'ms');
            }
        });
        if (sentinel) {
            body.insertBefore(template.content, sentinel);
        } else {
            body.appendChild(template.content);
        }
    }

    function load() {
        if (next === null || next === undefined) {
            return Promise.resolve(false);
        }
        if (pending) {
            return pending;
        }

        var index = next;
        setLoading(true);
        pending = fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'chunk=' + index, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('chunk ' + response.status);
                }
                return response.json();
            })
            .then(function (data) {
                if (!data || typeof data.html !== 'string') {
                    throw new Error('invalid chunk');
                }
                appendHtml(data.html);
                next = typeof data.next === 'number' ? data.next : null;
                body.setAttribute('data-chunk-next', next === null ? '' : String(next));
                pending = null;
                setLoading(false);
                if (next === null && sentinel) {
                    if (observer) {
                        observer.disconnect();
                    }
                    sentinel.remove();
                    sentinel = null;
                }
                notifyLoaded();

                return true;
            })
            .catch(function () {
                pending = null;
                setLoading(false);

                return false;
            });

        return pending;
    }

    function decodeId(hash) {
        if (!hash || hash.length < 2) {
            return '';
        }
        try {
            return decodeURIComponent(hash.slice(1));
        } catch (e) {
            return hash.slice(1);
        }
    }

    function revealTarget(id) {
        var target = document.getElementById(id);
        if (!target) {
            return;
        }
        notifyReveal(id);
        target.scrollIntoView();
    }

    function ensureTarget(id) {
        var target = document.getElementById(id);
        if (target) {
            return Promise.resolve(target);
        }
        if (next === null) {
            return Promise.resolve(null);
        }

        return load().then(function (ok) {
            if (!ok) {
                return null;
            }

            return ensureTarget(id);
        });
    }

    function nearSentinel() {
        if (!sentinel) {
            return false;
        }

        return sentinel.getBoundingClientRect().top < window.innerHeight + 600;
    }

    function loadWhileNear() {
        if (next === null || !nearSentinel()) {
            return;
        }
        load().then(function (ok) {
            if (ok) {
                loadWhileNear();
            }
        });
    }

    function revealHash() {
        var id = decodeId(window.location.hash);
        if (!id || document.getElementById(id)) {
            return;
        }
        ensureTarget(id).then(function (target) {
            if (target) {
                revealTarget(id);
            }
        });
    }

    document.addEventListener('click', function (event) {
        var link = event.target && event.target.closest ? event.target.closest('a[href^="#"]') : null;
        if (!link) {
            return;
        }
        var href = link.getAttribute('href');
        var id = decodeId(href);
        if (!id || document.getElementById(id)) {
            return;
        }

        event.preventDefault();
        ensureTarget(id).then(function (target) {
            if (!target) {
                window.location.hash = href;
                return;
            }
            if (window.history && window.history.pushState) {
                window.history.pushState(null, '', href);
            } else {
                window.location.hash = href;
            }
            revealTarget(id);
        });
    });

    window.addEventListener('hashchange', revealHash);

    if (sentinel) {
        if ('IntersectionObserver' in window) {
            observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        loadWhileNear();
                    }
                });
            }, { rootMargin: '600px 0px' });
            observer.observe(sentinel);
        }
        window.addEventListener('scroll', loadWhileNear, { passive: true });
        loadWhileNear();
    }
    revealHash();
})();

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
