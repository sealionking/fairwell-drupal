# LiteLLM Proxy AI Provider (DiVo fork)

AI provider plugin for the [Drupal AI module](https://www.drupal.org/project/ai)
that connects to a self-hosted [LiteLLM](https://github.com/BerriAI/litellm)
proxy, giving Drupal a single endpoint for many different LLMs.

This module is a fork of the Drupal.org
[ai_provider_litellm](https://www.drupal.org/project/ai_provider_litellm)
module with additions we needed in production, most notably caching of the
model list via the AI cache backend.

## Requirements

- Drupal 10.2+ or 11
- The AI module
- A reachable LiteLLM proxy endpoint and API key

## Installation

1. Copy this directory to `web/modules/custom/`.
2. Enable the module:

   ```bash
   drush en ai_provider_litellm_divo
   ```

3. Configure the LiteLLM host and API key at
   `/admin/config/ai/providers/litellm_divo`.

## License

GPL-2.0-or-later (derived from the GPL `ai_provider_litellm` module;
see LICENSE.txt).
