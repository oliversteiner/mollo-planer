import type { CodegenConfig } from '@graphql-codegen/cli'

/**
 * Types for every GraphQL operation, from the compiled backend schema
 * (graphql/schema.graphql, written by "composer schema:frontend" in
 * backend/). Operations are written with graphql(`...`) from
 * ~/graphql/generated.
 */
const preset = {
  preset: 'client' as const,
  presetConfig: {
    fragmentMasking: false
  }
}

const options = {
  useTypeImports: true,
  enumsAsTypes: true,
  scalars: {
    ID: { input: 'string | number', output: 'string' },
    Date: 'string',
    DateTime: 'string',
    // The scalar knows every language of the app; every field of today allows these two (App\Rules\PlanLocale).
    LocaleCode: '\'DE\' | \'EN\'',
    RichText: 'Record<string, unknown>',
    Upload: 'File'
  }
}

/** A layer of the kit has operations and types of its own: it must not import those of the app. */
const config: CodegenConfig = {
  schema: 'graphql/schema.graphql',
  ignoreNoDocuments: true,
  generates: {
    'app/graphql/generated/': {
      ...preset,
      documents: ['app/**/*.{ts,vue}', '!app/graphql/generated/**'],
      config: options
    },
    'layers/addressbook/app/graphql/generated/': {
      ...preset,
      documents: ['layers/addressbook/app/graphql/*.ts'],
      config: { ...options, onlyOperationTypes: true }
    }
  }
}

export default config
