<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

class SettingsForm extends ConfigFormBase
{
    public function __construct(
        ConfigFactoryInterface $configFactory,
        TypedConfigManagerInterface $typedConfigManager,
        private readonly EntityTypeBundleInfoInterface $bundleInfo,
        private readonly EntityDisplayRepositoryInterface $displayRepository,
    ) {
        parent::__construct($configFactory, $typedConfigManager);
    }

    public static function create(ContainerInterface $container): static
    {
        return new static(
            $container->get('config.factory'),
            $container->get('config.typed'),
            $container->get('entity_type.bundle.info'),
            $container->get('entity_display.repository'),
        );
    }

    protected function getEditableConfigNames(): array
    {
        return ['node_export_json_md.settings'];
    }

    public function getFormId(): string
    {
        return 'node_export_json_md_settings';
    }

    public function buildForm(array $form, FormStateInterface $form_state): array
    {
        $config = $this->config('node_export_json_md.settings');

        $form['auto_export'] = [
            '#type' => 'checkbox',
            '#title' => $this->t('Auto-export on save'),
            '#description' => $this->t('Automatically export nodes to JSON+MD when they are created or updated.'),
            '#default_value' => $config->get('auto_export') ?? true,
        ];

        $form['enabled_bundles'] = [
            '#type' => 'checkboxes',
            '#title' => $this->t('Enabled content types'),
            '#description' => $this->t('Select which content types should be exported. Leave empty to export all types.'),
            '#options' => $this->getBundleOptions(),
            '#default_value' => $config->get('enabled_bundles') ?? [],
        ];

        $form['view_mode'] = [
            '#type' => 'select',
            '#title' => $this->t('View mode for Markdown conversion'),
            '#description' => $this->t('The view mode used by Markdownify to render the node before converting to Markdown. "Full" includes all fields; "Teaser" is more compact. Custom view modes are also available if defined.'),
            '#options' => $this->getViewModeOptions(),
            '#default_value' => $config->get('view_mode') ?? 'full',
        ];

        $form['path_style'] = [
            '#type' => 'select',
            '#title' => $this->t('Directory structure'),
            '#description' => $this->t('How exported files are organized in the storage backend.'),
            '#options' => [
                'bundle' => $this->t('By content type (e.g., article/uuid.md)'),
                'date' => $this->t('By date (e.g., 2025/04/uuid.md)'),
                'flat' => $this->t('Flat (e.g., uuid.md)'),
            ],
            '#default_value' => $config->get('path_style') ?? 'bundle',
        ];

        $form['extra_fields'] = [
            '#type' => 'textarea',
            '#title' => $this->t('Extra fields to include in metadata'),
            '#description' => $this->t('One field machine name per line. These will be included in the JSON metadata and YAML frontmatter under a "fields" key.'),
            '#default_value' => implode("\n", $config->get('extra_fields') ?? []),
        ];

        $form['category'] = [
            '#type' => 'details',
            '#title' => $this->t('Category vocabulary mapping'),
            '#open' => true,
        ];

        $vocabOptions = $this->getVocabularyOptions();

        $form['category']['primary_category_vocabularies'] = [
            '#type' => 'checkboxes',
            '#title' => $this->t('Primary category vocabularies'),
            '#description' => $this->t('Taxonomy terms from these vocabularies will be exported as "primary_category".'),
            '#options' => $vocabOptions,
            '#default_value' => $config->get('primary_category_vocabularies') ?? [],
        ];

        $form['category']['secondary_category_vocabularies'] = [
            '#type' => 'checkboxes',
            '#title' => $this->t('Secondary category vocabularies'),
            '#description' => $this->t('Taxonomy terms from these vocabularies will be exported as "secondary_category".'),
            '#options' => $vocabOptions,
            '#default_value' => $config->get('secondary_category_vocabularies') ?? [],
        ];

        $form['url'] = [
            '#type' => 'details',
            '#title' => $this->t('URL prefix configuration'),
            '#description' => $this->t('Configure the URL prefix for each content type. The exported "url" field will be built as <code>{prefix}/{langcode}/{path-alias}</code>. Content types without a specific prefix will fall back to the default.'),
            '#open' => true,
        ];

        $form['url']['default_url_prefix'] = [
            '#type' => 'url',
            '#title' => $this->t('Default URL prefix'),
            '#description' => $this->t('The fallback URL prefix used when a content type has no specific prefix configured. Must end with a slash.'),
            '#default_value' => $config->get('default_url_prefix') ?? 'https://divolog.wangjueju.cn/',
            '#required' => true,
        ];

        $bundleOptions = $this->getBundleOptions();
        $urlPrefixes = $config->get('url_prefixes') ?? [];

        $form['url']['url_prefixes'] = [
            '#type' => 'fieldset',
            '#title' => $this->t('Per content type URL prefix'),
        ];

        foreach ($bundleOptions as $bundleId => $bundleLabel) {
            $form['url']['url_prefixes'][$bundleId] = [
                '#type' => 'url',
                '#title' => $bundleLabel . ' (' . $bundleId . ')',
                '#description' => $this->t('Leave empty to use the default prefix.'),
                '#default_value' => $urlPrefixes[$bundleId] ?? '',
            ];
        }

        $form['markdownify_note'] = [
            '#type' => 'item',
            '#markup' => '<p class="description">' . $this->t('Markdown conversion is powered by the <strong>Markdownify</strong> module. Configure converter settings (header style, bold style, etc.) at <a href=":url">Markdownify Settings</a>.', [
                ':url' => Url::fromRoute('markdownify.settings')->toString(),
            ]) . '</p>',
        ];

        $form['self_healing'] = [
            '#type' => 'details',
            '#title' => $this->t('Self-healing'),
            '#open' => true,
        ];

        $form['self_healing']['repair_cooldown'] = [
            '#type' => 'number',
            '#title' => $this->t('Repair cooldown (seconds)'),
            '#description' => $this->t('Minimum time between repeated repair attempts for the same UUID.'),
            '#default_value' => (int) ($config->get('repair_cooldown') ?? 60),
            '#min' => 0,
        ];

        $form['self_healing']['reconcile_enabled'] = [
            '#type' => 'checkbox',
            '#title' => $this->t('Enable reconcile via cron'),
            '#description' => $this->t('Cron will periodically scan published nodes and enqueue exports for missing files.'),
            '#default_value' => (bool) ($config->get('reconcile_enabled') ?? true),
        ];

        $form['self_healing']['reconcile_batch_size'] = [
            '#type' => 'number',
            '#title' => $this->t('Reconcile batch size'),
            '#description' => $this->t('How many nodes to scan per reconcile run.'),
            '#default_value' => (int) ($config->get('reconcile_batch_size') ?? 100),
            '#min' => 1,
        ];

        return parent::buildForm($form, $form_state);
    }

    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        $extraFieldsRaw = $form_state->getValue('extra_fields');
        $extraFields = array_filter(array_map('trim', explode("\n", $extraFieldsRaw)));

