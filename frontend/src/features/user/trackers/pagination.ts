type Collection = {
  data: unknown[]
  meta: { current_page: number; last_page: number }
}

export function checkedPage<T extends Collection>(value: T, page: number): T {
  const meta = value?.meta
  if (!Array.isArray(value?.data) || meta?.current_page !== page ||
      !Number.isSafeInteger(meta.last_page) || meta.last_page < page) {
    throw new Error('Invalid Journey pagination')
  }
  return value
}
