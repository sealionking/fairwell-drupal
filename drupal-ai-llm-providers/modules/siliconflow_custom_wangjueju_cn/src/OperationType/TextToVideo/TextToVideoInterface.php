<?php

namespace Drupal\siliconflow_custom_wangjueju_cn\OperationType\TextToVideo;

use Drupal\ai\Attribute\OperationType;
use Drupal\Core\StringTranslation\TranslatableMarkup;

use Drupal\ai\OperationType\OperationTypeInterface;

/**
 * Interface for Text to Video operation.
 */
#[OperationType(
  id: 'text_to_video',
  label: new TranslatableMarkup('Text To Video'),
)]
interface TextToVideoInterface extends OperationTypeInterface {

  /**
   * Generate video from text.
   *
   * @param array|string|\Drupal\siliconflow_custom_wangjueju_cn\OperationType\TextToVideo\TextToVideoInput $input
   *   The input to generate video from.
   * @param string $model_id
   *   The model ID.
   * @param array $tags
   *   Tags for the operation.
   *
   * @return \Drupal\siliconflow_custom_wangjueju_cn\OperationType\TextToVideo\TextToVideoOutput
   *   The video output.
   */
  public function textToVideo(array|string|TextToVideoInput $input, string $model_id, array $tags = []): TextToVideoOutput;

}
