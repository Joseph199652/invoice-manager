import { expect, test } from 'vitest';
import { formatCents, parseCents } from './money.js';

test('formats cents with separators', () => {
  expect(formatCents(6489933)).toBe('64,899.33');
  expect(formatCents(5)).toBe('0.05');
});

test('reads plain and formatted amounts', () => {
  expect(parseCents('1250.5')).toBe(125050);
  expect(parseCents('1,250.50')).toBe(125050);
  expect(parseCents(' 7 ')).toBe(700);
});

test('keeps cents exact', () => {
  expect(parseCents('1.15')).toBe(115);
  expect(parseCents('0.29')).toBe(29);
});

test('reads Arabic digits', () => {
  expect(parseCents('١٢٥٠٫٥')).toBe(125050);
});

test('rejects text that is not an amount', () => {
  for (const text of ['', 'abc', '-5', '1.234', '1e5', '.']) {
    expect(parseCents(text)).toBeNull();
  }
});
