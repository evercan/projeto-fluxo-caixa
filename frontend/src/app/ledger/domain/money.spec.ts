import { describe, expect, it } from 'vitest';
import { decimalToCents, formatBrlCents, sumDecimalCents } from './money';

describe('money helpers', () => {
  it('converts decimal strings to cents without floating point arithmetic', () => {
    expect(decimalToCents('1234.56')).toBe(123456);
    expect(decimalToCents('12,34')).toBe(1234);
    expect(decimalToCents('-0.25')).toBe(-25);
  });

  it('formats cents as Brazilian reais', () => {
    expect(formatBrlCents(123456)).toBe('R$ 1.234,56');
    expect(formatBrlCents(-5)).toBe('−R$ 0,05');
  });

  it('sums decimal strings using cents', () => {
    expect(sumDecimalCents(['0.10', '0.20', '-0.05'])).toBe(25);
    expect(sumDecimalCents([])).toBe(0);
  });
});
