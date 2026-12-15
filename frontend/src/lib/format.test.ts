import { describe, expect, it } from 'vitest';
import { formatCountdown, formatMoney, formatRating, plural } from './format';

describe('formatMoney', () => {
  it('formats integer cents as euros', () => {
    expect(formatMoney({ cents: 4237, currency: 'EUR' })).toBe('€42.37');
    expect(formatMoney({ cents: 5, currency: 'EUR' })).toBe('€0.05');
    expect(formatMoney({ cents: 123456, currency: 'EUR' })).toBe('€1,234.56');
  });
});

describe('formatCountdown', () => {
  it('shows minutes and zero-padded seconds', () => {
    expect(formatCountdown(905_000)).toBe('15:05');
    expect(formatCountdown(59_001)).toBe('1:00'); // rounds up: never shows 0:00 while time is left
  });

  it('never goes below zero', () => {
    expect(formatCountdown(-3000)).toBe('0:00');
  });
});

describe('plural and formatRating', () => {
  it('picks the right word form', () => {
    expect(plural(1, 'key')).toBe('1 key');
    expect(plural(3, 'key')).toBe('3 keys');
    expect(plural(0, 'result')).toBe('0 results');
  });

  it('shows ratings with two decimals', () => {
    expect(formatRating(9.736)).toBe('9.74');
  });
});
