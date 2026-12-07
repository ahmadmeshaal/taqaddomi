export type EconomyKind = 'applications' | 'creators' | 'books' | 'products' | 'versions' | 'purchases'
export type EconomyRow = Record<string, unknown> & { id: number; status: string; available_decisions?: string[] }
export const economy = {
  applications: { api: '/creator-applications', route: '/admin/creator-applications', section: 'creator-applications', permission: 'creators.view', date: 'created_at', statuses: ['pending', 'approved', 'rejected', 'withdrawn'] },
  creators: { api: '/creators', route: '/admin/creators', section: 'creators', permission: 'creators.view', date: 'approved_at', statuses: ['active', 'suspended', 'revoked'] },
  books: { api: '/books', route: '/admin/books', section: 'books', permission: 'books.view', date: 'created_at', statuses: ['draft', 'generating', 'ready', 'failed'] },
  products: { api: '/marketplace/products', route: '/admin/marketplace/products', section: 'marketplace-products', permission: 'marketplace.products.view', date: 'created_at', statuses: ['draft', 'published', 'unpublished', 'suspended'] },
  versions: { api: '/marketplace/versions', route: '/admin/marketplace/versions', section: 'product-review', permission: 'marketplace.products.view', date: 'created_at', statuses: ['draft', 'pending_review', 'approved', 'rejected', 'withdrawn'] },
  purchases: { api: '/marketplace/purchases', route: '/admin/marketplace/purchases', section: 'purchases', permission: 'marketplace.purchases.view', date: 'purchased_at', statuses: ['completed', 'revoked'] },
} as const
export function price(value: unknown, currency: unknown, unavailable: string) {
  return typeof value === 'string' && /^\d+\.\d{3}$/.test(value) && typeof currency === 'string' && /^[A-Z]{3}$/.test(currency) ? currency + ' ' + value : unavailable
}
