export function amount(value: unknown, currency: unknown, unavailable: string, scale = 3) {
  return typeof value === 'string' && new RegExp('^\\d+\\.\\d{' + scale + '}$').test(value) && typeof currency === 'string' && /^[A-Z]{3}$/.test(currency) ? currency + ' ' + value : unavailable
}
