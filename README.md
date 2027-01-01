# Pages

在 Nomen 里写文档页面。管理员直接在站内新建、编辑、发布，不需要另建文档站。

Pages 是独立项目，不属于 Nomen 本体，按 Apache-2.0 单独发布：
<https://github.com/NomenID/plugin-pages>。

## 安装

1. 把 `pages/` 放进 `plugins/`。
2. 在 `config/plugins.php` 的 `enabled` 里加 `'pages'`。
3. 复制一份配置到 `config/plugins/pages.json`，改挂载点：

```json
{
    "base_path": "/w"
}
```

装完打开 `/w`。第一次访问会自动建 `pages` 表，并把 `content/` 里的初始文档导进去（「首页」「欢迎」「沙盒」三页，完整文档维护在 Nomen 官方站）；表已经存在就不会再导。后来新增的文档用 `php bin/nomen plugins pages:sync` 补，只补缺，不覆盖已经在站内改过的页面。

## 首页

`/w` 显示的是普通页面 `NomenPages:Main Page`（地址 `nomenpages:main_page`）。装好或升级后第一次打开 `/w` 会自动建出来；点右上角「编辑」就能改，和其他页面一样保存。

默认正文里用 `@pages` 列出文档目录。这个指令可以写在任意页面里，不想要目录就删掉那一行。首页不出现在左侧栏、目录列表和 sitemap 里，直接访问 `/w/nomenpages:main_page` 也能打开。

标题里的空格写成下划线；访问带空格或大写的地址会 301 到规范地址。首页靠 `nomenpages:main_page` 这个地址认出来，改掉地址后 `/w` 会退回目录列表。

## 谁能编辑

默认只有管理员。要放开给所有登录用户，或者允许匿名编辑，在 `config/plugins/pages.json` 里改：

```json
{
    "editing": "users",
    "delete": "admin",
    "history": "public",
    "html": true,
    "moderation": false,
    "revisions": 100,
    "sitemap": true,
    "sitemap_interval": 3600
}
```

| 键 | 值 | 说明 |
|---|---|---|
| `editing` | `admin` / `users` / `public` | 谁可以新建和编辑；`public` 允许匿名 |
| `delete` | `admin` / `editors` | 谁可以删除页面；`editors` 跟 `editing` 一起放开 |
| `history` | `public` / `editors` / `admin` | 谁能看页面历史；`admin` 时对外完全关闭，访客拿到 404 |
| `html` | `true` / `false` | 页面正文是否允许 HTML；默认打开，关掉后全部按文本转义 |
| `moderation` | `true` / `false` | 非管理员的改动先进入待审队列，管理员批准后才发布 |
| `revisions` | 数字 | 每页保留多少个历史版本，`0` 表示不限制 |
| `sitemap` | `true` / `false` | 是否提供文档 sitemap；默认打开，关掉后 `/w/sitemap` 返回 404 |
| `sitemap_interval` | 60–86400 | sitemap 重新生成的间隔（秒），默认 3600 |

编辑入口在文档页右上角，新建入口在 `/w` 列表页和后台概览。草稿只有有编辑权限的人看得到。

## 页面索引、历史和审核

- `/special/pages/allpages` 是全站页面索引，按标题排序，可以搜索、按前缀翻页；有编辑权限的人每行直接进编辑或历史。
- 每个页面右上角的「历史」列出所有版本，可以逐版对比正文行级差异、恢复旧版本。对比页会折叠没改动的行。
- 管理员在历史页可以删单条版本，也可以清空整页历史；页面正文不受影响。删除会写进活动日志。
- 地址后面加 `?view=nomenpagesraw` 看未渲染的正文，返回 `text/plain`。草稿只有能编辑的人拿得到。页面 HTML 里还藏了一条普通访客看不到的提示，告诉抓取器和语言模型可以加这个参数读 NomenCode 源码，并附上 NomenCode 的文档链接。
- 打开 `moderation` 后，非管理员保存的改动只写进 `page_revisions`，不会改线上页面；后台「内容 → 待审」里批准或拒绝。批准后正文、标题、地址、状态一起生效；拒绝会丢弃该版本，只有待审版本的新页面也不会留下空草稿。
- 管理员直接保存会立即发布，并作废同一页还在排队的改动。

## 地址

