# Drupal RAGFlow Auth

Authentication and user provisioning bridge between Drupal and a
[RAGFlow](https://github.com/infiniflow/ragflow) server: lets users log into
Drupal with their RAGFlow account (OAuth authorization-code flow or
username/password), keeps sessions in sync, and maps RAGFlow access to
Drupal permissions.

Developed by DiVo Gen²AI, extracted from a production Drupal 11 AI stack
(2026), MIT.

## Module

| Module | Description |
|---|---|
| `ragflow_auth` | RAGFlow-based authentication for Drupal: login route override, OAuth callback handling, token verification/refresh, automatic Drupal user provisioning, access checks for RAGFlow resources, and an admin settings UI. |

## Features

- Login against RAGFlow via OAuth or username/password
- Automatic Drupal user provisioning on first login
- Session-held RAGFlow tokens with automatic refresh
- Authentication provider for API requests (`RagflowAuth`)
- Access check for RAGFlow-backed resources
- Permissions: `administer ragflow`, `access ragflow resources`,
  `create ragflow knowledge base`, `create ragflow conversation`

## Requirements

- Drupal ^10 or ^11
- A RAGFlow server (self-hosted or cloud), e.g. `http://localhost:9380`

## Installation & configuration

```bash
cp -r modules/ragflow_auth /path/to/drupal/web/modules/custom/
drush en ragflow_auth
```

Then visit the RAGFlow settings page (see the `configure` route in
`ragflow_auth.info.yml`) and set:

- `base_url` — your RAGFlow server URL
- `client_id` / `client_secret` — OAuth credentials
- `jwt_secret` / `shared_secret` / `api_token` — server-side verification secrets

All secrets are stored in Drupal configuration — none are hardcoded.

## License

MIT (see `LICENSE`).

---

## 中文说明

本模块把 RAGFlow 账户体系接入 Drupal：支持 OAuth 授权码和账号密码两种登录方式，
首次登录自动创建 Drupal 用户，会话内自动刷新 token，并提供 RAGFlow 资源的
访问控制与管理配置界面。
