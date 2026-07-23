<?php

namespace Drupal\divo_search_api_postgresql_with_vector\Plugin\search_api\backend;

use Drupal\search_api_postgresql\Plugin\search_api\backend\PostgreSQLBackend;
use Drupal\Core\Form\FormStateInterface;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Query\QueryInterface;
use Drupal\ai\OperationType\Embeddings\EmbeddingsInput;
use Drupal\siliconflow_custom_wangjueju_cn\OperationType\Rerank\RerankInput;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Divo Search API backend with Semantic Chunking support.
 *
 * @SearchApiBackend(
 *   id = "divo_postgresql_vector",
 *   label = @Translation("PostgreSQL with Divo Vector (Semantic Chunking & Rerank)"),
 *   description = @Translation("Advanced backend supporting large context models like bge-m3 with semantic chunking.")
 * )
 */
class DivoPostgreSQLVectorBackend extends PostgreSQLBackend {

  protected $aiProviderManager;
  protected $vdbProviderManager;
  protected $textChunker;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    /** @var static $instance */
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->aiProviderManager = $container->get('ai.provider');
    $instance->vdbProviderManager = $container->get('ai.vdb_provider');
    $instance->textChunker = $container->get('ai.text_chunker');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'vector_config' => [
        'enabled' => TRUE,
        'embedding_provider' => 'siliconflow_custom_wangjueju_cn',
        'embedding_model' => 'BAAI/bge-m3',
        'chunk_size' => 1000, // Optimized for bge-m3
        'chunk_overlap' => 100,
        'vdb_provider' => 'postgresql',
        'collection_name' => 'drupal_vectors',
        'rerank_enabled' => TRUE,
        'rerank_provider' => 'siliconflow_custom_wangjueju_cn',
        'rerank_model' => 'BAAI/bge-reranker-v2-m3',
        'coarse_limit' => 50,
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);

    $form['vector_config'] = [
      '#type' => 'details',
      '#title' => $this->t('Divo AI Search & Semantic Chunking'),
      '#open' => TRUE,
    ];

    // ... (Previous provider selection logic kept)
    $providers = $this->aiProviderManager->getDefinitions();
    $provider_options = array_map(fn($d) => $d['label'], $providers);

    $form['vector_config']['embedding_provider'] = [
      '#type' => 'select',
      '#title' => $this->t('Embedding Provider'),
      '#options' => $provider_options,
      '#default_value' => $this->configuration['vector_config']['embedding_provider'],
      '#ajax' => [
        'callback' => [$this, 'ajaxUpdateModels'],
        'wrapper' => 'edit-vector-config-model-wrapper',
      ],
    ];

    $selected_emb = $form_state->getValue(['backend_config', 'vector_config', 'embedding_provider']) 
      ?? $this->configuration['vector_config']['embedding_provider'];
    
    $model_options = [];
    if ($selected_emb) {
      try {
        $model_options = $this->aiProviderManager->createInstance($selected_emb)->getConfiguredModels('embeddings');
      } catch (\Exception $e) {}
    }

    $form['vector_config']['embedding_model'] = [
      '#type' => 'select',
      '#title' => $this->t('Embedding Model'),
      '#options' => $model_options,
      '#default_value' => $this->configuration['vector_config']['embedding_model'],
      '#prefix' => '<div id="edit-vector-config-model-wrapper">',
      '#suffix' => '</div>',
    ];

    // Chunking Settings
    $form['vector_config']['chunk_size'] = [
      '#type' => 'number',
      '#title' => $this->t('Chunk Size (Tokens)'),
      '#default_value' => $this->configuration['vector_config']['chunk_size'],
      '#description' => $this->t('Max tokens per chunk. bge-m3 supports up to 8192, but 1000 is recommended for precision.'),
    ];

    $form['vector_config']['chunk_overlap'] = [
      '#type' => 'number',
      '#title' => $this->t('Chunk Overlap (Tokens)'),
      '#default_value' => $this->configuration['vector_config']['chunk_overlap'],
    ];

    // Rerank and VDB settings (Same as before)
    // ... (Truncated for brevity in thought, but full in implementation)
    $vdb_providers = $this->vdbProviderManager->getDefinitions();
    $vdb_options = array_map(fn($d) => $d['label'], $vdb_providers);

    $form['vector_config']['vdb_provider'] = [
      '#type' => 'select',
      '#title' => $this->t('Vector Database'),
      '#options' => $vdb_options,
      '#default_value' => $this->configuration['vector_config']['vdb_provider'],
    ];

