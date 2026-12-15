/**
 * The homepage is fully server-driven: the API returns a list of blocks
 * (banner carousel, category grid, product rails) and this page only maps each
 * block's __typename to a component. Nothing about the content is hardcoded here;
 * reordering or adding blocks happens in the database.
 */
import { useQuery } from '@tanstack/react-query';
import { execute } from '../api/client';
import { HomepageQuery } from '../api/documents';
import { BannerCarousel } from '../components/home/BannerCarousel';
import { CategoryGrid } from '../components/home/CategoryGrid';
import { ProductRail } from '../components/home/ProductRail';
import { ErrorState, LoadingState } from '../components/States';
import type { HomepageQuery as HomepageData } from '../gql/graphql';
import { useDocumentTitle } from '../lib/hooks';
import styles from './HomePage.module.css';

type Block = HomepageData['homepage'][number];

function renderBlock(block: Block) {
  switch (block.__typename) {
    case 'BannerCarouselBlock':
      return <BannerCarousel key={block.id} banners={block.banners} />;
    case 'CategoryGridBlock':
      return <CategoryGrid key={block.id} title={block.title} categories={block.categories} />;
    case 'ProductRailBlock':
      return (
        <ProductRail
          key={block.id}
          title={block.title}
          subtitle={block.subtitle}
          viewAllUrl={block.viewAllUrl}
          products={block.products}
        />
      );
    default:
      // A block type this version of the frontend does not know yet: skip it.
      return null;
  }
}

export function HomePage() {
  useDocumentTitle(null);
  const homepage = useQuery({ queryKey: ['homepage'], queryFn: () => execute(HomepageQuery), staleTime: 60_000 });

  if (homepage.isPending) {
    return <LoadingState />;
  }
  if (homepage.isError) {
    return <ErrorState error={homepage.error} onRetry={() => homepage.refetch()} />;
  }

  return <div className={`container ${styles.blocks}`}>{homepage.data.homepage.map(renderBlock)}</div>;
}
