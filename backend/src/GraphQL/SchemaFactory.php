<?php

declare(strict_types=1);

namespace App\GraphQL;

use App\GraphQL\Resolver\MutationResolver;
use App\GraphQL\Resolver\OfferResolver;
use App\GraphQL\Resolver\ProductResolver;
use App\GraphQL\Resolver\QueryResolver;
use GraphQL\Executor\Executor;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Schema;
use GraphQL\Utils\BuildSchema;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds the executable schema: graphql/schema.graphql + PHP resolvers.
 *
 * The wiring rule is simple: field "products" of type "Query" is answered by
 * QueryResolver::products(). Fields without a resolver method are read straight
 * from the array returned by the parent (e.g. Product.title reads $product['title']).
 */
final class SchemaFactory
{
    private ?Schema $schema = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/graphql/schema.graphql')]
        private readonly string $schemaFile,
        private readonly QueryResolver $query,
        private readonly MutationResolver $mutation,
        private readonly ProductResolver $product,
        private readonly OfferResolver $offer,
    ) {
    }

    public function schema(): Schema
    {
        return $this->schema ??= $this->build();
    }

    private function build(): Schema
    {
        /** @var array<string, object> $resolvers GraphQL type name => resolver object */
        $resolvers = [
            'Query' => $this->query,
            'Mutation' => $this->mutation,
            'Product' => $this->product,
            'Offer' => $this->offer,
        ];

        $sdl = file_get_contents($this->schemaFile) ?: throw new \RuntimeException('Cannot read '.$this->schemaFile);

        return BuildSchema::build($sdl, static function (array $typeConfig) use ($resolvers): array {
            $typeName = $typeConfig['name'];

            // Union: each homepage block array carries its own GraphQL type name.
            if ($typeName === 'HomepageBlock') {
                $typeConfig['resolveType'] = static fn (array $block): string => $block['__typename'];
            }

            $resolver = $resolvers[$typeName] ?? null;
            if ($resolver !== null) {
                $typeConfig['resolveField'] = static function (mixed $root, array $args, Context $context, ResolveInfo $info) use ($resolver): mixed {
                    $method = $info->fieldName;
                    if (method_exists($resolver, $method)) {
                        return $resolver->{$method}($root, $args, $context);
                    }

                    return Executor::defaultFieldResolver($root, $args, $context, $info);
                };
            }

            return $typeConfig;
        });
    }
}
