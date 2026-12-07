import { managementMessages } from '../management/messages'

const en = {
  categories: 'Categories', tags: 'Tags', intro: 'Organize discovery while preserving existing tracker relationships.',
  status: 'Status', name: 'Name', name_en: 'English name', name_ar: 'Arabic name', slug: 'Slug', icon: 'Category icon',
  createCategory: 'Create category', createTag: 'Create tag', editCategory: 'Edit category', editTag: 'Edit tag',
  details: 'Details', edit: 'Edit', activate: 'Activate', deactivate: 'Deactivate', save: 'Save changes', create: 'Create',
  trackers: 'Trackers', interests: 'Interested users', usage: 'Usage', used: 'With trackers', total: 'Total',
  created: 'Created', updated: 'Updated', active_trackers_count: 'Active trackers', completed_trackers_count: 'Completed trackers',
  archived_trackers_count: 'Archived trackers', journey_trackers_count: 'Journey trackers', habit_trackers_count: 'Habit trackers',
  loading: 'Loading taxonomy data…', empty: 'No matching results.', done: 'Changes saved. Lists and statistics refreshed.',
  slugHelp: 'Optional on creation. The server generates it from the name. Supply one if the name cannot be transliterated.',
  stableSlug: 'The slug is permanent and cannot be changed.', normalization: 'Names may repeat when slugs differ. The server normalizes spacing and validates slug uniqueness.',
  retain: 'Activation changes availability for selection. Existing tracker relationships and interests are retained.',
  noIcon: 'No icon', currentIcon: 'Current icon', chooseIcon: 'Choose an icon', reasonOptional: 'Reason (optional)',
  invalidName: 'Enter a name within the allowed length, without control characters.', invalidSlug: 'Use a unique slug with lowercase letters, digits and single hyphens.',
  invalidIcon: 'Choose an available icon.', invalidReason: 'Use at most 1,000 characters.', invalid: 'Review the indicated fields.',
  conflict: 'This resource changed or conflicts with another operation. Close and reopen it to review current data.',
  notFound: 'This resource is no longer available. Refresh the list.', close: 'Close',
}
const ar: typeof en = {
  categories: 'التصنيفات', tags: 'الوسوم', intro: 'تنظيم الاكتشاف مع الحفاظ على علاقات المتتبعات الحالية.',
  status: 'الحالة', name: 'الاسم', name_en: 'الاسم بالإنجليزية', name_ar: 'الاسم بالعربية', slug: 'المعرّف النصي', icon: 'أيقونة التصنيف',
  createCategory: 'إنشاء تصنيف', createTag: 'إنشاء وسم', editCategory: 'تعديل التصنيف', editTag: 'تعديل الوسم',
  details: 'التفاصيل', edit: 'تعديل', activate: 'تفعيل', deactivate: 'تعطيل', save: 'حفظ التغييرات', create: 'إنشاء',
  trackers: 'المتتبعات', interests: 'المستخدمون المهتمون', usage: 'الاستخدام', used: 'مرتبطة بمتتبعات', total: 'الإجمالي',
  created: 'تاريخ الإنشاء', updated: 'آخر تحديث', active_trackers_count: 'المتتبعات النشطة', completed_trackers_count: 'المتتبعات المكتملة',
  archived_trackers_count: 'المتتبعات المؤرشفة', journey_trackers_count: 'متتبعات الرحلة', habit_trackers_count: 'متتبعات العادات',
  loading: 'جارٍ تحميل التصنيفات والوسوم…', empty: 'لا توجد نتائج مطابقة.', done: 'حُفظت التغييرات وحُدّثت القوائم والإحصاءات.',
  slugHelp: 'اختياري عند الإنشاء. يولّده الخادم من الاسم. أدخله إذا تعذّر تحويل الاسم إلى أحرف لاتينية.',
  stableSlug: 'المعرّف النصي ثابت ولا يمكن تغييره.', normalization: 'قد تتكرر الأسماء عند اختلاف المعرّفات. ينسّق الخادم المسافات ويتحقق من تفرّد المعرّف.',
  retain: 'يغيّر التفعيل إتاحة الاختيار مع الحفاظ على علاقات المتتبعات والاهتمامات الحالية.',
  noIcon: 'بلا أيقونة', currentIcon: 'الأيقونة الحالية', chooseIcon: 'اختر أيقونة', reasonOptional: 'السبب (اختياري)',
  invalidName: 'أدخل اسماً ضمن الطول المسموح دون محارف تحكم.', invalidSlug: 'استخدم معرّفاً فريداً بأحرف لاتينية صغيرة وأرقام وشرطات مفردة.',
  invalidIcon: 'اختر أيقونة متاحة.', invalidReason: 'استخدم ألف محرف كحد أقصى.', invalid: 'راجع الحقول المحددة.',
  conflict: 'تغيّر هذا العنصر أو تعارض مع عملية أخرى. أغلقه وافتحه لمراجعة البيانات الحالية.',
  notFound: 'لم يعد هذا العنصر متاحاً. حدّث القائمة.', close: 'إغلاق',
}
export function taxonomyMessages(language: string) { return { ...managementMessages(language), ...(language === 'ar' ? ar : en) } }
