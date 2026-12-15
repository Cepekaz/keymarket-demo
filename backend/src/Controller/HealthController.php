<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Used by Render's health check and by the frontend to wake the free server up.
 */
#[AsController]
final class HealthController
{
    public function __construct(private readonly Connection $db)
    {
    }

    #[Route('/health', name: 'health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        try {
            $this->db->fetchOne('SELECT 1');
            $database = 'ok';
        } catch (\Throwable) {
            $database = 'unavailable';
        }

        return new JsonResponse(['status' => 'ok', 'database' => $database], $database === 'ok' ? 200 : 503);
    }

    #[Route('/', name: 'root', methods: ['GET'])]
    public function root(): JsonResponse
    {
        return new JsonResponse([
            'service' => 'keymarket demo API (Eneba internship assignment, not affiliated with Eneba)',
            'graphql' => '/graphql',
            'health' => '/health',
        ]);
    }
}
