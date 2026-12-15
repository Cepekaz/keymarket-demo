/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** Full URL of the backend's GraphQL endpoint, e.g. https://keymarket-api.onrender.com/graphql */
  readonly VITE_API_URL?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
