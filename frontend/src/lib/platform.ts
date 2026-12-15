import type { IconName } from '../components/Icon';

/** Which generic icon represents a platform (we draw our own icons, no brand logos). */
export function platformIcon(code: string): IconName {
  switch (code) {
    case 'xbox':
      return 'xbox';
    case 'psn':
      return 'playstation';
    case 'nintendo':
      return 'nintendo';
    case 'roblox':
      return 'gift';
    default:
      return 'pc';
  }
}
