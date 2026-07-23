# Alibaba Cloud Custom Provider

AI provider plugin for the [Drupal AI module](https://www.drupal.org/project/ai)
integrating Alibaba Cloud Model Studio (DashScope / Qwen models), with support
for chat, streaming chat, text embeddings and TTS (Qwen TTS, Qwen3 TTS Flash,
CosyVoice).

## Features

- **Dual API mode**: OpenAI-compatible mode or DashScope native mode
- **Chat models**: Qwen Max / Plus / Turbo / Flash / Coder family
- **Embeddings**: text-embedding v1–v4
- **TTS**: qwen-tts, qwen3-tts-flash, cosyvoice-v1 with voice selection
- **Region selection**: international (Singapore) or China (Beijing)
- **Streaming responses** (SSE)
- API key stored via the Drupal Key module

## Requirements

- Drupal ^10.3 or ^11
- The [AI](https://www.drupal.org/project/ai) module
- The [Key](https://www.drupal.org/project/key) module
- An Alibaba Cloud Model Studio API key

## Installation

1. Copy this directory to `web/modules/custom/`.
2. Enable the module:

   ```bash
   drush en ai_provider_alibabacloud_custom_wangjueju_cn
   ```

3. Create a Key entity containing your Alibaba Cloud API key.
4. Configure the provider at
   `/admin/config/ai/providers/alibabacloud_custom_wangjueju_cn`
   (select the key entity, API mode and region).

## Usage

```php
$provider = \Drupal::service('ai.provider')->createInstance('alibabacloud_custom_wangjueju_cn');
```

See `COSYVOICE_INTEGRATION_GUIDE.md` (Chinese) for notes on the CosyVoice TTS
integration.

## Naming

The machine name `ai_provider_alibabacloud_custom_wangjueju_cn` dates back to
the internal site where this module was first developed. It is kept unchanged
so existing configurations keep working; the provider works on any Drupal site.

## License

GPL-2.0-or-later (derived from Drupal.org module scaffolding; see LICENSE.txt).
