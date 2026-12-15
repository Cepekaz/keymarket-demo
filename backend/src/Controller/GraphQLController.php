<?php

declare(strict_types=1);

namespace App\Controller;

use App\GraphQL\ContextFactory;
use App\GraphQL\SchemaFactory;
use GraphQL\Error\DebugFlag;
use GraphQL\Error\Error;
use GraphQL\Error\FormattedError;
use GraphQL\GraphQL;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\QueryDepth;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The single API endpoint: POST /graphql with {"query": "...", "variables": {...}}.
 */
#[AsController]
final class GraphQLController
{
    /** Rejects absurdly nested queries (a cheap protection against expensive requests). */
    private const MAX_QUERY_DEPTH = 12;

    public function __construct(
        private readonly SchemaFactory $schemaFactory,
        private readonly ContextFactory $contextFactory,
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.debug%')] private readonly bool $debug,
    ) {
    }

    #[Route('/graphql', name: 'graphql', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        if (!is_array($body) || !is_string($body['query'] ?? null)) {
            return new JsonResponse(['errors' => [['message' => 'Send JSON like {"query": "{ me { id } }"}.']]], 400);
        }

        $variables = $body['variables'] ?? null;
        if ($variables !== null && !is_array($variables)) {
            return new JsonResponse(['errors' => [['message' => '"variables" must be an object.']]], 400);
        }

        $result = GraphQL::executeQuery(
            schema: $this->schemaFactory->schema(),
            source: $body['query'],
            contextValue: $this->contextFactory->fromRequest($request),
            variableValues: $variables,
            operationName: is_string($body['operationName'] ?? null) ? $body['operationName'] : null,
            validationRules: [...DocumentValidator::defaultRules(), new QueryDepth(self::MAX_QUERY_DEPTH)],
        );

        // Unexpected errors (bugs, database down) are logged with full details,
        // while the client only gets "Internal server error".
        $result->setErrorsHandler(function (array $errors, callable $formatter): array {
            foreach ($errors as $error) {
                $previous = $error instanceof Error ? $error->getPrevious() : null;
                if ($previous !== null && !$error->isClientSafe()) {
                    $this->logger->error('GraphQL resolver failed: '.$previous->getMessage(), ['exception' => $previous]);
                }
            }

            return array_map($formatter, $errors);
        });
        $result->setErrorFormatter(FormattedError::prepareFormatter(null, $this->debug ? DebugFlag::INCLUDE_DEBUG_MESSAGE : DebugFlag::NONE));

        return new JsonResponse($result->toArray($this->debug ? DebugFlag::INCLUDE_DEBUG_MESSAGE : DebugFlag::NONE));
    }

    #[Route('/graphql', name: 'graphql_info', methods: ['GET'])]
    public function info(): JsonResponse
    {
        return new JsonResponse([
            'message' => 'GraphQL endpoint. Send a POST request with {"query": "..."}; the schema is in backend/graphql/schema.graphql.',
            'example' => '{ products(pageSize: 3) { total items { title lowestPrice { cents currency } } } }',
        ]);
    }
}
