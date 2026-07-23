# Drupal Search API PostgreSQL + pgvector (AI-enhanced)

A Search API backend that extends the
[search_api_postgresql](https://www.drupal.org/project/search_api_postgresql)
backend with pgvector semantic search, AI-powered semantic chunking and
reranking — integrated with the [Drupal AI module](https://www.drupal.org/project/ai)
ecosystem.

Developed by DiVo Gen²AI, extracted from a production Drupal 11 AI stack
(2026), MIT.

## Module

| Module | Description |
|---|---|
| `divo_search_api_postgresql_with_vector` | Search API backend "PostgreSQL with Vector": embedding-based vector search on PostgreSQL/pgvector, semantic chunking tuned for large-context embedding models (e.g. BAAI/bge-m3, chunk size 1000 / overlap 100), and optional rerank (e.g. bge-reranker-v2-m3). |

## Features

- Vector search on PostgreSQL + pgvector, no external vector database needed
- Configurable embedding provider/model via the Drupal AI module
- Semantic chunking with configurable size and overlap
- Optional rerank stage (coarse limit + reranker model)
- Backend configuration form fully integrated into Search API

## Requirements

- Drupal ^10 or ^11
- PostgreSQL with the [pgvector](https://github.com/pgvector/pgvector) extension
- [search_api](https://www.drupal.org/project/search_api)
- [search_api_postgresql](https://www.drupal.org/project/search_api_postgresql)
- [ai](https://www.drupal.org/project/ai)
- An AI provider that exposes embeddings (and optionally a rerank operation
  type). The default configuration references the
  `siliconflow_custom_wangjueju_cn` provider and its `RerankInput` class —
  see the companion repository **drupal-ai-llm-providers**, or adjust
  `defaultConfiguration()` in `DivoPostgreSQLVectorBackend.php` to your own
  provider.

## Installation

```bash
cp -r modules/divo_search_api_postgresql_with_vector /path/to/drupal/web/modules/custom/
drush en divo_search_api_postgresql_with_vector
```

Then create a Search API server using the "PostgreSQL with Divo Vector"
backend and configure the vector section (embedding provider, model,
chunking, rerank).

## Naming

The `divo_` machine-name prefix comes from the internal platform where this
backend was developed; it is kept for configuration compatibility.

## License

MIT (see `LICENSE`).

---

## 中文说明

本模块在 search_api_postgresql 后端之上增加 pgvector 向量检索、语义分块
（针对 bge-m3 等长上下文嵌入模型调优）与重排序能力，全部通过 Drupal AI
模块的提供者体系配置，无需独立向量数据库。
