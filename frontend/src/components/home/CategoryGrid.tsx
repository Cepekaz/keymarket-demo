import { Icon, iconFor } from '../Icon';
import { SmartLink } from '../SmartLink';
import styles from './CategoryGrid.module.css';

export interface CategoryData {
  id: string;
  name: string;
  icon: string;
  linkUrl: string;
}

export function CategoryGrid({ title, categories }: { title?: string | null; categories: CategoryData[] }) {
  return (
    <section className={styles.section}>
      {title && <h2 className="section-title">{title}</h2>}
      <div className={styles.grid}>
        {categories.map((category) => (
          <SmartLink key={category.id} to={category.linkUrl} className={styles.tile}>
            <Icon name={iconFor(category.icon)} size={28} />
            <span>{category.name}</span>
          </SmartLink>
        ))}
      </div>
    </section>
  );
}
