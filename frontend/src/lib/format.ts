/** Display helpers. Prices travel as integer cents and are only formatted here. */

export interface MoneyValue {
  cents: number;
  currency: string;
}

const moneyFormats = new Map<string, Intl.NumberFormat>();

/** { cents: 4237, currency: 'EUR' } -> "€42.37" */
export function formatMoney(money: MoneyValue): string {
  let format = moneyFormats.get(money.currency);
  if (!format) {
    format = new Intl.NumberFormat('en-IE', { style: 'currency', currency: money.currency });
    moneyFormats.set(money.currency, format);
  }
  return format.format(money.cents / 100);
}

const dateFormat = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
const dateTimeFormat = new Intl.DateTimeFormat('en-GB', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
});

/** "2022-02-24" -> "24 Feb 2022" */
export function formatDate(iso: string): string {
  return dateFormat.format(new Date(iso));
}

/** "2026-12-14T10:05:00+00:00" -> "14 Dec 2026, 10:05" (in the visitor's time zone) */
export function formatDateTime(iso: string): string {
  return dateTimeFormat.format(new Date(iso));
}

/** 905000 ms -> "15:05" */
export function formatCountdown(ms: number): string {
  const totalSeconds = Math.max(0, Math.ceil(ms / 1000));
  const minutes = Math.floor(totalSeconds / 60);
  const seconds = totalSeconds % 60;
  return `${minutes}:${String(seconds).padStart(2, '0')}`;
}

/** 9.736 -> "9.74" */
export function formatRating(rating: number): string {
  return rating.toFixed(2);
}

/** 1 -> "1 key", 3 -> "3 keys" */
export function plural(count: number, singular: string, pluralForm = `${singular}s`): string {
  return `${count} ${count === 1 ? singular : pluralForm}`;
}
