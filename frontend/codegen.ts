import type { CodegenConfig } from '@graphql-codegen/cli';

/**
 * Generates TypeScript types for every GraphQL query in src/ from the backend's
 * schema file, so a typo in a field name is a compile error, not a runtime bug.
 * Run `npm run codegen` after changing a query or the schema.
 */
const config: CodegenConfig = {
  schema: '../backend/graphql/schema.graphql',
  documents: ['src/**/*.{ts,tsx}', '!src/gql/**/*'],
  ignoreNoDocuments: true,
  generates: {
    './src/gql/': {
      preset: 'client',
      presetConfig: { fragmentMasking: false },
      config: {
        documentMode: 'string',
        useTypeImports: true,
        enumsAsTypes: true,
      },
    },
  },
};

export default config;
