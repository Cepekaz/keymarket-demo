/**
 * Renders the real store page with a fake API (fetch is replaced), to check that
 * the URL drives what is fetched and that filters end up in the URL.
 */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, useLocation } from 'react-router';
import { describe, expect, it, vi } from 'vitest';
import { StorePage } from './StorePage';

const storeResponse = {
  data: {
    products: {
      items: [
        {
          id: '1',
          slug: 'elden-ring-pc-steam-key-global',
          name: 'ELDEN RING',
          title: 'ELDEN RING (PC) Steam Key GLOBAL',
          type: 'GAME',
          coverUrl: 'https://example.test/cover.jpg',
          platform: { code: 'steam', name: 'Steam', device: 'PC' },
          region: { code: 'global', name: 'GLOBAL' },
          retailPrice: { cents: 5999, currency: 'EUR' },
          lowestPrice: { cents: 2999, currency: 'EUR' },
          discountPercent: 50,
          offerCount: 4,
          inStock: true,
        },
      ],
      total: 1,
      page: 1,
      pageSize: 24,
      totalPages: 1,
      didYouMean: 'Elden Ring',
      facets: {
        platforms: [
          { value: 'steam', label: 'Steam', count: 1 },
          { value: 'xbox', label: 'Xbox Live', count: 0 },
        ],
        regions: [{ value: 'global', label: 'GLOBAL', count: 1 }],
        types: [{ value: 'GAME', label: 'Games', count: 1 }],
        priceRange: { min: 2999, max: 2999 },
      },
    },
  },
};

function LocationProbe() {
  const location = useLocation();
  return <output data-testid="location">{location.pathname + location.search}</output>;
}

function renderStore(url: string) {
  const fetchMock = vi.fn(async (_input: RequestInfo | URL, _init?: RequestInit) => Response.json(storeResponse));
  vi.stubGlobal('fetch', fetchMock);

  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[url]}>
        <StorePage />
        <LocationProbe />
      </MemoryRouter>
    </QueryClientProvider>,
  );

  /** The GraphQL variables of every request the page sent, in order. */
  const sentVariables = () => fetchMock.mock.calls.map(([, init]) => JSON.parse(String(init?.body)).variables);
  return { sentVariables };
}

describe('StorePage', () => {
  it('searches for the text in the URL and offers a spelling suggestion', async () => {
    const { sentVariables } = renderStore('/store?q=eldn');

    expect(await screen.findByText('ELDEN RING (PC) Steam Key GLOBAL')).toBeInTheDocument();
    expect(sentVariables()[0]).toMatchObject({ filter: { query: 'eldn' }, page: 1, pageSize: 24 });
    expect(screen.getByRole('link', { name: 'Elden Ring' })).toHaveAttribute('href', '/store?q=Elden+Ring');
  });

  it('puts a ticked filter into the URL and fetches again from page 1', async () => {
    const user = userEvent.setup();
    const { sentVariables } = renderStore('/store?page=2');
    await screen.findByText('ELDEN RING (PC) Steam Key GLOBAL');

    await user.click(screen.getByRole('checkbox', { name: /Steam/ }));

    expect(screen.getByTestId('location')).toHaveTextContent('/store?platforms=steam');
    await waitFor(() => expect(sentVariables().at(-1)).toMatchObject({ filter: { platforms: ['steam'] }, page: 1 }));
  });

  it('hides filter options that would give no results', async () => {
    renderStore('/store');
    await screen.findByText('ELDEN RING (PC) Steam Key GLOBAL');

    expect(screen.getByRole('checkbox', { name: /Steam/ })).toBeInTheDocument();
    expect(screen.queryByRole('checkbox', { name: /Xbox Live/ })).not.toBeInTheDocument();
  });
});