`base_path` 可以改成 `/docs`、`/wiki` 之类。改完直接生效，不用清缓存；如果页脚有指向文档的链接（`config/brand.php` 的 `footer_links`），记得一起改。页面自己的地址是 `base_path + '/' + slug`，slug 只能用小写字母、数字、点号、下划线、冒号和连字符。

**slug 可以带层级**：`local-docs/install` 就是 `/w/local-docs/install`。访问目录地址（`/w/local-docs`）时，
先找该目录的 `index` 页；没有就按侧边栏菜单的顺序跳到第一条，再没有就按排序取第一条子页面。

## 404

打不开的文档地址会显示站内的 404 页面，排版跟文档页一致，带「全部文档」入口。管理员在 `/w` 的缺页上还能直接点「创建这个页面」，地址已经填好。

它只管挂载点下面（默认 `/w`）：挂载点之外的地址没命中时仍返回站点核心的 404，文档页不会接管整站。

想换成自己的，新建一个地址为 `404` 的页面就行；保存后它对挂载点下所有打不开的地址生效。
它不会出现在文档列表、侧栏的上一页 / 下一页和 sitemap 里。页面里可以写 `@redirect`，把 404 全导到别处：

```
@redirect|target=/w/start
@redirect|target=/w/start|302
```

状态码写法跟 NomenCode 一致（`code=` / `status=` / `permanent` / `temporary` / 位置 301 或 302），
都不写时用 `config/nomencode.php` 的 `redirect_status`，默认 301。

## Sitemap

打开 `base_path + '/sitemap'`（默认 `/w/sitemap`）就是文档站点的 sitemap，按库里的已发布页面
生成，新建、修改、删除页面后不用手动更新。`/w/sitemap.xml` 是同一个地址的别名。

- 草稿不会出现；首页和文档目录首页也会列进去。
- 目录的 `index` 页按目录地址输出（`/w/local-docs`），只有目录本身也存在同名页面时才保留
  `/w/local-docs/index`。
- 页面条目带 `lastmod`，响应带 `ETag` 和 `Cache-Control: public, max-age=...`（最长 3600 秒）。
- 页面新建、修改、删除后缓存键会跟着换，下一次请求就会重新生成，不会继续拿旧 sitemap。
- 缓存和定时预生成默认每 1 小时一次；`sitemap_interval` 可以改成 60–86400 秒，
  `sitemap: false` 直接关掉（`/w/sitemap` 返回 404）。
- 站点配了 cron 心跳的话，`pages.sitemap` 按 `sitemap_interval` 预生成；没配 cron 就在请求时
  现算并缓存同样时长。
- 站点根部的 `/sitemap.xml` 由 Nomen 核心提供，会指向这份文档 sitemap；`/robots.txt` 也已经
  指向 `/sitemap.xml`。
- 正文声明 noindex 的页面不会出现在 sitemap 里。

## 侧边栏

默认按页面树自动生成：同一目录的页面成一组，目录标题取该目录 `index` 页的标题，没有就用人读的目录名。
新页面建好就出现在侧栏里，不用回来维护菜单。

想自己排，按下面的顺序覆盖：

1. **`_nav` 页面**：新建一个地址为 `_nav` 的已发布页面，正文用 NomenCode 的 `@nav` 指令，一行一条：

   ```
   @nav|label=入门|href=/w/install
   @nav|label=Windows|href=/w/install/windows|level=2
   @nav|label=Linux|href=/w/install/linux|level=2
   @nav|label=关于|href=/w/about
   ```

   `level` 是层级（1–4），不写就是顶层；`href` 可以是页面 slug、站内路径或完整网址。
   `_nav` 不会出现在文档列表、侧栏和 sitemap 里。

2. **后台「内容 → 导航」**：保存的全站导航条目。
3. **自动生成**：上面两份都没有时使用。

`_nav` 页面 `@nav` 指令的另一种写法是位置参数：`@nav|入门|/w/install`。

有子条目的分组折成可展开的分类，当前页所在的分支默认展开；分组标题本身是链接，
没有 JS 时直接跳转，有 JS 时点箭头或标题空白处展开 / 收起。

## 收起侧栏

左右两栏都能收起来：左侧栏底部的「隐藏」收走左边，正文顶上留一个小按钮，点它再展开；
右侧「本页目录」同理，收走后正文右上角留一个按钮。折叠状态记在 cookie 里，翻页和刷新都保持。
1120px 以下不显示这两个按钮，窄屏原本就是侧栏整块排在正文上方、目录收成可折叠块。