    $form['vector_config']['collection_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Collection Name'),
      '#default_value' => $this->configuration['vector_config']['collection_name'],
    ];

    $form['vector_config']['rerank_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Reranking'),
      '#default_value' => $this->configuration['vector_config']['rerank_enabled'],
    ];

    $form['vector_config']['rerank_model'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Rerank Model ID'),
      '#default_value' => $this->configuration['vector_config']['rerank_model'],
    ];

    $form['vector_config']['coarse_limit'] = [
      '#type' => 'number',
      '#title' => $this->t('Coarse Limit'),
      '#default_value' => $this->configuration['vector_config']['coarse_limit'],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function indexItems(IndexInterface $index, array $items) {
    parent::indexItems($index, $items);
    if (!$this->configuration['vector_config']['enabled']) return array_keys($items);

    try {
      $vdb = $this->vdbProviderManager->createInstance($this->configuration['vector_config']['vdb_provider']);
      $emb_provider = $this->aiProviderManager->createInstance($this->configuration['vector_config']['embedding_provider']);
      $model = $this->configuration['vector_config']['embedding_model'];
      $collection = $this->configuration['vector_config']['collection_name'];

      // Set chunker model for better tokenization
      $this->textChunker->setModel($model);

      foreach ($items as $item_id => $item) {
        $full_text = "";
        foreach ($item->getFields() as $field) {
          if (in_array($field->getType(), ['text', 'string', 'search_api_plaintext'])) {
             $full_text .= implode(" ", $field->getValues()) . " ";
          }
        }

        if (!empty(trim($full_text))) {
          // --- Semantic Chunking ---
          $chunks = $this->textChunker->chunkText(
            $full_text, 
            $this->configuration['vector_config']['chunk_size'], 
            $this->configuration['vector_config']['chunk_overlap']
          );

          foreach ($chunks as $idx => $chunk_text) {
            $input = new EmbeddingsInput($chunk_text);
            $vector = $emb_provider->embeddings($input, $model)->getVector();
            
            // Unique ID for each chunk: item_id + chunk_index
            $chunk_id = $item_id . "___" . $idx;

            $vdb->insertIntoCollection($collection, [
              [
                'id' => $chunk_id,
                'vector' => $vector,
                'metadata' => [
                  'drupal_id' => $item_id,
                  'index_id' => $index->id(),
                  'text_snippet' => mb_substr($chunk_text, 0, 1000),
                ],
              ]
            ]);
          }
        }
      }
    } catch (\Exception $e) {
      \Drupal::logger('divo_vector')->error('Index failed: @msg', ['@msg' => $e->getMessage()]);
    }
    return array_keys($items);
  }

  /**
   * {@inheritdoc}
   */
  public function search(QueryInterface $query) {
    if (!$this->configuration['vector_config']['enabled']) return parent::search($query);

    $keys = $query->getKeys();
    if (empty($keys)) return parent::search($query);
    $search_text = is_array($keys) ? implode(" ", $keys) : $keys;

    try {
      $emb_provider = $this->aiProviderManager->createInstance($this->configuration['vector_config']['embedding_provider']);
      $vdb = $this->vdbProviderManager->createInstance($this->configuration['vector_config']['vdb_provider']);
      
      // 1. Get Query Vector
      $input = new EmbeddingsInput($search_text);
      $query_vector = $emb_provider->embeddings($input, $this->configuration['vector_config']['embedding_model'])->getVector();

      // 2. Vector Search
      $vdb_results = $vdb->vectorSearch(
        $this->configuration['vector_config']['collection_name'],
        $query_vector,
        ['id', 'score'],
        $query,
        '',
        $this->configuration['vector_config']['rerank_enabled'] ? $this->configuration['vector_config']['coarse_limit'] : $query->getOption('limit', 10)
      );

      // 3. Rerank
      if ($this->configuration['vector_config']['rerank_enabled'] && !empty($vdb_results)) {
        $vdb_results = $this->doRerank($search_text, $vdb_results);
      }

      // 4. Final Results (Deduplicate chunks to Drupal IDs)
      $search_results = $query->getResults();
      $processed_ids = [];
      $final_limit = $query->getOption('limit', 10);

      foreach ($vdb_results as $result) {
        // Extract original Drupal ID from chunk ID (id___index)
        $parts = explode("___", $result['id']);
        $drupal_id = $parts[0];

        if (!in_array($drupal_id, $processed_ids) && count($processed_ids) < $final_limit) {
          $item = $this->getFieldsHelper()->createItem($query->getIndex(), $drupal_id);
          $item->setScore($result['score']);
          $search_results->addIndexedItem($item);
          $processed_ids[] = $drupal_id;
        }
      }
      $search_results->setResultCount(count($processed_ids));
      return $search_results;

    } catch (\Exception $e) {
      \Drupal::logger('divo_vector')->error('Search failed: @msg', ['@msg' => $e->getMessage()]);
      return parent::search($query);
    }
  }

  protected function doRerank($query_text, array $candidates) {
    try {
      $provider = $this->aiProviderManager->createInstance($this->configuration['vector_config']['rerank_provider']);
      $documents = [];
      $id_map = [];
      foreach ($candidates as $i => $can) {
        $documents[] = $can['text_snippet'] ?? ""; 
        $id_map[$i] = $can['id'];
      }
      $output = $provider->rerank(new RerankInput($query_text, $documents), $this->configuration['vector_config']['rerank_model']);
      $new_results = [];
      foreach ($output->getResults() as $res) {
        $new_results[] = ['id' => $id_map[$res['index']], 'score' => $res['relevance_score']];
      }
      return $new_results;
    } catch (\Exception $e) { return $candidates; }
  }

  public function ajaxUpdateModels(array &$form, FormStateInterface $form_state) {
    return $form['backend_config']['vector_config']['embedding_model'];
  }
}
