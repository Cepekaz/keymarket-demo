import { useEffect, useState, useSyncExternalStore } from 'react';
import { slowRequests } from '../api/client';

/** Returns `value`, but only after it stopped changing for `delayMs` (used for search-as-you-type). */
export function useDebouncedValue<T>(value: T, delayMs: number): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), delayMs);
    return () => clearTimeout(timer);
  }, [value, delayMs]);
  return debounced;
}

/** Current time, refreshed every `intervalMs` (used for the reservation countdown). */
export function useNow(intervalMs = 1000): number {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), intervalMs);
    return () => clearInterval(timer);
  }, [intervalMs]);
  return now;
}

/** True while at least one API request has been running for more than a few seconds. */
export function useHasSlowRequests(): boolean {
  return useSyncExternalStore(slowRequests.subscribe, slowRequests.getSnapshot) > 0;
}

/** Sets the browser tab title. */
export function useDocumentTitle(title: string | null | undefined): void {
  useEffect(() => {
    document.title = title ? `${title} · keymarket` : 'keymarket · demo marketplace';
  }, [title]);
}
