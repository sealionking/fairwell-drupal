# Drupal AI LLM Providers

A collection of custom AI provider plugins and utilities for the
[Drupal AI module](https://www.drupal.org/project/ai), extracted from a
production Drupal 11 AI stack.

Developed by DiVo Gen²AI, extracted from a production Drupal 11 AI stack
(2026), MIT.

## Modules

All modules live under `modules/`. Copy the ones you need into
`web/modules/custom/` of your Drupal site.

| Module | Description |
|---|---|
| `ai_provider_alibabacloud_custom_wangjueju_cn` | Alibaba Cloud Model Studio (DashScope / Qwen) provider: chat, streaming chat, embeddings, and TTS (Qwen TTS, Qwen3 TTS Flash, CosyVoice). |
| `siliconflow_custom_wangjueju_cn` | SiliconFlow provider: chat, embeddings, speech-to-text, text-to-speech, plus custom `rerank` and `text_to_video` operation types registered with the AI module. |
| `ai_provider_litellm_divo` | LiteLLM proxy provider — one self-hosted endpoint for many LLMs (fork of the drupal.org `ai_provider_litellm` module with model-list caching). |
| `gemini_provider_custom` | Extension of the drupal.org `gemini_provider` module adding the v1beta endpoint and the latest Gemini 3 model defaults. |
| `divopal_ai_gateway` | HTTP middleware that transparently redirects AI provider requests (OpenAI, Anthropic, Google AI Studio) through a Cloudflare AI Gateway. |
| `tts_backend` | Pure backend text-to-speech service for decoupled setups, with a configurable Action plugin (usable from ECA/workflows). |

## Requirements

- Drupal ^10.2/^10.3 or ^11 (see each module's `.info.yml`)
- The [AI](https://www.drupal.org/project/ai) module (all providers)
- The [Key](https://www.drupal.org/project/key) module (Alibaba Cloud, SiliconFlow)

## Installation

```bash
# Example: enable the SiliconFlow provider
cp -r modules/siliconflow_custom_wangjueju_cn /path/to/drupal/web/modules/custom/
drush en siliconflow_custom_wangjueju_cn
```

Then configure the provider under `/admin/config/ai/providers`.

For `divopal_ai_gateway`, set your Cloudflare credentials in `settings.php`:

```php
$settings['divopal_cf_account_id'] = 'your_cloudflare_account_id';
$settings['divopal_cf_gateway_id'] = 'your_gateway_id';
```

## Naming history

Machine names such as `*_wangjueju_cn` and the `divopal_*` prefix date back
to the internal sites where these modules were first developed. They are kept
unchanged so existing configurations keep working — the modules themselves are
fully generic and work on any Drupal site.

## License

MIT (see `LICENSE`), **except** the following modules which are derived from
GPL-2.0+ drupal.org code and remain GPL-2.0-or-later (see the `LICENSE.txt`
inside those module directories):

- `ai_provider_alibabacloud_custom_wangjueju_cn`
- `ai_provider_litellm_divo`
- `gemini_provider_custom` (extends the GPL `gemini_provider` module)

---

## 中文说明

本仓库是 DiVo Gen²AI 从生产环境 Drupal 11 AI 体系中提取的自研 AI 提供者插件集合，
涵盖阿里云（通义/DashScope）、SiliconFlow、LiteLLM、Gemini 等 LLM 接入，
以及 Cloudflare AI Gateway 中间件和解耦架构下的 TTS 后端服务。
团队已转向新技术栈，现将这批模块回馈社区。机器名保留原样以保证兼容性。