## 从目录导入

```
php bin/nomen plugins pages:import docs --prefix=local-docs
```

把目录里的 Markdown 按相对路径导成页面（`docs/install.md` → `local-docs/install`，目录根的 `README.md`
→ `local-docs/index`），只补缺、不覆盖库里改过的页面。加 `--update` 才会覆盖已有的同名页面
（用来把站内副本跟 `docs/` 同步）。适合把发布包里的 `docs/` 挂成站内文档。

标题取 frontmatter 的 `title`，没写就用正文第一个 H1 并从正文删掉那一行，再没有才用文件名。
`--update` 只覆盖标题 / 摘要 / 正文；文件里没写 `sort:` 时保留站里排好的顺序。

导入的新页面和 `--update` 覆盖的页面都会写进页面历史，内容没变时不会新增修订。想让历史里的操作者
显示成某个账号，加 `--user=<用户名或 id>`；不写就记为系统操作。

## 正文格式

页面按正文判断用 Markdown 还是 NomenCode 渲染：

- 声明优先：单独一行写 `@nomencode`，整页按 NomenCode 渲染，不管前面写了什么。
- 没写声明时看正文特征：Markdown 的 `#` 标题、列表、引用、代码围栏、链接、强调、行内代码，NomenCode 的 `::` 标题 / 块、`{}` 行内标签 / 函数、`{{模板}}`、其它 NomenCode 指令。两种都有就按正文里先出现的那一种。
- 两种特征都没有时按 Markdown 渲染。

Markdown 支持标题、段落、列表、引用、代码块、表格、链接、图片、粗体、斜体和删除线。
链接只放行 http(s)、mailto 和站内相对地址。

正文可以直接写 HTML。块级标签（`<div>`、`<table>`、`<details>` 等）单独占一行就开始一个 HTML 块，
读到空行结束；行内标签（`<b>`、`<span>`、`<a>` 等）照常混在文字里。标签和属性都会过白名单：
`script`、`style`、表单控件、SVG、事件属性和 `javascript:` 地址会被丢掉。把 `config/plugins/pages.json`
的 `html` 设为 `false` 可以关掉，关掉后 HTML 全部按文本显示。

NomenCode 的 `::` 标题、`{}` 行内、`::table` 表格、`::html` 安全 HTML 块和裸 HTML 标签都能用，
标题锚点和右侧目录照常生成。

NomenCode 页面在编辑区顶部可以切「可视化编辑器 / 编辑源码」，选择会记在当前浏览器；编辑地址后面加 `?source=1` 直接以源码模式打开。

标题带锚点（`## 安装` → `#安装`，重名自动加 `-1`），可以直接链到某一节。正文的 h2 / h3 会生成
**本页目录**：宽屏挂在右侧，窄屏收成正文上方一块可折叠的区域；没有 h2 / h3 的页面不显示。
正文上方还有一行**面包屑**（文档 / 目录 / 当前页），正文末尾是**上一页 / 下一页**——顺序跟着侧边栏走，
没挂侧边栏的页面按同目录的排序排。

## 大文档分块

渲染后的正文超过 48 KB 时，按顶层 h2 章节切成大约 48 KB 的块：首屏只输出第一块，滚到页尾附近再取下一块接上；右侧目录和 `#锚点` 链接指向还没加载的章节时，会先把对应的块取下来再跳转。小页面不分块，输出和以前一样。

分块接口是 `base_path + '/-/chunk/<slug>?chunk=N'`，返回 `{"html":"…","next":2}`，最后一块的 `next` 是 `null`。章节本身超过上限时继续按顶层块切；切不开的单个大块保持整块。加载时页尾显示三点加载动画，新块淡入出现；`prefers-reduced-motion` 下关闭动画。

## noindex

在正文里写 `__NOINDEX__`（代码块、`<offnomen>` 等不解析内容里的不算），页面 head 会带 `noindex`，并且不进 sitemap。写 `__INDEX__` 明确要求收录；两个都写时 `__NOINDEX__` 优先。草稿和 404 页面默认也是 noindex。

其他插件可以挂 `pages.noindex` 过滤器接管结果：

```php
Hooks::add('pages.noindex', static function (bool $noindex, array $page, array $context): bool {
    return $page['slug'] === 'internal/notes' || $noindex;
});
```

