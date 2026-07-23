# 阿里云AI提供者模块 (ai_provider_alibabacloud_custom_wangjueju_cn) CosyVoice TTS 集成指南

## 概述 (Overview)
本指南详细说明了如何将阿里云的 CosyVoice 文本转语音 (TTS) 模型集成到现有的 Drupal AI 提供者模块 `ai_provider_alibabacloud_custom_wangjueju_cn` 中。通过本次修改，模块将能够支持更高音质、更多音色的 CosyVoice 模型。

## 受影响文件 (Affected Files)
本次修改主要涉及以下两个文件：
1.  `web/modules/custom/ai_provider_alibabacloud_custom_wangjueju_cn/src/AlibabacloudCustomWangjuejuCnHelper.php`
2.  `web/modules/custom/ai_provider_alibabacloud_custom_wangjueju_cn/src/Plugin/AiProvider/AlibabacloudCustomWangjuejuCnProvider.php`

## 修改详情 (Modification Details)

### 1. `web/modules/custom/ai_provider_alibabacloud_custom_wangjueju_cn/src/AlibabacloudCustomWangjuejuCnHelper.php`
此文件主要负责管理可用的模型列表和音色选项。

#### 1.1. 修改 `getAvailableModels()` 方法
在 `getAvailableModels()` 方法中，将 `cosyvoice-v1` 模型添加到返回的模型列表中，使其在系统层面可被识别和选择。

**修改前 (片段):**
```php
      'qwen-tts' => 'Qwen TTS',
      'qwen3-tts-flash-2025-09-18' => 'Qwen3 TTS Flash (2025-09-18)',
    ];
```

**修改后 (片段):**
```php
      'qwen-tts' => 'Qwen TTS',
      'qwen3-tts-flash-2025-09-18' => 'Qwen3 TTS Flash (2025-09-18)',
      'cosyvoice-v1' => 'CosyVoice v1 (高音质，多音色)',
    ];
```

#### 1.2. 添加 `getCosyVoiceOptions()` 方法
新增 `getCosyVoiceOptions()` 方法，该方法返回 CosyVoice `v1` 模型支持的音色列表。这些音色包含了中文音色的 ID 和其对应的描述。

**新增代码:**
```php
  /**
   * Gets available voices for CosyVoice models.
   *
   * @return array
   *   Array of voice IDs and and labels.
   */
  public function getCosyVoiceOptions(): array {
    return [
      'longwan' => '龙婉 (温柔女声)',
      'longcheng' => '龙程 (沉稳男声)',
      'longhua' => '龙花 (优雅女声)',
      'longxiaochun' => '龙小春 (活泼女声)',
      'longxiaochun_v2' => '龙小春V2 (增强活泼女声)',
      'longanyang' => '龙安阳 (中性)',
      'longmiao' => '龙苗 (可爱童声)',
      'longshu' => '龙叔 (成熟男声)',
      'longshuo' => '龙朔 (专业男声)',
      'longtian' => '龙天 (低沉男声)',
      'longyue' => '龙悦 (柔美女声)',
      'longyulv' => '龙与律 (说唱女声)',
    ];
  }
```

#### 1.3. 修改 `getVoiceOptionsForModel()` 方法
在 `getVoiceOptionsForModel()` 方法的 `match` 语句中，添加对 `cosyvoice-v1` 的匹配，使其能够调用新添加的 `getCosyVoiceOptions()` 来获取音色。

**修改前 (片段):**
```php
    return match($model_id) {
      'qwen-tts' => $this->getQwenTtsLegacyVoiceOptions(),
      'qwen3-tts-flash-2025-09-18' => $this->getQwen3TtsFlashVoiceOptions(),
      default => $this->getQwenTtsLegacyVoiceOptions(), // Fallback to Qwen-TTS legacy voices
    };
```

**修改后 (片段):**
```php
    return match($model_id) {
      'qwen-tts' => $this->getQwenTtsLegacyVoiceOptions(),
      'qwen3-tts-flash-2025-09-18' => $this->getQwen3TtsFlashVoiceOptions(),
      'cosyvoice-v1' => $this->getCosyVoiceOptions(),
      default => $this->getQwenTtsLegacyVoiceOptions(), // Fallback to Qwen-TTS legacy voices
    };
```

### 2. `web/modules/custom/ai_provider_alibabacloud_custom_wangjueju_cn/src/Plugin/AiProvider/AlibabacloudCustomWangjuejuCnProvider.php`
此文件是 AI 提供者的主要插件实现，需要更新其配置以识别新模型。

#### 2.1. 修改 `getConfiguredModels()` 方法
在 `getConfiguredModels()` 方法中，为 `text_to_speech` 操作类型添加 `cosyvoice-v1` 模型，使其在 Drupal 后台的模型选择界面中可见。

**修改前 (片段):**
```php
      case 'text_to_speech':
        $models = [
          'qwen-tts' => 'Qwen TTS (Legacy)',
          'qwen3-tts-flash-2025-09-18' => 'Qwen3 TTS Flash (2025-09-18)',
        ];
        break;
```

**修改后 (片段):**
```php
      case 'text_to_speech':
        $models = [
          'qwen-tts' => 'Qwen TTS (Legacy)',
          'qwen3-tts-flash-2025-09-18' => 'Qwen3 TTS Flash (2025-09-18)',
          'cosyvoice-v1' => 'CosyVoice v1 (高音质，多音色)',
        ];
        break;
```

#### 2.2. 修改 `getModelSettings()` 方法
在 `getModelSettings()` 方法中，更新用于检查 TTS 模型的 `in_array` 条件，将 `cosyvoice-v1` 包含在内，以确保为该模型正确加载音色选择设置。

**修改前 (片段):**
```php
    if (in_array($model_id, ['qwen-tts', 'qwen3-tts-flash-2025-09-18'])) {
```

**修改后 (片段):**
```php
    if (in_array($model_id, ['qwen-tts', 'qwen3-tts-flash-2025-09-18', 'cosyvoice-v1'])) {
```

## 验证步骤 (Verification Steps)
1.  **清除 Drupal 缓存**: 在 Drupal 站点中运行 `ddev drush cr` 或通过管理界面清除所有缓存。
2.  **导航到 AI 提供者配置**: 访问 Drupal 后台的 AI 提供者配置页面（通常在 `管理 > 配置 > Web 服务 > AI 设置` 或类似路径）。
3.  **选择 Alibaba Cloud 提供者**: 编辑 `Alibaba Cloud Custom Provider` 的设置。
4.  **检查 TTS 模型列表**: 在文本转语音模型下拉列表中，您应该能看到 `CosyVoice v1 (高音质，多音色)` 选项。
5.  **检查音色选项**: 选择 `CosyVoice v1` 后，音色选择下拉列表应该会显示 `getCosyVoiceOptions()` 方法中定义的音色（例如 `龙婉`, `龙程` 等）。
6.  **测试 TTS 功能**: 使用配置了 CosyVoice v1 模型的 AI 功能进行文本转语音测试。
