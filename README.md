# Drupal on FrankenPHP Worker Mode

> Run Drupal with the FrankenPHP **worker mode**: the Drupal Kernel stays
> resident in memory, eliminating per-request bootstrap cost.
> This repo contains the architecture doc, the worker bootstrap script,
> DDEV integration notes, and our PHP 8.5 compatibility patches.
>
> Developed by [DiVo Gen²AI](https://wangjueju.cn) while running a Drupal 11 /
> PHP 8.5 / Postgres 18 stack. We are moving away from Drupal and are
> open-sourcing what may help the community. License: MIT.

# FrankenPHP Worker Mode — 架构与协作文档

## 概述

FrankenPHP 是一个将 Caddy Web 服务器与 PHP 运行时编译进同一个 Go 二进制的项目。我们用它的 **Worker 模式** 来运行 Drupal，使 Drupal Kernel 常驻内存，消除每次请求都重新引导的开销。

## 二进制文件

```
/data/project/frankenphp/frankenphp
  ELF 64-bit LSB pie executable, x86-64, static-pie linked, stripped
  大小: ~153MB
```

该二进制是**静态编译**的（`static-pie`），不依赖系统 .so 库。这意味着它可以被挂载到任何 Docker 容器中直接运行，无需安装 PHP 运行时。

### 构建方式（记录）

```bash
# 在构建机上，使用 FrankenPHP 源码 + 自定义扩展编译
# 关键扩展: php-zts (Thread-Safe), redis, pgsql, gd, imagick, xdebug, xhprof, yaml 等
# 详见 .ddev/config.frankenphp.yaml 中的 webimage_extra_packages 列表
```

## Worker 模式架构

传统 PHP-FPM 模式下，每个 HTTP 请求都走 `请求到达 → 启动 PHP 进程 → 加载 autoload → 引导 Drupal Kernel → 处理请求 → 销毁一切`，其中 Drupal Kernel 引导（连接数据库、构建服务容器、加载配置）最耗时。

Worker 模式把这个流程改为：

```
┌────────────────────────────────────────────────────────────────┐
│  Caddy (Go)                                                    │
│    │                                                           │
│    └─ FrankenPHP CGo bridge ─── PHP ZTS Runtime (嵌入)        │
│         │                                                      │
│         ├─ Worker Thread 1 ─ worker.php ─ Drupal Kernel       │
│         ├─ Worker Thread 2 ─ worker.php ─ Drupal Kernel       │
│         ├─ Worker Thread 3 ─ worker.php ─ Drupal Kernel       │
│         └─ Worker Thread 4 ─ worker.php ─ Drupal Kernel       │
│                                                                 │
│  所有 Worker 启动时引导一次，之后循环处理请求                   │
└────────────────────────────────────────────────────────────────┘
```

### 单 Worker 生命周期

```
启动 → require autoload.php
    → Settings::initialize()
    → new DrupalKernel('prod') → $kernel->boot()      ← 仅一次
    → $kernel->preHandle()                              ← 初始化 session/request
    │
    └─ for 0..500:                                      ← 处理 500 个请求
    │    frankenphp_handle_request($handler)            ← C 层等待 HTTP 请求
    │    │                                              ← 请求到达
    │    ├─ Request::createFromGlobals()                ← 从 $_SERVER 等重建 Request
    │    ├─ $kernel->handle($request)                   ← Drupal 处理
    │    ├─ $response->send()                           ← 输出 HTTP 响应
    │    ├─ $kernel->terminate($request, $response)     ← 清理
    │    └─ drupal_static_reset()                       ← 防止内存泄漏
    │
    └─ exit(0)                                          ← 500 请求后退出
       FrankenPHP 自动重启 Worker（新进程，内存回收）
```

## Caddyfile 配置

```caddy
{
    frankenphp {           # 启用 FrankenPHP 模块
    }
}

(common_config) {
    root {$DDEV_APPROOT}/{$DDEV_DOCROOT}
    encode zstd br gzip   # 响应压缩
}

:80 {
    import common_config
    php_server {
        worker worker.php 4    # 4 个 Worker 线程
        root {$DDEV_APPROOT}/{$DDEV_DOCROOT}
    }
}
```

`worker worker.php 4` 中：
- **worker.php** — 工作脚本路径（相对于 root）
- **4** — Worker 线程数。建议值 = CPU 核心数 × 2，但不超过可用内存 ÷ 单 Worker 内存占用

## DDEV 集成

```yaml
# .ddev/config.yaml
webserver_type: generic
web_extra_daemons:
  - name: "frankenphp"
    command: "/usr/local/bin/frankenphp run --config /etc/frankenphp/Caddyfile --adapter=caddyfile"
    directory: /var/www/html
```

DDEV 使用 `web_extra_daemons` 来启动 FrankenPHP，替代默认的 nginx/apache。`webserver_type: generic` 告诉 DDEV 不启动内置 Web 服务器。

## 调优参数

| 参数 | 位置 | 建议值 | 说明 |
|------|------|--------|------|
| Worker 数量 | Caddyfile `worker worker.php N` | CPU 核数 × 2 | 每个 Worker 独立占用内存 |
| 请求上限 | worker.php `$nbRequests > 500` | 500–1000 | 防止内存泄漏累积 |
| PHP 内存 | `PHP_MEMORY_LIMIT` env | 256M–512M | ZTS 模式下共享一部分内存 |
| 最大线程 | `FRANKENPHP_MAX_THREADS` env | 100 | 每个 Worker 内并发处理请求的线程数 |

## 注意事项

### 1. 不要用 UID 1 运行所有请求

```php
// ❌ 危险 —— 已在 2026-04-27 修复
\Drupal::currentUser()->setAccount(User::load(1));
```

Worker 模式下用户上下文会跨请求保持。不应在 bootstrap 阶段预设用户，应让每个请求走正常的 Drupal 认证流程。

### 2. drupal_static_reset() 很重要

每次请求结束后调用 `drupal_static_reset()` 清除 Drupal 的静态缓存。缺少这个调用会导致：
- 上一个请求的 Entity 对象残留
- `drupal_static()` 缓存的数据污染下一个请求
- 内存持续增长直到 Worker 退出

### 3. ZTS（线程安全）是必须的

FrankenPHP 使用线程而非进程来处理并发，PHP 必须以 ZTS 模式编译。所有扩展也必须是线程安全版本（`php-zts-*`）。

### 4. 重启后生效

修改 `worker.php` 或 `Caddyfile` 后需要重启 FrankenPHP：
```bash
ddev restart
```

## 故障排查

### Worker 不断重启

检查 worker.php 是否有语法错误或启动时异常：
```bash
ddev ssh
php /var/www/html/web/worker.php  # 手动执行看报错
```

### 内存持续增长

- 检查是否有模块在请求中创建了全局状态且未清理
- 降低 `$nbRequests` 上限（如 500 → 200），更频繁重启
- 使用 XHGui 分析内存热点

### 某些请求返回异常数据

- 确认移除 UID 1 设置后，依赖管理员权限的页面是否正常
- 检查 Session/Cookie 是否正确传递（每个请求从 globals 重建 Request）


---

## PHP 8.5 Compatibility Patches (`patches/`)

While running Drupal 11 on PHP 8.5 we hit (and fixed) three compatibility
issues that may bite others on the same upgrade path:

| Patch | Target | Fix |
|-------|--------|-----|
| `drupal-php85-null-array-offset.patch` | drupal core | null array offset |
| `masterminds-html5-php85-is_alpha.patch` | masterminds/html5 | `is_alpha` |
| `pathauto-php85-null_offset.patch` | pathauto | null offset |

Apply via composer-patches (`cweagans/composer-patches`) in your project's
`composer.json` `extra.patches` section.

## DDEV integration (notes)

We ran FrankenPHP as a DDEV `web_extra_daemons` entry alongside the standard
web container: the static binary (~153MB, `static-pie`, no `.so` deps) can be
bind-mounted into any container and run directly. Key PHP extensions compiled
in: `php-zts`, `redis`, `pgsql`, `gd`, `imagick`, `xdebug`, `xhprof`, `yaml`.
