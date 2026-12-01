# NextChat 静态版 · 子目录 `/nextchat` 部署包

| 项目 | 内容 |
| --- | --- |
| 上游项目 | https://github.com/ChatGPTNextWeb/NextChat |
| 版本 | v2.16.1（commit `1d3dc33`） |
| 构建模式 | `BUILD_MODE=export` + `NEXT_PUBLIC_BASE_PATH=/nextchat` |
| 部署路径 | **`https://你的域名/nextchat/`**（已按子目录构建，资源带 `/nextchat` 前缀） |
| 运行环境 | 纯静态，任何虚拟主机均可 |
| Key 策略 | **不写死任何 Key**，用户自己在「设置」里填，存浏览器 localStorage |

## 本版定制

| 项目 | 默认值 | 说明 |
| --- | --- | --- |
| 部署路径 | `/nextchat` | 所有资源引用已加 `/nextchat` 前缀，不能直接放到根目录 |
| 用户头像 | `/nextchat/avatar-user.png` | 随包内置 |
| 界面语言 | 简体中文 | 不跟随浏览器语言，用户仍可切换 |
| 页面 `lang` | `zh-CN` | — |

## 一、包内文件

```
部署包/
└── nextchat/                 ← 整个文件夹上传到网站根目录，得到 /nextchat
    ├── index.html
    ├── 404.html
    ├── _next/                ← JS/CSS（约 8.6 MB，必须完整上传）
    ├── avatar-user.png       ← 默认用户头像
    ├── masks.json / prompts.json / plugins.json
    ├── serviceWorker.js / serviceWorkerRegister.js
    ├── site.webmanifest
    ├── proxy.php             ← 可选：PHP 中转（解决跨域/被墙）
    ├── .htaccess             ← 可选：Apache 主机用
    └── README.md
```

## 二、部署步骤

1. 把 **`nextchat` 整个文件夹**上传到网站根目录（即 `public_html/nextchat/`）。
2. 访问 `https://你的域名/nextchat/`。
3. 设置 → 接口设置 → 填自己的 API Key。

> 因为使用 Hash 路由（`/#/chat`），**不需要伪静态规则**，刷新不会 404。
> 不带结尾斜杠访问 `/nextchat` 时，Apache/Nginx 一般会自动 301 到 `/nextchat/`，正常。

## 三、接口地址怎么填

NextChat 会自己在地址后拼 `/v1/chat/completions`，所以**只填到域名根，不要带 `/v1`**：

| 场景 | 接口地址 |
| --- | --- |
| OpenAI 官方（有 CORS 拦截，建议中转） | `https://api.openai.com` |
| DeepSeek / Moonshot / 通义 / 智谱 / 硅基流动 | 各自官方域名，如 `https://api.deepseek.com` |
| 你的自建中转（one-api / new-api） | `https://中转域名` |
| 本包内置的 PHP 中转 | `https://你的域名/nextchat/proxy.php/openai` |

> 注意最后一行：因为站点在子目录，`proxy.php` 的地址也要带上 `/nextchat`。

### 什么时候需要 proxy.php

| 服务商 | 浏览器直连 |
| --- | --- |
| DeepSeek / Moonshot / 通义千问 / 智谱 / 硅基流动 / 302.AI | ✅ 一般可用 |
| OpenAI 官方 / Anthropic 官方 | ❌ 被 CORS 拦截，需中转 |
| Google Gemini | ⚠️ 视情况 |

`proxy.php` 支持的上游：`openai`、`anthropic`、`google`、`deepseek`、`qwen`、`glm`、`moonshot`、`siliconflow`、`xai`、`openrouter` 等（见文件顶部注释）。
它只做转发，**Key 仍由前端用户填写**，脚本不保存、不写死。

## 四、想换部署路径怎么办

本包把 `/nextchat` 编译进了资源路径，**改文件夹名会导致页面白屏**（找不到 JS）。
换路径必须重新构建：

```bash
git clone https://github.com/ChatGPTNextWeb/NextChat.git
cd NextChat
yarn install

# 部署到 /nextchat
NEXT_PUBLIC_BASE_PATH=/nextchat yarn export

# 部署到根目录（不加前缀）
yarn export

# 部署到 /apps/ai 这类多级路径也可以
NEXT_PUBLIC_BASE_PATH=/apps/ai yarn export
```

产物在 `out/`，把 `out/*` 的内容放进目标目录即可。

## 五、安全提示

- 静态版**没有服务端访问码**，任何拿到网址的人都能打开页面（但用不了你的 Key，包里没有 Key）。
- `proxy.php` 对公网开放时，别人也能借你的域名做中转（不花你的额度，但耗你的流量）。建议在主机面板限制来源或加 Basic Auth。
- 想「只给特定人用」：给 `/nextchat` 目录加 HTTP 密码保护，是虚拟主机上最简单的方案。

## 六、常见问题

**页面白屏 / 资源 404**
八成是路径不对：本包只能在 `/nextchat` 下运行；或者 `_next/` 目录没传完整。

**样式丢失**
检查 `_next/static/css/*.css` 是否能访问；若主机区分大小写，确认目录名是小写 `_next`。

**没有「访问码」输入框**
静态导出模式不启用服务端访问码，属正常。

**MCP / 实时语音 / WebDAV 同步不可用**
这些依赖 Node.js 服务端，静态版已内置空实现，不影响普通对话。

**控制台还有 `fonts.googleapis.com` 加载失败**
构建里引用了 Google Fonts 的 Noto Sans，国内网络大概率失败。只是字体回退到系统字体（PingFang / 微软雅黑），不影响功能。

**字体/图标加载慢**
引用了 Google Fonts，国内可能失败，会回退系统字体，不影响使用。

## 七、本包相对上游的改动

1. `app/mcp/actions.ts` → 浏览器端空实现（原 `"use server"` 模块无法静态导出），原文件备份为 `actions.ts.bak`。
2. `next.config.mjs` → 增加 `eslint.ignoreDuringBuilds`（构建期 eslint 插件崩溃）。
3. 新增 `app/config/paths.ts` → `withBasePath()`，把 `masks.json`、`audio-processor.js`、`serviceWorkerRegister.js`、`site.webmanifest`、默认头像等原本写死的根路径改为带部署前缀。
4. `public/serviceWorkerRegister.js` → 按脚本自身 URL 解析 SW 地址；`site.webmanifest` 改为相对路径。这样 SW 作用域自动落在 `/nextchat/`。
5. 导出后删除 `index.html`/`404.html` 中被 Next 误生成为 `<script>` 的 CSS 引用。
6. 显式声明 favicon / apple-touch-icon 并加部署前缀（原先浏览器会去站点根请求 `/favicon.ico`，子目录部署必然 404）。
7. 插件市场三个 schema 本地化：上游指向的 `ghp.ci` 代理已失效（DNS 不解析），改为随包内置 `plugins/*/openapi.json`，不再依赖任何外部 CDN；同时保留 jsDelivr→GitHub raw 的镜像回退逻辑。
8. 关闭上游内置的 Google Analytics（`DEFAULT_GA_ID`），否则访客数据会报到项目作者的统计账号。需要统计时构建时设 `GA_ID` 环境变量。
9. 生产构建静音 `skip setItem` / `localStorage is not available` 这类无害但刷屏的告警，便于排查真实错误。
