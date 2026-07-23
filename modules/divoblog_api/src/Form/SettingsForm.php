<?php

declare(strict_types=1);

namespace Drupal\divoblog_api\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class SettingsForm extends ConfigFormBase
{
    public function __construct(
        ConfigFactoryInterface $configFactory,
        TypedConfigManagerInterface $typedConfigManager,
        private readonly EntityTypeBundleInfoInterface $bundleInfo,
    ) {
        parent::__construct($configFactory, $typedConfigManager);
    }

    public static function create(ContainerInterface $container): static
    {
        return new static(
            $container->get('config.factory'),
            $container->get('config.typed'),
            $container->get('entity_type.bundle.info'),
        );
    }

    protected function getEditableConfigNames(): array
    {
        return ['divoblog_api.settings'];
    }

    public function getFormId(): string
    {
        return 'divoblog_api_settings';
    }

    public function buildForm(array $form, FormStateInterface $form_state): array
    {
        $config = $this->config('divoblog_api.settings');
        $bundleOptions = $this->getBundleOptions();
        $vocabOptions = $this->getVocabularyOptions();
        $fieldOptions = $this->getTaxonomyFieldOptions();

        $enabledBundles = $config->get('enabled_bundles') ?? [];

        $form['intro'] = [
            '#markup' => '<p>' . $this->t('Configure which content types are served by the DiVoBlog API, and how each maps to taxonomy vocabularies for category indexing. URL prefixes per content type are configured in <a href=":url">Node Export JSON+MD Settings</a>.', [
                ':url' => '/admin/config/content/node-export-json-md',
            ]) . '</p>',
        ];

        $form['default_vocabulary'] = [
            '#type' => 'select',
            '#title' => $this->t('Default vocabulary'),
            '#description' => $this->t('Fallback vocabulary when a bundle has no specific mapping.'),
            '#options' => $vocabOptions,
            '#empty_option' => $this->t('- None -'),
            '#default_value' => $config->get('default_vocabulary') ?? '',
        ];

        $form['default_category_field'] = [
            '#type' => 'select',
            '#title' => $this->t('Default category field'),
            '#description' => $this->t('Fallback entity reference field name when a bundle has no specific mapping.'),
            '#options' => $fieldOptions,
            '#empty_option' => $this->t('- None -'),
            '#default_value' => $config->get('default_category_field') ?? '',
        ];

        $form['bundles'] = [
            '#type' => 'details',
            '#title' => $this->t('Per content type configuration'),
            '#open' => true,
        ];

        foreach ($bundleOptions as $bundleId => $bundleLabel) {
            $existing = $enabledBundles[$bundleId] ?? [];

            $form['bundles'][$bundleId] = [
                '#type' => 'fieldset',
                '#title' => $bundleLabel . ' (' . $bundleId . ')',
            ];

            $form['bundles'][$bundleId]['enabled'] = [
                '#type' => 'checkbox',
                '#title' => $this->t('Enable for API'),
                '#default_value' => !empty($existing),
            ];

            $form['bundles'][$bundleId]['bundle'] = [
                '#type' => 'hidden',
                '#value' => $bundleId,
            ];

            $form['bundles'][$bundleId]['vocabulary'] = [
                '#type' => 'select',
                '#title' => $this->t('Category vocabulary'),
                '#description' => $this->t('Which taxonomy vocabulary provides categories for this content type.'),
                '#options' => $vocabOptions,
                '#empty_option' => $this->t('- Use default -'),
                '#default_value' => $existing['vocabulary'] ?? '',
                '#states' => [
                    'visible' => [
                        ':input[name="bundles[' . $bundleId . '][enabled]"]' => ['checked' => true],
                    ],
                ],
            ];

            $form['bundles'][$bundleId]['category_field'] = [
                '#type' => 'select',
                '#title' => $this->t('Category field'),
                '#description' => $this->t('The entity reference field that links nodes to category terms.'),
                '#options' => $fieldOptions,
                '#empty_option' => $this->t('- Use default -'),
                '#default_value' => $existing['category_field'] ?? '',
                '#states' => [
                    'visible' => [
                        ':input[name="bundles[' . $bundleId . '][enabled]"]' => ['checked' => true],
                    ],
                ],
            ];
        }

        return parent::buildForm($form, $form_state);
    }

    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        $bundleOptions = $this->getBundleOptions();
        $enabledBundles = [];

        foreach ($bundleOptions as $bundleId => $bundleLabel) {
            $enabled = $form_state->getValue(['bundles', $bundleId, 'enabled']) ?? false;
            if (!$enabled) {
                continue;
            }

            $enabledBundles[$bundleId] = [
                'bundle' => $bundleId,
                'vocabulary' => $form_state->getValue(['bundles', $bundleId, 'vocabulary']) ?? '',
                'category_field' => $form_state->getValue(['bundles', $bundleId, 'category_field']) ?? '',
            ];
        }

        $this->config('divoblog_api.settings')
            ->set('enabled_bundles', $enabledBundles)
            ->set('default_vocabulary', $form_state->getValue('default_vocabulary') ?? '')
            ->set('default_category_field', $form_state->getValue('default_category_field') ?? '')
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

    private function getTaxonomyFieldOptions(): array
    {
        $options = [];
        try {
            $fields = \Drupal::entityTypeManager()
                ->getStorage('field_config')
                ->loadByProperties(['entity_type' => 'node', 'field_type' => 'entity_reference']);
            foreach ($fields as $field) {
                $settings = $field->getSettings();
                if (($settings['handler'] ?? '') === 'default:taxonomy_term') {
                    $name = $field->getName();
                    $options[$name] = $name;
                }
            }
        } catch (\Throwable) {
        }
        return $options;
    }
}