        $urlPrefixes = [];
        $bundleOptions = $this->getBundleOptions();
        $urlPrefixesRaw = $form_state->getValue('url_prefixes') ?? [];
        foreach ($bundleOptions as $bundleId => $bundleLabel) {
            $value = $urlPrefixesRaw[$bundleId] ?? '';
            if ($value !== '') {
                $urlPrefixes[$bundleId] = rtrim($value, '/') . '/';
            }
        }

        $defaultPrefix = $form_state->getValue('default_url_prefix');
        if ($defaultPrefix !== '') {
            $defaultPrefix = rtrim($defaultPrefix, '/') . '/';
        }

        $this->config('node_export_json_md.settings')
            ->set('auto_export', (bool) $form_state->getValue('auto_export'))
            ->set('enabled_bundles', array_filter($form_state->getValue('enabled_bundles')))
            ->set('view_mode', $form_state->getValue('view_mode'))
            ->set('path_style', $form_state->getValue('path_style'))
            ->set('extra_fields', $extraFields)
            ->set('primary_category_vocabularies', array_filter($form_state->getValue('primary_category_vocabularies')))
            ->set('secondary_category_vocabularies', array_filter($form_state->getValue('secondary_category_vocabularies')))
            ->set('default_url_prefix', $defaultPrefix)
            ->set('url_prefixes', $urlPrefixes)
            ->set('repair_cooldown', (int) $form_state->getValue('repair_cooldown'))
            ->set('reconcile_enabled', (bool) $form_state->getValue('reconcile_enabled'))
            ->set('reconcile_batch_size', (int) $form_state->getValue('reconcile_batch_size'))
            ->save();

        parent::submitForm($form, $form_state);
    }

    private function getBundleOptions(): array
    {
        $bundles = $this->bundleInfo->getBundleInfo('node');
        $options = [];
        foreach ($bundles as $bundleId => $bundle) {
            $options[$bundleId] = $bundle['label'] ?? $bundleId;
        }
        return $options;
    }

    private function getViewModeOptions(): array
    {
        $viewModes = $this->displayRepository->getViewModeOptions('node');
        return $viewModes;
    }

    private function getVocabularyOptions(): array
    {
        $options = [];
        try {
            $vocabularies = \Drupal::entityTypeManager()
                ->getStorage('taxonomy_vocabulary')
                ->loadMultiple();
            foreach ($vocabularies as $vocabulary) {
                $options[$vocabulary->id()] = $vocabulary->label();
            }
        } catch (\Throwable) {
        }
        return $options;
    }
}
