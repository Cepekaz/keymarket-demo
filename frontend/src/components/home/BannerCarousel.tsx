import { useEffect, useState } from 'react';
import { Icon } from '../Icon';
import { SmartLink } from '../SmartLink';
import styles from './BannerCarousel.module.css';

export interface BannerData {
  id: string;
  title: string;
  subtitle?: string | null;
  imageUrl: string;
  ctaLabel: string;
  linkUrl: string;
}

const AUTOPLAY_MS = 6000;

/** The big rotating hero at the top of the homepage. Pauses while hovered or focused. */
export function BannerCarousel({ banners }: { banners: BannerData[] }) {
  const [index, setIndex] = useState(0);
  const [paused, setPaused] = useState(false);
  const count = banners.length;

  useEffect(() => {
    if (paused || count < 2) {
      return;
    }
    const timer = setInterval(() => setIndex((current) => (current + 1) % count), AUTOPLAY_MS);
    return () => clearInterval(timer);
  }, [paused, count]);

  if (count === 0) {
    return null;
  }

  const go = (step: number) => setIndex((current) => (current + step + count) % count);

  return (
    <section
      className={styles.carousel}
      aria-roledescription="carousel"
      aria-label="Featured games"
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
    >
      {banners.map((banner, i) => (
        <div
          key={banner.id}
          className={`${styles.slide} ${i === index ? styles.active : ''}`}
          aria-hidden={i !== index}
          role="group"
          aria-roledescription="slide"
          aria-label={`${i + 1} of ${count}`}
        >
          <img src={banner.imageUrl} alt="" className={styles.image} loading={i === 0 ? 'eager' : 'lazy'} />
          <div className={styles.content}>
            <h2 className={styles.title}>{banner.title}</h2>
            {banner.subtitle && <p className={styles.subtitle}>{banner.subtitle}</p>}
            {i === index && (
              <SmartLink to={banner.linkUrl} className="btn btn-primary btn-lg">
                {banner.ctaLabel}
              </SmartLink>
            )}
          </div>
        </div>
      ))}

      {count > 1 && (
        <>
          <button type="button" className={`${styles.arrow} ${styles.prev}`} onClick={() => go(-1)} aria-label="Previous banner">
            <Icon name="chevronLeft" size={26} />
          </button>
          <button type="button" className={`${styles.arrow} ${styles.next}`} onClick={() => go(1)} aria-label="Next banner">
            <Icon name="chevronRight" size={26} />
          </button>
          <div className={styles.dots}>
            {banners.map((banner, i) => (
              <button
                key={banner.id}
                type="button"
                className={`${styles.dot} ${i === index ? styles.dotActive : ''}`}
                onClick={() => setIndex(i)}
                aria-label={`Show banner ${i + 1}: ${banner.title}`}
                aria-current={i === index}
              />
            ))}
          </div>
        </>
      )}
    </section>
  );
}
