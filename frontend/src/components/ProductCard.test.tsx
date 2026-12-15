import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';
import type { ProductCardFieldsFragment } from '../gql/graphql';
import { ProductCard } from './ProductCard';

const product: ProductCardFieldsFragment = {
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
};

function renderCard(overrides: Partial<ProductCardFieldsFragment> = {}) {
  render(
    <MemoryRouter>
      <ProductCard product={{ ...product, ...overrides }} />
    </MemoryRouter>,
  );
}

describe('ProductCard', () => {
  it('shows the title, region, lowest price and discount, and links to the product', () => {
    renderCard();

    expect(screen.getByRole('heading', { name: 'ELDEN RING (PC) Steam Key GLOBAL' })).toBeInTheDocument();
    expect(screen.getByText('GLOBAL')).toBeInTheDocument();
    expect(screen.getByText('€29.99')).toBeInTheDocument();
    expect(screen.getByText('€59.99')).toBeInTheDocument();
    expect(screen.getByText('-50%')).toBeInTheDocument();
    expect(screen.getByRole('link')).toHaveAttribute('href', '/product/elden-ring-pc-steam-key-global');
  });

  it('hides the old price when there is no discount', () => {
    renderCard({ discountPercent: 0 });

    expect(screen.queryByText('€59.99')).not.toBeInTheDocument();
    expect(screen.getByText('€29.99')).toBeInTheDocument();
  });

  it('says out of stock when nobody has keys', () => {
    renderCard({ lowestPrice: null, inStock: false });

    expect(screen.getByText('Out of stock')).toBeInTheDocument();
    expect(screen.queryByText('€29.99')).not.toBeInTheDocument();
  });
});
