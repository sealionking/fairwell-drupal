# Divopal AI Gateway

Proxies AI provider requests to Cloudflare AI Gateway.

## 功能
- 将 AI 提供商请求重定向到 Cloudflare AI Gateway
- 支持 OpenAI、Anthropic 和 Google Gemini
- 在 Cloudflare 端管理 API 密钥，提高安全性

## 配置
在 settings.php 中添加以下配置：

```php
$settings['divopal_cf_account_id'] = 'your_cloudflare_account_id';
$settings['divopal_cf_gateway_id'] = 'your_gateway_id';
```

## 支持的提供商
- OpenAI (`api.openai.com` → `openai`)
- Anthropic (`api.anthropic.com` → `anthropic`)
- Google Gemini (`generativelanguage.googleapis.com` → `google-ai-studio`)

## 工作原理
此模块实现了一个 HTTP 中间件，将对上述 AI 提供商的请求重定向到 Cloudflare AI Gateway URL：
`https://gateway.ai.cloudflare.com/v1/{account_id}/{gateway_id}/{provider}/{path}`

## 版本
- 初始版本：支持 Drupal 10 和 11
- 依赖：Drupal AI 模块