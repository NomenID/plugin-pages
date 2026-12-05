/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

// 有 JS 时目录标题只负责展开收起，链接留给爬虫和「新标签页打开」
document.querySelectorAll('.docs-nav summary > a').forEach(function (link) {
    link.addEventListener('click', function (event) {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        var details = link.closest('details');
        if (!details) {
            return;
        }

        event.preventDefault();
        details.open = !details.open;
    });
});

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

// 手机宽度下章节默认收起，和 MediaWiki 的移动端一样：首段留在外面，点标题展开。
(function () {
    var body = document.querySelector('.docs-body');
    if (!body) {
        return;
    }

    var sections = Array.prototype.slice.call(body.querySelectorAll('.docs-section'));
    if (!sections.length) {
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

    function collapseForViewport() {
        var target = hashTarget();
        sections.forEach(function (section) {
            var containsTarget = target && section.contains(target);
            setCollapsed(section, isMobile() && !containsTarget);
        });
    }

    sections.forEach(function (section) {
        var button = section.querySelector('.docs-section__toggle');
        if (!button) {
            return;
        }

        var heading = section.querySelector('.docs-section__head h2');
        if (heading) {
            heading.addEventListener('click', function (event) {
                if (!isMobile() || event.target.closest('a')) {
                    return;
                }
                var panel = section.querySelector('.docs-section__body');
                setCollapsed(section, panel ? !panel.hidden : true);
            });
        }

        button.addEventListener('click', function () {
            var panel = section.querySelector('.docs-section__body');
            setCollapsed(section, panel ? !panel.hidden : true);
        });

        var panel = section.querySelector('.docs-section__body');
        if (panel && 'onbeforematch' in panel) {
            panel.addEventListener('beforematch', function () {
                setCollapsed(section, false);
            });
        }
    });

    collapseForViewport();

    window.addEventListener('hashchange', function () {
        var target = hashTarget();
        if (!target) {
            return;
        }
        sections.forEach(function (section) {
            if (section.contains(target)) {
                setCollapsed(section, false);
            }
        });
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
    if (!headings.length) {
        return;
    }

    var ticking = false;

    function update() {
        ticking = false;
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
    update();
})();
