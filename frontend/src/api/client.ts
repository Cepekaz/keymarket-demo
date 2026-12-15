/**
 * The one function that talks to the backend: execute(query, variables).
 *
 * It POSTs the GraphQL query as JSON, adds the login token when there is one,
 * and turns GraphQL errors into an ApiError with a machine-readable code
 * (e.g. OUT_OF_STOCK) that pages can react to.
 */
import type { TypedDocumentString } from '../gql/graphql';

export const API_URL: string = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/graphql';

/** After this long, a request is "slow" and the UI explains the free server may be waking up. */
const SLOW_REQUEST_MS = 4000;

export class ApiError extends Error {
  constructor(
    message: string,
    /** e.g. BAD_USER_INPUT, UNAUTHENTICATED, OUT_OF_STOCK, NETWORK */
    readonly code: string,
    /** For validation errors: which input field was wrong. */
    readonly field?: string,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

interface GraphQLErrorPayload {
  message: string;
  extensions?: { code?: string; field?: string };
}

let authToken: string | null = null;
let onUnauthenticated: (() => void) | null = null;

/** Called by the auth context whenever the user logs in or out. */
export function setAuthToken(token: string | null): void {
  authToken = token;
}

/** Lets the auth context log out when the server says the token is no longer valid. */
export function setUnauthenticatedHandler(handler: (() => void) | null): void {
  onUnauthenticated = handler;
}

export async function execute<TResult, TVariables>(
  document: TypedDocumentString<TResult, TVariables>,
  ...[variables]: TVariables extends Record<string, never> ? [] : [TVariables]
): Promise<TResult> {
  const sentToken = authToken;
  const headers: Record<string, string> = { 'Content-Type': 'application/json', Accept: 'application/json' };
  if (sentToken) {
    headers.Authorization = `Bearer ${sentToken}`;
  }

  let isSlow = false;
  const slowTimer = setTimeout(() => {
    isSlow = true;
    slowRequests.change(+1);
  }, SLOW_REQUEST_MS);

  let response: Response;
  try {
    response = await fetch(API_URL, {
      method: 'POST',
      headers,
      body: JSON.stringify({ query: document.toString(), variables: variables ?? {} }),
    });
  } catch {
    throw new ApiError('Cannot reach the server. Check your connection and try again.', 'NETWORK');
  } finally {
    clearTimeout(slowTimer);
    if (isSlow) {
      slowRequests.change(-1);
    }
  }

  let body: { data?: TResult | null; errors?: GraphQLErrorPayload[] };
  try {
    body = await response.json();
  } catch {
    throw new ApiError(`The server answered with an error (HTTP ${response.status}).`, 'SERVER_ERROR');
  }

  const error = body.errors?.[0];
  if (error) {
    const code = error.extensions?.code ?? 'SERVER_ERROR';
    if (code === 'UNAUTHENTICATED' && sentToken) {
      onUnauthenticated?.();
    }
    throw new ApiError(error.message, code, error.extensions?.field);
  }
  if (!response.ok || body.data == null) {
    throw new ApiError(`The server answered with an error (HTTP ${response.status}).`, 'SERVER_ERROR');
  }

  return body.data;
}

/**
 * Counts requests that are taking long (Render's free server sleeps when idle and
 * needs up to a minute to wake). Components subscribe via useSlowRequests().
 */
export const slowRequests = (() => {
  let count = 0;
  const listeners = new Set<() => void>();

  return {
    change(delta: number) {
      count = Math.max(0, count + delta);
      listeners.forEach((listener) => listener());
    },
    subscribe(listener: () => void) {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    getSnapshot: () => count,
  };
})();
