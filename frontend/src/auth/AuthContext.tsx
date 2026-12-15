/**
 * Who is logged in. The login token is kept in localStorage so a page reload
 * keeps you signed in; the user's details come from the `me` query.
 */
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { execute, setAuthToken, setUnauthenticatedHandler } from '../api/client';
import { LoginMutation, MeQuery, RegisterMutation } from '../api/documents';
import type { RegisterInput, UserFieldsFragment } from '../gql/graphql';

const TOKEN_KEY = 'keymarket.token';

interface AuthState {
  user: UserFieldsFragment | null;
  /** True while a saved token is being checked on page load. */
  isLoading: boolean;
  login(email: string, password: string): Promise<void>;
  register(input: RegisterInput): Promise<void>;
  logout(): void;
}

const AuthContext = createContext<AuthState | null>(null);

function readSavedToken(): string | null {
  const token = localStorage.getItem(TOKEN_KEY);
  setAuthToken(token); // before the first request goes out
  return token;
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient();
  const [token, setToken] = useState<string | null>(readSavedToken);

  const me = useQuery({
    queryKey: ['me', token],
    queryFn: () => execute(MeQuery),
    enabled: token !== null,
    staleTime: 5 * 60_000,
  });

  const applyToken = useCallback((next: string | null) => {
    setAuthToken(next);
    if (next) {
      localStorage.setItem(TOKEN_KEY, next);
    } else {
      localStorage.removeItem(TOKEN_KEY);
    }
    setToken(next);
  }, []);

  const logout = useCallback(() => {
    applyToken(null);
    // Forget everything that belonged to the previous user.
    queryClient.removeQueries({ queryKey: ['orders'] });
    queryClient.removeQueries({ queryKey: ['order'] });
  }, [applyToken, queryClient]);

  // An expired or revoked token makes the API answer UNAUTHENTICATED: sign out quietly.
  useEffect(() => {
    setUnauthenticatedHandler(logout);
    return () => setUnauthenticatedHandler(null);
  }, [logout]);

  // The token is valid but its user no longer exists (e.g. the demo database was reset).
  useEffect(() => {
    if (token !== null && me.data && me.data.me === null) {
      logout();
    }
  }, [token, me.data, logout]);

  const login = useCallback(
    async (email: string, password: string) => {
      const { login: result } = await execute(LoginMutation, { input: { email, password } });
      queryClient.setQueryData(['me', result.token], { me: result.user });
      applyToken(result.token);
    },
    [applyToken, queryClient],
  );

  const register = useCallback(
    async (input: RegisterInput) => {
      const { register: result } = await execute(RegisterMutation, { input });
      queryClient.setQueryData(['me', result.token], { me: result.user });
      applyToken(result.token);
    },
    [applyToken, queryClient],
  );

  const value = useMemo<AuthState>(
    () => ({
      user: token !== null ? (me.data?.me ?? null) : null,
      isLoading: token !== null && me.isPending,
      login,
      register,
      logout,
    }),
    [token, me.data, me.isPending, login, register, logout],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthState {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error('useAuth() must be used inside <AuthProvider>');
  }
  return context;
}
