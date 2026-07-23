<?php

declare(strict_types=1);

namespace Drupal\node_export_json_md\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Site\Settings;
use Drupal\node\NodeInterface;
use Drupal\node_export_json_md\Service\NodeExporterInterface;
use Drupal\node_export_json_md\Service\NodeExportReconcileService;
use Drupal\node_export_json_md\Service\NodeExportRepairService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class NodeExportApiController implements ContainerInjectionInterface
{
    private const SECRET_HEADER = 'X-Node-Export-Secret';
    private const SECRET_ENV = 'NODE_EXPORT_API_SECRET';

    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly NodeExporterInterface $nodeExporter,
        private readonly NodeExportRepairService $repairService,
        private readonly NodeExportReconcileService $reconcileService,
    ) {}

    public static function create(ContainerInterface $container): static
    {
        return new static(
            $container->get('entity_type.manager'),
            $container->get('node_export_json_md.exporter'),
            $container->get('node_export_json_md.repair'),
            $container->get('node_export_json_md.reconcile'),
        );
    }

    public function exportAll(Request $request): JsonResponse
    {
        if ($authError = $this->authorize($request)) {
            return $authError;
        }

        $bundle = $request->query->get('bundle');
        if (!is_string($bundle) || $bundle === '') {
            $json = $this->parseJsonBody($request);
            $bundle = is_array($json) ? ($json['bundle'] ?? null) : null;
        }
        if (is_string($bundle) && $bundle !== '' && !preg_match('/^[a-z_]+$/', $bundle)) {
            return new JsonResponse([
                'ok' => false,
                'error' => 'invalid_bundle',
            ], 400);
        }

        $count = $this->nodeExporter->exportAll(is_string($bundle) && $bundle !== '' ? $bundle : null);

        $response = new JsonResponse([
            'ok' => true,
            'exported' => $count,
            'bundle' => is_string($bundle) && $bundle !== '' ? $bundle : null,
        ]);
        $response->headers->set('X-Drupal-Route-Normalizer', '0');
        return $response;
    }

    public function exportByUuid(Request $request, string $uuid): JsonResponse
    {
        if ($authError = $this->authorize($request)) {
            return $authError;
        }

        $result = $this->repairService->exportByUuid($uuid);
        if (($result['ok'] ?? false) !== true) {
            $error = (string) ($result['error'] ?? 'export_failed');
            $status = match ($error) {
                'node_not_found' => 404,
                'node_not_exportable' => 409,
                default => 409,
            };
            $response = new JsonResponse($result, $status);
            $response->headers->set('X-Drupal-Route-Normalizer', '0');
            return $response;
        }

        if (($result['exported'] ?? true) === false) {
            $response = new JsonResponse($result, 202);
            $response->headers->set('X-Drupal-Route-Normalizer', '0');
            return $response;
        }

        $response = new JsonResponse($result);
        $response->headers->set('X-Drupal-Route-Normalizer', '0');
        return $response;
    }

    public function healthByUuid(Request $request, string $uuid): JsonResponse
    {
        if ($authError = $this->authorize($request)) {
            return $authError;
        }

        $response = new JsonResponse($this->repairService->checkHealthByUuid($uuid));
        $response->headers->set('X-Drupal-Route-Normalizer', '0');
        return $response;
    }

    public function enqueueReconcile(Request $request): JsonResponse
    {
        if ($authError = $this->authorize($request)) {
            return $authError;
        }

        $this->reconcileService->enqueueOnce();
        $response = new JsonResponse(['ok' => true, 'queued' => true]);
        $response->headers->set('X-Drupal-Route-Normalizer', '0');
        return $response;
    }

    private function authorize(Request $request): ?JsonResponse
    {
        $expectedSecret = $this->resolveSecret();
        if ($expectedSecret === '') {
            $response = new JsonResponse([
                'ok' => false,
                'error' => 'secret_not_configured',
            ], 503);
            $response->headers->set('X-Drupal-Route-Normalizer', '0');
            return $response;
        }

        $providedSecret = trim((string) $request->headers->get(self::SECRET_HEADER, ''));
        if ($providedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
            $response = new JsonResponse([
                'ok' => false,
                'error' => 'invalid_secret',
            ], 401);
            $response->headers->set('X-Drupal-Route-Normalizer', '0');
            return $response;
        }

        return null;
    }

    private function resolveSecret(): string
    {
        $settingsSecret = Settings::get('export_secret')
            ?? Settings::get('node_export_json_md_api_secret')
            ?? Settings::get('node_export_api_secret')
            ?? Settings::get('node_export_json_md_secret');
        if (is_string($settingsSecret) && trim($settingsSecret) !== '') {
            return trim($settingsSecret);
        }

        $envName = Settings::get('node_export_json_md_api_secret_env');
        if (!is_string($envName) || trim($envName) === '') {
            $envName = self::SECRET_ENV;
        }
        $envName = trim($envName);

        $serverSecret = $_SERVER[$envName] ?? null;
        if (is_string($serverSecret) && trim($serverSecret) !== '') {
            return trim($serverSecret);
        }

        $envSecret = $_ENV[$envName] ?? null;
        if (is_string($envSecret) && trim($envSecret) !== '') {
            return trim($envSecret);
        }

        $secret = getenv($envName);
        return is_string($secret) ? trim($secret) : '';
    }

    private function parseJsonBody(Request $request): ?array
    {
        $raw = trim((string) $request->getContent());
        if ($raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    private function loadNodeByUuid(string $uuid): ?NodeInterface
    {
        $storage = $this->entityTypeManager->getStorage('node');
        $nids = $storage->getQuery()
            ->condition('uuid', $uuid)
            ->accessCheck(false)
            ->range(0, 1)
            ->execute();

        if (empty($nids)) {
            return null;
        }

        $nid = (int) reset($nids);
        $node = $storage->load($nid);
        return $node instanceof NodeInterface ? $node : null;
    }
}
