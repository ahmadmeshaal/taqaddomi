const dates = [
  new Intl.DateTimeFormat('en', { dateStyle: 'full', timeZone: 'UTC', calendar: 'gregory' }),
  new Intl.DateTimeFormat('ar', { dateStyle: 'full', timeZone: 'UTC', calendar: 'gregory' }),
]
const arabicNumber = new Intl.NumberFormat('ar')

export function entryCount(count: number, ar: boolean) {
  if (!ar) return count + (count === 1 ? ' entry' : ' entries')
  if (count === 0) return 'لا سجلات'
  if (count === 1) return 'سجل واحد'
  if (count === 2) return 'سجلان'
  const remainder = count % 100
  return arabicNumber.format(count) + (remainder >= 3 && remainder <= 10 ? ' سجلات' : ' سجلًا')
}

export function formatActivityDate(date: string, ar: boolean) {
  return dates[Number(ar)].format(new Date(date + 'T00:00:00Z'))
}
