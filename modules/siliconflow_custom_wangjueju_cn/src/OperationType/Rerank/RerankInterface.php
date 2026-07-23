<?php

namespace Drupal\siliconflow_custom_wangjueju_cn\OperationType\Rerank;

use Drupal\ai\Attribute\OperationType;
use Drupal\Core\StringTranslation\TranslatableMarkup;

use Drupal\ai\OperationType\OperationTypeInterface;

/**
 * Interface for Rerank operation.
 */
#[OperationType(
  id: 'rerank',
  label: new TranslatableMarkup('Rerank'),
)]
interface RerankInterface extends OperationTypeInterface {

  /**
   * Rerank documents based on a query.
   *
   * @param array|string|\Drupal\siliconflow_custom_wangjueju_cn\OperationType\Rerank\RerankInput $input
   *   The input to rerank.
   * @param string $model_id
   *   The model ID.
   * @param array $tags
   *   Tags for the operation.
   *
   * @return \Drupal\siliconflow_custom_wangjueju_cn\OperationType\Rerank\RerankOutput
   *   The rerank output.
   */
  public function rerank(array|string|RerankInput $input, string $model_id, array $tags = []): RerankOutput;

}
