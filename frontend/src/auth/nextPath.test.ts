import { describe, expect, it } from 'vitest';
import { safeNextPath } from './nextPath';

describe('safeNextPath', () => {
  it('keeps paths inside this site', () => {
    expect(safeNextPath('/cart')).toBe('/cart');
    expect(safeNextPath('/store?q=elden&page=2')).toBe('/store?q=elden&page=2');
    expect(safeNextPath('/loginhelp')).toBe('/loginhelp');
  });

  it('rejects other websites (open redirect)', () => {
    expect(safeNextPath('https://evil.example')).toBe('/');
    expect(safeNextPath('//evil.example')).toBe('/');
    expect(safeNextPath('/\\evil.example')).toBe('/');
  });

  it('does not loop back to the auth pages', () => {
    expect(safeNextPath('/login')).toBe('/');
    expect(safeNextPath('/register?next=/cart')).toBe('/');
  });

  it('falls back when missing', () => {
    expect(safeNextPath(null)).toBe('/');
    expect(safeNextPath('', '/orders')).toBe('/orders');
  });
});
