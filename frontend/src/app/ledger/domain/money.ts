export function decimalToCents(value: string): number {
  const normalized = value.replace(',', '.');
  const [whole, decimal = '00'] = normalized.replace('-', '').split('.');
  const cents = Number(whole) * 100 + Number(decimal);
  return normalized.startsWith('-') ? -cents : cents;
}

export function formatBrlCents(cents: number): string {
  const negative = cents < 0;
  const absolute = Math.abs(cents);
  const major = Math.floor(absolute / 100).toLocaleString('pt-BR');
  const minor = String(absolute % 100).padStart(2, '0');
  return `${negative ? '−' : ''}R$ ${major},${minor}`;
}

export function sumDecimalCents(values: string[]): number {
  return values.reduce((sum, value) => {
    const normalized = value.replace(',', '.');
    const [whole, decimal = '00'] = normalized.replace('-', '').split('.');
    const cents = Number(whole) * 100 + Number(decimal);
    return sum + (normalized.startsWith('-') ? -cents : cents);
  }, 0);
}
