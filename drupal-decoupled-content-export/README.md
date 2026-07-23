# Drupal Decoupled Content Export

Two Drupal 11 custom modules for exporting content to **static JSON + Markdown** — built for AI/RAG pipelines and decoupled frontends, as a lightweight alternative to JSON:API.

## Modules

### `node_export_json_md`
Exports Drupal nodes to static JSON + Markdown files with YAML frontmatter.
- Markdownify-based HTML→Markdown conversion
- Drush command for bulk export (`drush node-export`)
- Designed so the output can be consumed directly by RAG ingestion, static site generators, or headless frontends
- Chinese translations included (`translations/`)

### `divoblog_api` (depends on `node_export_json_md`)
Content delivery API replacing JSON:API for blog-like sites:
- Taxonomy-driven content index endpoints
- Markdown-first document delivery
- Views Data Export integration

## Requirements

- Drupal ^11
- [Markdownify](https://www.drupal.org/project/markdownify) module
- `views_data_export` (for divoblog_api)

## Install

```bash
# Copy into your project
cp -r modules/* /path/to/drupal/web/modules/custom/
drush en node_export_json_md divoblog_api -y
```

## Background

Developed by [DiVo Gen²AI](https://wangjueju.cn) for our decoupled blog
(divolog.wangjueju.cn) and AI knowledge pipelines. We are moving away from
Drupal, and are open-sourcing the parts that may be useful to the community.
Issues and PRs welcome.

## License

MIT — see [LICENSE](LICENSE).