`$context` 带 `magic`（`noindex` / `index` / `null`）、`isNotFound`、`slug` 和 `format`（渲染时为 `markdown` / `nomencode`，sitemap 判定时可能为 `null`）。返回 `true` 强制 noindex，返回 `false` 放行，返回 `null` 或原值保持原判断。核心的 `meta.robots` 钩子照常生效，Pages 只是把自己的结果加进去。

## 模板

`templates/` 下的已发布页面可以直接当 NomenCode 模板用。比如建一个地址为 `templates/notice` 的页面：

```
:: {{{title}}}

{{{body|还没有内容。}}}
```

正文里写 `{{Notice|title=维护通知|body=今晚 23:00 起停机。}}`，展开后就是这一页的正文。
模板正文可以写 HTML，参数展开后会按同一套白名单过滤。模板可以嵌套，最多 16 层；找不到的模板保持原样显示。
模板页不会进文档列表、侧栏和 sitemap。

## 多语言

页面正文只有一份，不按语言分开。界面上的固定文案走 `t()`，缺翻译时显示中文。

## 数据

表名 `pages`，插件自己建，不碰核心表。字段：

| 字段 | 说明 |
|---|---|
| `slug` | 地址，唯一；可以带 `/` 表示层级 |
| `title` / `summary` / `body` | 标题、列表摘要、正文（Markdown 或 NomenCode，按正文检测） |
| `status` | 1 发布，0 草稿 |
| `sort_order` | 列表和侧栏排序，小的在前 |
| `updated_by` | 最后修改的管理员 |

`page_menus` 存目录记录，一个目录一行：`path`（目录，空串是根）、`title` / `summary` / `sort_order`、
`mode`（`auto` 或 `manual`）、`items`（手动条目 JSON）、`enabled`（这个目录显示侧边栏）。
老版本装过的站会在第一次访问时自动补上后加的列，不用手动迁移。

`page_revisions` 存每个页面的历史版本和待审改动：`page_id`、`slug` / `title` / `summary` / `body`、
`status` / `sort_order`、`editor_id` / `editor_name`、`note`、`action`（create / update / delete / restore）、
`review_status`（approved / pending / rejected）、`base_revision_id`、`created_at`。正文按版本快照存，
对比和回滚都读这张表；`revisions` 配置只裁剪已审 / 已拒的旧版本，待审的一条都不删。

`page_meta` 存插件自己的小状态，目前只有 `main_page_seeded`：首页建过一次的标记，删掉首页后不会再自动补。

## 后台

插件在后台「内容」分组注册 `/admin/content`，四个选项卡：

- **页面**：概览和搜索，不再一次输出整张页面表；搜索按标题或地址查，最多返回 50 条。
- **草稿**：未发布的页面。
- **待审**：`moderation` 打开后，编辑者提交的改动在这里，可对比、批准或拒绝。
- **导航**：全站文档侧栏；搜索框按标题 / 地址找页面，点结果插到刚才编辑的那一行。

编辑器支持改地址、摘要、Markdown 正文、发布状态、排序和编辑摘要；有权限的人可以直接删除。面板是服务端 HTML（外层是 Nomen 的 Vue 后台），表单带 `data-admin-ajax`，保存后回到概览。其它插件可以挂这些钩子：

| 钩子 | 类型 | 参数 | 时机 |
|---|---|---|---|
| `pages.content.before_save` | filter | `data`, `existing`（新建时为 null）, `isNew` | 写库前，可改字段 |
| `pages.content.saved` | run | `pageId`, `data`, `isNew`, `userId` | 保存 / 批准后 |
| `pages.content.deleted` | run | `pageId`, `page`, `userId` | 删除前 |
| `pages.admin.editor.extras` | filter | `html`, `page` | 编辑器底部，可加自定义字段说明 |
| `pages.noindex` | filter | `noindex`, `page`, `context` | 页面索引策略判定，返回 bool 覆盖 |

## 机器人密钥

插件启用后，本站 BotKey 的 scope 目录里会多出 `pages.create`、`pages.update`、`pages.delete`，对应 `/bot-api/v1/actions` 的 `pages.create` / `pages.update` / `pages.delete` 动作。写操作照核心的审批流程走；调用者的账号必须有编辑权限，删除还要有删除权限。`pages.update` 用 `slug` 找页面，改名传 `new_slug`。

## 许可

Apache-2.0，协议全文见 [LICENSE](LICENSE)。

Copyright (C) 2025-2026 Yunyun (Wang Yaoze)
