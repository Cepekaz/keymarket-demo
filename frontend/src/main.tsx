/**
 * Entry point: wires up the providers every page relies on.
 *  - QueryClientProvider: caching + loading/error state for API data (TanStack Query)
 *  - BrowserRouter: URLs -> pages
 *  - AuthProvider / CartProvider: who is logged in, what is in the cart
 */
import '@fontsource/metropolis/400.css';
import '@fontsource/metropolis/600.css';
import '@fontsource/metropolis/700.css';
import '@fontsource/metropolis/800.css';
import './styles/global.css';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router';
import { ApiError } from './api/client';
import { App } from './App';
import { AuthProvider } from './auth/AuthContext';
import { CartProvider } from './cart/CartContext';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000,
      refetchOnWindowFocus: false,
      // Retry only when the server could not be reached or crashed; a "not found"
      // or "invalid input" answer will not change by asking again.
      retry: (failureCount, error) =>
        failureCount < 2 && error instanceof ApiError && (error.code === 'NETWORK' || error.code === 'SERVER_ERROR'),
    },
  },
});

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <BrowserRouter>
        <AuthProvider>
          <CartProvider>
            <App />
          </CartProvider>
        </AuthProvider>
      </BrowserRouter>
    </QueryClientProvider>
  </StrictMode>,
);
