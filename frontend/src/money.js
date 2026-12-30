/** 125050 -> "1,250.50" */
export function formatCents(cents) {
  return (cents / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

const arabicDigits = '٠١٢٣٤٥٦٧٨٩';

/** "1,250.5" -> 125050. Returns null when the text is not an amount. */
export function parseCents(text) {
  const clean = text
    .replace(/[٠-٩]/g, (digit) => arabicDigits.indexOf(digit))
    .replace(/٫/g, '.')
    .replace(/[,٬\s]/g, '');
  const match = /^(\d{1,9})(?:\.(\d{1,2}))?$/.exec(clean);
  if (!match) return null;
  return Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
}
